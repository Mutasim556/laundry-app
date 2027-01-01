<?php

namespace App\Http\Controllers\DeliveryPersonPortal;

use App\Http\Controllers\Controller;
use App\Models\Booking;
use App\Services\BookingOperationalEditorService;
use App\Services\CollectionOtpService;
use App\Services\CollectionPaymentService;
use App\Services\CurrencyService;
use App\Services\DeliveryPersonAuthorizationService;
use App\Services\StoreAccountService;
use App\Services\StoreHandoverService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Log;
use Illuminate\View\View;
use Modules\Admin\Models\DeliveryPerson;
use Modules\Admin\Models\ItemCategory;
use RuntimeException;

class DeliveryPersonBookingController extends Controller
{
    public function __construct(
        protected DeliveryPersonAuthorizationService $authService,
        protected CurrencyService $currencyService,
        protected CollectionOtpService $otpService,
        protected CollectionPaymentService $paymentService,
        protected BookingOperationalEditorService $editorService,
        protected StoreHandoverService $handoverService
    ) {}

    protected function person(): DeliveryPerson
    {
        return Auth::guard('delivery_person')->user();
    }

    protected function authorizeBookingContext(Booking $booking): array
    {
        $ctx = $this->authService->resolveContext($this->person(), $booking);
        if (! $ctx['can_view']) {
            abort(403, 'You are not authorized to access this booking.');
        }

        return $ctx;
    }

    public function navigationRoute(Request $request, Booking $booking): JsonResponse
    {
        $navMode = (string) (\Modules\Admin\Models\Setting::where('key', 'delivery_person_navigation_mode')->value('value') ?? 'external');
        if ($navMode === 'disabled') {
            return response()->json([
                'status' => 'error',
                'message' => 'Navigation is currently disabled by Admin.',
            ], 403);
        }

        $person = Auth::guard('delivery_person')->user();
        $isAssigned = $booking->deliveryAssignments()
            ->where('delivery_person_id', $person->id)
            ->whereNotIn('status', ['cancelled', 'declined'])
            ->exists();
        abort_unless($isAssigned, 403, 'You are not assigned to this booking.');

        $store = $booking->assignedStore;
        if (! $store || $store->latitude === null || $store->longitude === null) {
            return response()->json([
                'status' => 'error',
                'message' => 'Store coordinates are not configured for in-app routing.',
            ], 422);
        }

        $validated = $request->validate([
            'origin_lat' => ['required', 'numeric', 'between:-90,90'],
            'origin_lng' => ['required', 'numeric', 'between:-180,180'],
        ]);

        $baseUrl = rtrim((string) config('services.osrm.url', 'https://router.project-osrm.org'), '/');
        $url = "{$baseUrl}/route/v1/driving/{$validated['origin_lng']},{$validated['origin_lat']};{$store->longitude},{$store->latitude}";

        try {
            $http = \Illuminate\Support\Facades\Http::timeout(12);
            if (app()->environment('local')) {
                $http = $http->withoutVerifying();
            }
            $response = $http->get($url, [
                'overview' => 'full',
                'geometries' => 'geojson',
                'steps' => 'true',
            ]);

            if (! $response->successful()) {
                return response()->json([
                    'status' => 'error',
                    'message' => 'Routing provider returned an error.',
                ], 502);
            }

            $data = $response->json();
            $route = $data['routes'][0] ?? null;
            if (! $route) {
                return response()->json([
                    'status' => 'error',
                    'message' => 'No driving route found between your location and the Store.',
                ], 422);
            }

            return response()->json([
                'status' => 'ok',
                'distance_meters' => (float) ($route['distance'] ?? 0),
                'duration_seconds' => (float) ($route['duration'] ?? 0),
                'geometry' => $route['geometry'] ?? null,
            ]);
        } catch (\Throwable) {
            return response()->json([
                'status' => 'error',
                'message' => 'Unable to reach routing service right now.',
            ], 502);
        }
    }

    public function show(Request $request, Booking $booking): View
    {
        $person = $this->person();
        $ctx = $this->authorizeBookingContext($booking);

        $requestedType = $request->query('type');
        if ($requestedType === \Modules\Admin\Models\DeliveryAssignment::TYPE_FINAL_DELIVERY && $ctx['is_final_assignee']) {
            return $this->renderJobView($booking, $person, $ctx, 'final');
        }
        if ($requestedType === \Modules\Admin\Models\DeliveryAssignment::TYPE_CUSTOMER_COLLECTION && $ctx['is_collection_assignee']) {
            return $this->renderJobView($booking, $person, $ctx, 'collection');
        }

        $mode = (! $ctx['is_collection_assignee'] && $ctx['is_final_assignee']) ? 'final' : 'collection';

        return $this->renderJobView($booking, $person, $ctx, $mode);
    }

    public function showCollectionJob(\Modules\Admin\Models\DeliveryAssignment $assignment): View
    {
        $person = $this->person();
        if (
            (int) $assignment->delivery_person_id !== (int) $person->id
            || $assignment->assignment_type !== \Modules\Admin\Models\DeliveryAssignment::TYPE_CUSTOMER_COLLECTION
            || in_array($assignment->status, [
                \Modules\Admin\Models\DeliveryAssignment::STATUS_CANCELLED,
                \Modules\Admin\Models\DeliveryAssignment::STATUS_FAILED,
            ], true)
        ) {
            abort(403, 'You are not authorized to access this collection job.');
        }

        $booking = $assignment->booking()->firstOrFail();
        $ctx = $this->authorizeBookingContext($booking);

        return $this->renderJobView($booking, $person, $ctx, 'collection', $assignment);
    }

    public function showFinalDeliveryJob(\Modules\Admin\Models\DeliveryAssignment $assignment): View
    {
        $person = $this->person();
        if (
            (int) $assignment->delivery_person_id !== (int) $person->id
            || $assignment->assignment_type !== \Modules\Admin\Models\DeliveryAssignment::TYPE_FINAL_DELIVERY
            || in_array($assignment->status, [
                \Modules\Admin\Models\DeliveryAssignment::STATUS_CANCELLED,
                \Modules\Admin\Models\DeliveryAssignment::STATUS_FAILED,
            ], true)
        ) {
            abort(403, 'You are not authorized to access this final delivery job.');
        }

        $booking = $assignment->booking()->firstOrFail();
        $ctx = $this->authorizeBookingContext($booking);

        return $this->renderJobView($booking, $person, $ctx, 'final', $assignment);
    }

    protected function renderJobView(
        Booking $booking,
        DeliveryPerson $person,
        array $ctx,
        string $mode,
        ?\Modules\Admin\Models\DeliveryAssignment $explicitAssignment = null
    ): View {
        $booking->syncOperationalItemsFromSnapshotIfEmpty($this->currencyService);
        $booking->load([
            'operationalItems.service',
            'operationalItems.category',
            'operationalItems.item',
            'assignedStore',
            'currentStoreAssignment.store',
            'currentStoreHandover.acceptedByStoreUser',
            'currentStoreHandover.rejectedByStoreUser',
            'storeHandovers',
            'activeTagAssignments.tag',
            'activeTagAssignments.verifiedByStoreUser',
            'latestStorePickupRequest.store',
            'storePickupRequests.store',
            'user',
            'customerPayments' => fn ($q) => $q->orderByDesc('id'),
        ]);

        $pricingSummary = $booking->getOperationalPricingSummary($this->currencyService, false);
        $paymentState = $this->paymentService->getPaymentState($booking);
        $categoryGroups = $this->editorService->buildCategoryGroups($booking, null, null, $person);

        if ($mode === 'final') {
            $job = $explicitAssignment ?? $ctx['final_assignment'];
            $job?->loadMissing(['latestPickupRequest', 'ledgerEntries', 'store']);

            return view('delivery-person-portal.bookings.final-show', [
                'person' => $person,
                'booking' => $booking,
                'job' => $job,
                'ctx' => $ctx,
                'categoryGroups' => $categoryGroups,
                'pricingSummary' => $pricingSummary,
                'paymentState' => $paymentState,
                'currencyService' => $this->currencyService,
            ]);
        }

        $job = $explicitAssignment ?? $ctx['collection_assignment'];
        $job?->loadMissing(['ledgerEntries', 'store']);

        return view('delivery-person-portal.bookings.show', [
            'person' => $person,
            'booking' => $booking,
            'job' => $job,
            'ctx' => $ctx,
            'categoryGroups' => $categoryGroups,
            'pricingSummary' => $pricingSummary,
            'paymentState' => $paymentState,
            'currencyService' => $this->currencyService,
        ]);
    }

    public function edit(Booking $booking): View
    {
        $person = $this->person();
        $ctx = $this->authorizeBookingContext($booking);

        if (! $ctx['can_edit_collection']) {
            abort(403, 'Only an assigned Collection Delivery Person can edit operational items before finalization.');
        }

        $booking->syncOperationalItemsFromSnapshotIfEmpty($this->currencyService);
        $booking->load(['operationalItems.service', 'operationalItems.category', 'operationalItems.item', 'assignedStore']);

        $categories = ItemCategory::query()
            ->where('is_active', true)
            ->orderBy('name')
            ->with(['services' => fn ($q) => $q->where('is_active', true)->with(['unit', 'item'])->orderBy('name')])
            ->get();

        $categoriesServicesMap = $categories->mapWithKeys(function (ItemCategory $category) use ($booking) {
            return [$category->id => $this->editorService->formatCategoryServices($booking, $category, $category->services)];
        });

        $categoryGroups = $this->editorService->buildCategoryGroups($booking, $categories, $categoriesServicesMap, $person);
        $pricingSummary = $booking->getOperationalPricingSummary($this->currencyService, false);

        return view('delivery-person-portal.bookings.edit', [
            'person' => $person,
            'booking' => $booking,
            'ctx' => $ctx,
            'categories' => $categories,
            'categoriesServicesMap' => $categoriesServicesMap,
            'categoryGroups' => $categoryGroups,
            'pricingSummary' => $pricingSummary,
            'currencyService' => $this->currencyService,
        ]);
    }

    public function addCategory(Request $request, Booking $booking): JsonResponse|RedirectResponse
    {
        $person = $this->person();
        $ctx = $this->authorizeBookingContext($booking);

        if (! $ctx['can_edit_collection']) {
            abort(403, 'Only an assigned Collection Delivery Person can add service categories before finalization.');
        }

        $validated = $request->validate([
            'category_id' => ['required', 'integer', 'exists:item_categories,id'],
        ]);

        try {
            $record = $this->editorService->addCategoryAsDeliveryPerson($booking, $person, (int) $validated['category_id']);
        } catch (RuntimeException $e) {
            return $request->expectsJson()
                ? response()->json(['success' => false, 'message' => $e->getMessage()], 422)
                : back()->withErrors(['category_id' => $e->getMessage()]);
        }

        $category = ItemCategory::with(['services' => fn ($q) => $q->where('is_active', true)->with(['unit', 'item'])->orderBy('name')])
            ->findOrFail($record->item_category_id);

        if ($request->expectsJson()) {
            return response()->json([
                'success' => true,
                'message' => "Added category {$category->name}.",
                'category' => [
                    'category_id' => $category->id,
                    'category_name' => $category->name,
                    'origin_type' => $record->origin_type,
                    'origin_badge_label' => 'Added by Delivery Person (You)',
                    'can_remove_category' => true,
                    'services' => $this->editorService->formatCategoryServices($booking, $category, $category->services),
                ],
            ]);
        }

        return back()->with('success', "Added category {$category->name}.");
    }

    public function removeCategory(Request $request, Booking $booking, ItemCategory $category): JsonResponse|RedirectResponse
    {
        $person = $this->person();
        $ctx = $this->authorizeBookingContext($booking);

        if (! $ctx['can_edit_collection']) {
            abort(403, 'Only an assigned Collection Delivery Person can remove eligible categories before finalization.');
        }

        $validated = $request->validate([
            'reason' => ['nullable', 'string', 'max:500'],
        ]);

        try {
            $this->editorService->removeCategoryAsDeliveryPerson($booking, $person, (int) $category->id, $validated['reason'] ?? null);
        } catch (RuntimeException $e) {
            return $request->expectsJson()
                ? response()->json(['success' => false, 'message' => $e->getMessage()], 403)
                : back()->withErrors(['category' => $e->getMessage()]);
        }

        if ($request->expectsJson()) {
            return response()->json([
                'success' => true,
                'message' => "Removed category {$category->name}.",
            ]);
        }

        return back()->with('success', "Removed category {$category->name}.");
    }

    public function update(Request $request, Booking $booking): RedirectResponse
    {
        $person = $this->person();
        $ctx = $this->authorizeBookingContext($booking);

        if (! $ctx['can_edit_collection']) {
            abort(403, 'Only an assigned Collection Delivery Person can edit operational items before finalization.');
        }

        // Reject unauthorized fee/store/snapshot/unit-price tampering
        if ($request->hasAny(['assigned_store_id', 'service_fee_minor', 'collection_delivery_fee_minor', 'tip_amount_minor', 'discount_minor', 'services_snapshot', 'actual_unit_price'])) {
            abort(403, 'Delivery Persons cannot modify protected fees, store assignments, unit prices, or customer snapshots.');
        }

        // Reject legacy crafted category deletion payloads if targeting protected categories
        if ($request->hasAny(['remove_category_ids', 'deleted_category_ids'])) {
            $craftedIds = array_merge((array) $request->input('remove_category_ids', []), (array) $request->input('deleted_category_ids', []));
            $removedPayload = collect($craftedIds)->map(fn ($id) => ['category_id' => (int) $id, 'reason' => 'Requested removal'])->all();
        } else {
            $removedPayload = $request->input('removed_categories', []);
        }

        $validated = $request->validate([
            'items' => ['nullable', 'array'],
            'items.*.id' => ['required', 'integer', 'exists:booking_operational_items,id'],
            'items.*.quantity' => ['nullable', 'integer', 'min:0', 'max:500'],
            'items.*.weight_kg' => ['nullable', 'numeric', 'min:0', 'max:500'],
            'items.*.item_notes' => ['nullable', 'string', 'max:500'],
            'new_items' => ['nullable', 'array'],
            'new_items.*.service_id' => ['required', 'integer', 'exists:services,id'],
            'new_items.*.quantity' => ['nullable', 'integer', 'min:1', 'max:500'],
            'new_items.*.weight_kg' => ['nullable', 'numeric', 'min:0.01', 'max:500'],
            'new_items.*.item_notes' => ['nullable', 'string', 'max:500'],
            'deleted_item_ids' => ['nullable', 'array'],
            'deleted_item_ids.*' => ['integer'],
            'added_category_ids' => ['nullable', 'array'],
            'added_category_ids.*' => ['integer'],
            'removed_categories' => ['nullable', 'array'],
            'removed_categories.*.category_id' => ['required', 'integer'],
            'removed_categories.*.reason' => ['nullable', 'string', 'max:500'],
        ]);

        if (! empty($removedPayload)) {
            $validated['removed_categories'] = $removedPayload;
        }

        try {
            $this->editorService->saveDeliveryPersonBookingEdit($booking, $person, $validated);
        } catch (RuntimeException $e) {
            abort(403, $e->getMessage());
        }

        return redirect()
            ->route('delivery-person.bookings.show', $booking)
            ->with('success', 'Booking items, categories, and totals updated.');
    }

    public function sendOtp(Request $request, Booking $booking): RedirectResponse|JsonResponse
    {
        $ctx = $this->authorizeBookingContext($booking);
        if (! $ctx['can_manage_otp']) {
            abort(403, 'Only the assigned Collection Delivery Person can send Collection OTP.');
        }

        try {
            $otp = $this->otpService->sendOtp($booking, $this->person());
        } catch (RuntimeException $e) {
            return $request->expectsJson()
                ? response()->json(['success' => false, 'message' => $e->getMessage()], 422)
                : back()->withErrors(['otp' => $e->getMessage()]);
        }

        $otpModeService = app(\App\Services\CustomerLoginOtpSettingService::class);
        $msg = $otpModeService->isTestingModeActive()
            ? 'Testing Mode Active: Use testing OTP ' . $otpModeService->getTestOtpCode() . ' (no email sent).'
            : 'Collection verification code sent to the customer email.';

        return $request->expectsJson()
            ? response()->json(['success' => true, 'message' => $msg, 'expires_at' => $otp->expires_at->toIso8601String()])
            : back()->with('success', $msg);
    }

    public function verifyOtp(Request $request, Booking $booking): RedirectResponse|JsonResponse
    {
        $ctx = $this->authorizeBookingContext($booking);
        if (! $ctx['can_manage_otp']) {
            abort(403, 'Only the assigned Collection Delivery Person can verify Collection OTP.');
        }

        $validated = $request->validate([
            'otp_code' => ['required', 'string', 'max:12'],
        ]);

        try {
            $this->otpService->verifyOtp($booking, $this->person(), $validated['otp_code']);
        } catch (RuntimeException $e) {
            return $request->expectsJson()
                ? response()->json(['success' => false, 'message' => $e->getMessage()], 422)
                : back()->withErrors(['otp_code' => $e->getMessage()]);
        }

        $msg = 'Collection OTP verified successfully.';

        return $request->expectsJson()
            ? response()->json(['success' => true, 'message' => $msg])
            : back()->with('success', $msg);
    }

    public function recordCash(Request $request, Booking $booking): RedirectResponse
    {
        $ctx = $this->authorizeBookingContext($booking);
        if (! $ctx['can_collect_payment']) {
            abort(403, 'Only the assigned Collection Delivery Person can record customer payment.');
        }

        $validated = $request->validate([
            'amount' => ['required', 'numeric', 'min:0.01', 'max:999999.99'],
            'notes' => ['nullable', 'string', 'max:500'],
            'idempotency_key' => ['nullable', 'string', 'max:150'],
        ]);

        try {
            $this->paymentService->recordCashInHand(
                $booking,
                $this->person(),
                StoreAccountService::decimalToMinor($validated['amount']),
                $validated['notes'] ?? null,
                $validated['idempotency_key'] ?? null
            );
        } catch (RuntimeException $e) {
            return back()->withErrors(['cash_amount' => $e->getMessage()])->withInput();
        }

        return back()->with('success', 'Customer Cash in Hand payment recorded.');
    }

    public function recordTransfer(Request $request, Booking $booking): RedirectResponse
    {
        $ctx = $this->authorizeBookingContext($booking);
        if (! $ctx['can_collect_payment']) {
            abort(403, 'Only the assigned Collection Delivery Person can record customer transfer.');
        }

        $validated = $request->validate([
            'amount' => ['required', 'numeric', 'min:0.01', 'max:999999.99'],
            'external_reference' => ['required', 'string', 'min:3', 'max:190'],
            'receiving_account' => ['nullable', 'string', 'max:190'],
            'notes' => ['nullable', 'string', 'max:500'],
            'idempotency_key' => ['nullable', 'string', 'max:150'],
        ]);

        try {
            $this->paymentService->recordOnlineTransferClaim(
                $booking,
                $this->person(),
                StoreAccountService::decimalToMinor($validated['amount']),
                $validated['external_reference'],
                $validated['receiving_account'] ?? 'Business Bank Account',
                $validated['notes'] ?? null,
                $validated['idempotency_key'] ?? null
            );
        } catch (RuntimeException $e) {
            return back()->withErrors(['transfer_amount' => $e->getMessage()])->withInput();
        }

        return back()->with('success', 'Online Transfer recorded as Awaiting Verification by admin.');
    }

    public function initiateStripe(Booking $booking): JsonResponse
    {
        $this->authorizeBookingContext($booking);

        return response()->json([
            'success' => false,
            'message' => 'Online payments must be completed by the customer on their own account.',
        ], 403);
    }

    public function initiatePayPal(Booking $booking): JsonResponse
    {
        $this->authorizeBookingContext($booking);

        return response()->json([
            'success' => false,
            'message' => 'Online payments must be completed by the customer on their own account.',
        ], 403);
    }

    public function paymentStatus(Booking $booking): JsonResponse
    {
        $this->authorizeBookingContext($booking);
        $booking->refresh();
        $state = $this->paymentService->getPaymentState($booking);

        return response()->json([
            'success' => true,
            'payment_status' => $booking->payment_status,
            'payment_status_label' => $booking->getFinancialPaymentStatusLabel(),
            'is_pricing_complete' => $state['is_pricing_complete'],
            'pricing_status_label' => $state['pricing']['pricing_status_label'] ?? ($state['is_pricing_complete'] ? 'Finalized' : 'Pending'),
            'total_minor' => $state['total_minor'],
            'confirmed_paid_minor' => $state['confirmed_paid_minor'],
            'outstanding_minor' => $state['outstanding_minor'],
            'is_payment_satisfied' => $state['is_payment_satisfied'],
            'formatted_total' => $this->currencyService->formatMinor($state['total_minor'], $state['currency']),
            'formatted_paid' => $this->currencyService->formatMinor($state['confirmed_paid_minor'], $state['currency']),
            'formatted_outstanding' => $this->currencyService->formatMinor($state['outstanding_minor'], $state['currency']),
        ]);
    }

    public function finalize(Booking $booking): RedirectResponse
    {
        $ctx = $this->authorizeBookingContext($booking);
        if (! $ctx['can_finalize_collection']) {
            abort(403, 'Only the assigned Collection Delivery Person can finalize collection.');
        }

        try {
            $this->paymentService->finalizeCollectionBooking($booking, $this->person());
        } catch (RuntimeException $e) {
            return back()->withErrors(['finalize' => $e->getMessage()]);
        }

        return redirect()
            ->route('delivery-person.bookings.show', $booking)
            ->with('success', 'Booking finalized successfully.');
    }

    public function verifyWithoutOtp(Booking $booking): RedirectResponse
    {
        $ctx = $this->authorizeBookingContext($booking);
        if (! $ctx['is_collection_assignee']) {
            abort(403, 'Only the assigned Collection Delivery Person can verify this booking.');
        }

        if (\Modules\Admin\App\Http\Controllers\BookingOtpSettingController::isOtpRequired()) {
            return back()->withErrors(['otp' => 'OTP verification is currently enabled by Admin.']);
        }

        if ($booking->collection_otp_verified_at === null) {
            $booking->forceFill([
                'collection_otp_verified_at' => now(),
            ])->save();
        }

        return redirect()
            ->route('delivery-person.bookings.show', $booking)
            ->with('success', 'Booking verified without OTP. Customer can now complete payment.');
    }

    public function markPickedUp(Booking $booking): RedirectResponse
    {
        $ctx = $this->authorizeBookingContext($booking);
        if (! $ctx['is_collection_assignee']) {
            abort(403, 'Only the assigned Collection Delivery Person can mark Delivery Man Picked Up done.');
        }

        try {
            $this->paymentService->markCollectionPickedUp($booking, $this->person());
        } catch (RuntimeException $e) {
            return back()->withErrors(['pickup' => $e->getMessage()]);
        }

        return redirect()
            ->route('delivery-person.bookings.show', $booking)
            ->with('success', 'Delivery Man Picked Up marked done. Booking advanced to Store Received.');
    }

    public function requestStoreHandover(Request $request, Booking $booking): RedirectResponse|JsonResponse
    {
        $ctx = $this->authorizeBookingContext($booking);
        if (! $ctx['is_collection_assignee']) {
            abort(403, 'Only the assigned Collection Delivery Person can request store acceptance.');
        }

        $validated = $request->validate([
            'request_note' => ['nullable', 'string', 'max:500'],
            'idempotency_key' => ['nullable', 'string', 'max:150'],
        ]);

        try {
            $handover = $this->handoverService->requestHandover(
                $booking,
                $this->person(),
                $validated['request_note'] ?? null,
                $validated['idempotency_key'] ?? null
            );
        } catch (RuntimeException $e) {
            return $request->expectsJson()
                ? response()->json(['success' => false, 'message' => $e->getMessage()], 422)
                : back()->withErrors(['handover' => $e->getMessage()]);
        }

        $msg = 'Store handover acceptance requested. Waiting for store confirmation.';

        return $request->expectsJson()
            ? response()->json([
                'success' => true,
                'message' => $msg,
                'handover' => [
                    'id' => $handover->id,
                    'request_reference' => $handover->request_reference,
                    'status' => $handover->status,
                    'requested_at' => $handover->requested_at?->format('d M Y, H:i'),
                ],
            ])
            : back()->with('success', $msg);
    }

    public function acceptPickupRequest(Request $request, \App\Models\BookingStorePickupRequest $pickupRequest): RedirectResponse|JsonResponse
    {
        $person = $this->person();
        if ((int) $pickupRequest->delivery_person_id !== (int) $person->id) {
            abort(403, 'You are not authorized to accept this pickup request.');
        }

        try {
            $accepted = app(\App\Services\StorePickupDeliveryService::class)->acceptPickupRequest(
                $pickupRequest,
                $person,
                $request->ip()
            );
        } catch (\Illuminate\Validation\ValidationException $e) {
            $msg = collect($e->errors())->flatten()->first() ?: 'Unable to accept pickup request.';
            return $request->expectsJson()
                ? response()->json(['success' => false, 'message' => $msg, 'errors' => $e->errors()], 422)
                : back()->withErrors($e->errors());
        }

        $msg = "Accepted store pickup request {$accepted->request_reference}. Proceed to store to collect parcel.";

        return $request->expectsJson()
            ? response()->json([
                'success' => true,
                'message' => $msg,
                'pickup_request' => [
                    'id' => $accepted->id,
                    'status' => $accepted->status,
                    'status_label' => $accepted->getStatusLabel(),
                    'accepted_at' => $accepted->accepted_at?->format('d M Y, H:i'),
                ],
            ])
            : back()->with('success', $msg);
    }

    public function declinePickupRequest(Request $request, \App\Models\BookingStorePickupRequest $pickupRequest): RedirectResponse|JsonResponse
    {
        $person = $this->person();
        if ((int) $pickupRequest->delivery_person_id !== (int) $person->id) {
            abort(403, 'You are not authorized to decline this pickup request.');
        }

        $validated = $request->validate([
            'decline_reason' => ['required', 'string', 'min:3', 'max:500'],
        ]);

        try {
            $declined = app(\App\Services\StorePickupDeliveryService::class)->declinePickupRequest(
                $pickupRequest,
                $person,
                $validated['decline_reason'],
                $request->ip()
            );
        } catch (\Illuminate\Validation\ValidationException $e) {
            $msg = collect($e->errors())->flatten()->first() ?: 'Unable to decline pickup request.';
            return $request->expectsJson()
                ? response()->json(['success' => false, 'message' => $msg, 'errors' => $e->errors()], 422)
                : back()->withErrors($e->errors());
        }

        $msg = "Declined store pickup request {$declined->request_reference}.";

        return $request->expectsJson()
            ? response()->json([
                'success' => true,
                'message' => $msg,
                'pickup_request' => [
                    'id' => $declined->id,
                    'status' => $declined->status,
                    'status_label' => $declined->getStatusLabel(),
                    'declined_at' => $declined->declined_at?->format('d M Y, H:i'),
                ],
            ])
            : back()->with('success', $msg);
    }

    public function confirmStorePickup(Request $request, Booking $booking): RedirectResponse|JsonResponse
    {
        $person = $this->person();
        $ctx = $this->authorizeBookingContext($booking);
        if (! $ctx['is_final_assignee']) {
            abort(403, 'Only the assigned Final Delivery Person can confirm physical store pickup.');
        }

        $validated = $request->validate([
            'notes' => ['nullable', 'string', 'max:500'],
        ]);

        try {
            $updated = app(\App\Services\StorePickupDeliveryService::class)->confirmCollectedFromStore(
                $booking,
                $person,
                $validated['notes'] ?? null,
                $request->ip()
            );
        } catch (\Illuminate\Validation\ValidationException $e) {
            $msg = collect($e->errors())->flatten()->first() ?: 'Unable to confirm store pickup.';
            return $request->expectsJson()
                ? response()->json(['success' => false, 'message' => $msg, 'errors' => $e->errors()], 422)
                : back()->withErrors($e->errors());
        }

        $msg = "Confirmed collection from store for {$updated->reference}. Booking is now On Delivery.";

        return $request->expectsJson()
            ? response()->json([
                'success' => true,
                'message' => $msg,
                'booking_status' => $updated->booking_status,
                'booking_status_label' => $updated->getStatusLabel(),
            ])
            : back()->with('success', $msg);
    }

    public function confirmDelivered(Request $request, Booking $booking): RedirectResponse|JsonResponse
    {
        $person = $this->person();
        $ctx = $this->authorizeBookingContext($booking);
        if (! $ctx['is_final_assignee']) {
            abort(403, 'Only the assigned Final Delivery Person can confirm customer delivery.');
        }

        $validated = $request->validate([
            'proof_of_delivery_notes' => ['nullable', 'string', 'max:500'],
        ]);

        try {
            $completed = app(\App\Services\StorePickupDeliveryService::class)->confirmDeliveredToCustomer(
                $booking,
                $person,
                $validated['proof_of_delivery_notes'] ?? null,
                $request->ip()
            );
        } catch (\Illuminate\Validation\ValidationException $e) {
            $msg = collect($e->errors())->flatten()->first() ?: 'Unable to complete final delivery.';
            return $request->expectsJson()
                ? response()->json(['success' => false, 'message' => $msg, 'errors' => $e->errors()], 422)
                : back()->withErrors($e->errors());
        }

        $msg = "Delivery confirmed for {$completed->reference}. Booking is now Completed and earnings have been credited.";

        return $request->expectsJson()
            ? response()->json([
                'success' => true,
                'message' => $msg,
                'booking_status' => $completed->booking_status,
                'booking_status_label' => $completed->getStatusLabel(),
            ])
            : back()->with('success', $msg);
    }

    public function pickupPhotosIndex(Booking $booking): JsonResponse
    {
        $this->authorizeBookingContext($booking);
        $person = $this->person();
        $canDeleteBeforeHandover = $booking->store_received_at === null
            && ! $booking->storeHandovers()->exists()
            && $booking->booking_status !== Booking::STATUS_CANCELLED;

        $photos = $booking->pickupPhotos()->with('deliveryPerson')->get()->map(function (\App\Models\BookingPickupPhoto $p) use ($booking, $person, $canDeleteBeforeHandover) {
            return [
                'id' => $p->id,
                'url' => route('delivery-person.bookings.pickup-photos.view', [$booking, $p]),
                'original_filename' => $p->original_filename,
                'file_size' => $p->file_size,
                'note' => $p->note,
                'uploaded_by' => $p->deliveryPerson?->full_name ?? $p->deliveryPerson?->first_name ?? 'Delivery Person',
                'created_at' => $p->created_at?->format('d M Y, H:i'),
                'can_delete' => $canDeleteBeforeHandover && (int) $p->delivery_person_id === (int) $person->id,
            ];
        })->values();

        return response()->json([
            'success' => true,
            'count' => $photos->count(),
            'photos' => $photos,
        ]);
    }

    public function pickupPhotosStore(Request $request, Booking $booking): JsonResponse
    {
        $ctx = $this->authorizeBookingContext($booking);
        if (! $ctx['is_collection_assignee']) {
            abort(403, 'Only the assigned Collection Delivery Person can upload pickup photos.');
        }

        if ($booking->booking_status === Booking::STATUS_CANCELLED) {
            return response()->json(['success' => false, 'message' => 'Cannot upload photos for a cancelled booking.'], 422);
        }

        if (! $booking->isStoreFinalizationWorkflow()) {
            $hasPickedUp = $booking->collection_picked_up_at !== null
                || in_array((string) $booking->booking_status, [
                    'picked_up',
                    'delivery_man_picked_up',
                    'store_received',
                    'store_processing',
                    'store_complete',
                    'ready_for_delivery',
                    'out_for_delivery',
                    'completed',
                ], true);

            if (! $hasPickedUp) {
                return response()->json(['success' => false, 'message' => 'Pickup Done must be marked before uploading pickup photos.'], 422);
            }
        }

        $existingCount = $booking->pickupPhotos()->count();
        if ($existingCount >= 10) {
            return response()->json(['success' => false, 'message' => 'Maximum 10 pickup photos allowed per booking.'], 422);
        }

        $validated = $request->validate([
            'photos' => ['required', 'array', 'min:1', 'max:' . max(1, 10 - $existingCount)],
            'photos.*' => ['required', 'file', 'image', 'mimes:jpeg,jpg,png,webp', 'max:5120'],
            'notes' => ['nullable', 'array'],
            'notes.*' => ['nullable', 'string', 'max:300'],
        ]);

        $person = $this->person();
        $created = [];

        foreach ($validated['photos'] as $idx => $file) {
            $ext = strtolower($file->guessExtension() ?: $file->getClientOriginalExtension() ?: 'jpg');
            $filename = \Illuminate\Support\Str::uuid()->toString() . '.' . $ext;
            $path = "pickup-photos/{$booking->id}/{$filename}";
            \Illuminate\Support\Facades\Storage::disk('local')->put($path, $file->get());

            $photo = \App\Models\BookingPickupPhoto::create([
                'booking_id' => $booking->id,
                'delivery_person_id' => $person->id,
                'disk' => 'local',
                'path' => $path,
                'original_filename' => $file->getClientOriginalName(),
                'mime_type' => $file->getMimeType() ?: 'image/jpeg',
                'file_size' => (int) $file->getSize(),
                'note' => isset($validated['notes'][$idx]) ? trim((string) $validated['notes'][$idx]) : null,
            ]);

            \App\Models\BookingAuditLog::create([
                'booking_id' => $booking->id,
                'actor_type' => 'delivery_person',
                'actor_id' => $person->id,
                'actor_name' => $person->name,
                'action' => 'pickup_photo_uploaded',
                'summary' => "Pickup photo uploaded ({$photo->original_filename}).",
                'ip_address' => $request->ip(),
            ]);

            $created[] = $photo->id;
        }

        return response()->json([
            'success' => true,
            'message' => count($created) . ' photo(s) uploaded successfully.',
        ]);
    }

    public function pickupPhotosDestroy(Request $request, Booking $booking, \App\Models\BookingPickupPhoto $photo): JsonResponse
    {
        if ((int) $photo->booking_id !== (int) $booking->id) {
            abort(404);
        }

        $this->authorizeBookingContext($booking);
        $person = $this->person();

        if ((int) $photo->delivery_person_id !== (int) $person->id) {
            abort(403, 'You can only remove your own uploaded photos.');
        }

        if ($booking->store_received_at !== null || $booking->storeHandovers()->exists() || $booking->booking_status === Booking::STATUS_CANCELLED) {
            return response()->json(['success' => false, 'message' => 'Pickup photos are read-only after Store acceptance request or handover.'], 422);
        }

        \Illuminate\Support\Facades\Storage::disk($photo->disk ?: 'local')->delete($photo->path);
        $origName = $photo->original_filename;
        $photo->delete();

        \App\Models\BookingAuditLog::create([
            'booking_id' => $booking->id,
            'actor_type' => 'delivery_person',
            'actor_id' => $person->id,
            'actor_name' => $person->name,
            'action' => 'pickup_photo_removed',
            'summary' => "Pickup photo removed ({$origName}).",
            'ip_address' => $request->ip(),
        ]);

        return response()->json([
            'success' => true,
            'message' => 'Photo removed.',
        ]);
    }

    public function pickupPhotosView(Booking $booking, \App\Models\BookingPickupPhoto $photo)
    {
        if ((int) $photo->booking_id !== (int) $booking->id) {
            abort(404);
        }

        $this->authorizeBookingContext($booking);

        $disk = \Illuminate\Support\Facades\Storage::disk($photo->disk ?: 'local');
        if (! $disk->exists($photo->path)) {
            abort(404);
        }

        return response()->file($disk->path($photo->path), [
            'Content-Type' => $photo->mime_type ?: 'image/jpeg',
            'Cache-Control' => 'private, max-age=3600',
        ]);
    }

    public function storeLocation(Booking $booking): JsonResponse
    {
        $ctx = $this->authorizeBookingContext($booking);
        if (! $ctx['is_collection_assignee']) {
            abort(403, 'Only the assigned Collection Delivery Person can view Store navigation.');
        }

        $store = $booking->assignedStore ?? $booking->store;
        if (! $store) {
            return response()->json([
                'success' => false,
                'available' => false,
                'message' => 'Store location is not available. Please contact Admin.',
            ], 404);
        }

        $parts = array_filter([
            $store->address ?? $store->street_address ?? null,
            $store->city ?? null,
            $store->postcode ?? null,
            $store->country ?? null,
        ]);
        $fullAddress = implode(', ', $parts);
        $lat = isset($store->latitude) && is_numeric($store->latitude) ? (float) $store->latitude : null;
        $lng = isset($store->longitude) && is_numeric($store->longitude) ? (float) $store->longitude : null;

        if ($fullAddress === '' && ($lat === null || $lng === null)) {
            return response()->json([
                'success' => false,
                'available' => false,
                'message' => 'Store location is not available. Please contact Admin.',
            ]);
        }

        $dest = ($lat !== null && $lng !== null) ? "{$lat},{$lng}" : $fullAddress;
        $googleMapsUrl = 'https://www.google.com/maps/dir/?api=1&destination=' . urlencode($dest) . '&travelmode=driving';

        return response()->json([
            'success' => true,
            'available' => true,
            'store_name' => $store->name ?? 'Assigned Store',
            'full_address' => $fullAddress ?: 'Address not specified',
            'postcode' => $store->postcode ?? '',
            'phone' => $store->phone ?? null,
            'latitude' => $lat,
            'longitude' => $lng,
            'google_maps_url' => $googleMapsUrl,
        ]);
    }

    public function markCollectionArrived(Request $request, \Modules\Admin\Models\DeliveryAssignment $assignment): JsonResponse
    {
        $person = $this->person();
        if ((int) $assignment->delivery_person_id !== (int) $person->id || $assignment->assignment_type !== 'customer_collection') {
            abort(403, 'Unauthorized collection assignment.');
        }

        $booking = $assignment->booking;
        if (! $booking || $booking->booking_status === Booking::STATUS_CANCELLED || $booking->collection_picked_up_at !== null) {
            return response()->json(['success' => false, 'message' => 'Arrival cannot be recorded for this booking state.'], 422);
        }

        $arrivedLog = \App\Models\BookingAuditLog::where('booking_id', $booking->id)
            ->where('action', 'collection_arrived')
            ->latest('id')
            ->first();

        if (! $arrivedLog) {
            \App\Models\BookingAuditLog::create([
                'booking_id' => $booking->id,
                'actor_type' => 'delivery_person',
                'actor_id' => $person->id,
                'actor_name' => $person->full_name ?? $person->first_name ?? 'Delivery Person',
                'action' => 'collection_arrived',
                'summary' => "Delivery Person marked arrived for Collection assignment #{$assignment->id}.",
                'changes' => [
                    'assignment_id' => $assignment->id,
                    'lat' => $request->input('latitude'),
                    'lng' => $request->input('longitude'),
                    'accuracy' => $request->input('accuracy'),
                ],
                'ip_address' => $request->ip(),
            ]);
            $arrivedAt = now()->toIso8601String();
        } else {
            $arrivedAt = $arrivedLog->created_at?->toIso8601String();
        }

        return response()->json([
            'success' => true,
            'message' => 'Arrival recorded.',
            'arrived_at' => $arrivedAt,
        ]);
    }

    public function recordCollectionContactAttempt(Request $request, \Modules\Admin\Models\DeliveryAssignment $assignment): JsonResponse
    {
        $person = $this->person();
        if ((int) $assignment->delivery_person_id !== (int) $person->id || $assignment->assignment_type !== 'customer_collection') {
            abort(403, 'Unauthorized collection assignment.');
        }

        $arrivedLog = \App\Models\BookingAuditLog::where('booking_id', $assignment->booking_id)
            ->where('action', 'collection_arrived')
            ->latest('id')
            ->first();

        if (! $arrivedLog) {
            return response()->json(['success' => false, 'message' => 'Mark your arrival first.'], 422);
        }

        $validated = $request->validate([
            'method' => ['required', 'string', 'in:Phone Call,SMS,Other'],
            'outcome' => ['required', 'string', 'max:80'],
            'note' => ['nullable', 'string', 'max:300'],
        ]);

        \App\Models\BookingAuditLog::create([
            'booking_id' => $assignment->booking_id,
            'actor_type' => 'delivery_person',
            'actor_id' => $person->id,
            'actor_name' => $person->full_name ?? $person->first_name ?? 'Delivery Person',
            'action' => 'collection_contact_attempt',
            'summary' => "Contact attempt ({$validated['method']} — {$validated['outcome']}).",
            'changes' => [
                'assignment_id' => $assignment->id,
                'method' => $validated['method'],
                'outcome' => $validated['outcome'],
                'note' => $validated['note'] ?? null,
            ],
            'ip_address' => $request->ip(),
        ]);

        $attemptsCount = \App\Models\BookingAuditLog::where('booking_id', $assignment->booking_id)
            ->where('action', 'collection_contact_attempt')
            ->count();

        return response()->json([
            'success' => true,
            'message' => 'Contact attempt recorded.',
            'attempts_count' => $attemptsCount,
        ]);
    }

    public function reportCustomerUnavailable(Request $request, \Modules\Admin\Models\DeliveryAssignment $assignment): JsonResponse
    {
        $person = $this->person();
        if ((int) $assignment->delivery_person_id !== (int) $person->id || $assignment->assignment_type !== 'customer_collection') {
            abort(403, 'Unauthorized collection assignment.');
        }

        $booking = $assignment->booking;
        if (! $booking || $booking->booking_status === Booking::STATUS_CANCELLED || $booking->collection_picked_up_at !== null) {
            return response()->json(['success' => false, 'message' => 'Cannot report unavailable for this booking state.'], 422);
        }

        $arrivedLog = \App\Models\BookingAuditLog::where('booking_id', $booking->id)
            ->where('action', 'collection_arrived')
            ->latest('id')
            ->first();

        if (! $arrivedLog) {
            return response()->json(['success' => false, 'message' => 'Mark your arrival first.'], 422);
        }

        $fineService = app(\App\Services\DeliveryNoShowFineService::class);
        $requiredWait = $fineService->getWaitingMinutes();
        $requiredContacts = $fineService->getMinContactAttempts();

        $arrivedAt = $arrivedLog->created_at ?? now();
        $waitedMinutes = (int) $arrivedAt->diffInMinutes(now());
        if ($waitedMinutes < $requiredWait) {
            $rem = $requiredWait - $waitedMinutes;
            return response()->json(['success' => false, 'message' => "Wait {$rem} more minute(s) before reporting Customer Not Available."], 422);
        }

        $attemptsCount = \App\Models\BookingAuditLog::where('booking_id', $booking->id)
            ->where('action', 'collection_contact_attempt')
            ->count();
        if ($attemptsCount < $requiredContacts) {
            $remC = $requiredContacts - $attemptsCount;
            return response()->json(['success' => false, 'message' => "Record {$remC} more contact attempt(s) first."], 422);
        }

        $validated = $request->validate([
            'reason' => ['required', 'string', 'max:120'],
            'notes' => ['nullable', 'string', 'max:500'],
        ]);

        $existing = \App\Models\OperationalFineIncident::where('booking_id', $booking->id)
            ->where('assignment_id', $assignment->id)
            ->where('fine_type', \App\Models\OperationalFineIncident::FINE_CUST_MISSED_COLLECTION)
            ->whereIn('status', [\App\Models\OperationalFineIncident::STATUS_REPORTED, \App\Models\OperationalFineIncident::STATUS_UNDER_REVIEW])
            ->first();

        if ($existing) {
            return response()->json([
                'success' => true,
                'message' => 'No-show report already submitted for Admin review.',
                'incident_reference' => $existing->incident_reference,
            ]);
        }

        $incident = $fineService->recordIncident([
            'booking_id' => $booking->id,
            'assignment_id' => $assignment->id,
            'delivery_person_id' => $person->id,
            'user_id' => $booking->user_id,
            'job_type' => \App\Models\OperationalFineIncident::JOB_COLLECTION,
            'fine_type' => \App\Models\OperationalFineIncident::FINE_CUST_MISSED_COLLECTION,
            'responsible_party' => \App\Models\OperationalFineIncident::PARTY_CUSTOMER,
            'arrived_at' => $arrivedAt,
            'contact_attempts_count' => $attemptsCount,
            'waited_minutes' => $waitedMinutes,
            'reason' => $validated['reason'],
            'evidence' => [
                'notes' => $validated['notes'] ?? null,
                'attempts' => $state['attempts'] ?? [],
                'gps' => ['lat' => $state['lat'] ?? null, 'lng' => $state['lng'] ?? null, 'accuracy' => $state['accuracy'] ?? null],
            ],
            'reported_by_id' => $person->id,
            'reported_by_type' => 'delivery_person',
            'idempotency_key' => "noshow:{$assignment->id}:" . $arrivedAt->timestamp,
        ]);

        return response()->json([
            'success' => true,
            'message' => 'Customer Not Available report submitted for Admin review.',
            'incident_reference' => $incident->incident_reference,
        ]);
    }

    public function finalDeliveryPhotosIndex(Booking $booking): JsonResponse
    {
        $person = $this->person();
        $ctx = $this->authorizeBookingContext($booking);
        $assignment = $ctx['final_assignment'];
        if (! $assignment || (int) $assignment->delivery_person_id !== (int) $person->id) {
            return response()->json(['success' => false, 'message' => 'Unauthorized.'], 403);
        }

        $photos = \App\Models\BookingFinalDeliveryPhoto::query()
            ->where('booking_id', $booking->id)
            ->where('delivery_assignment_id', $assignment->id)
            ->orderBy('id')
            ->get()
            ->map(fn ($p) => [
                'id' => $p->id,
                'original_filename' => $p->original_filename,
                'file_size' => $p->file_size,
                'notes' => $p->notes,
                'created_at' => $p->created_at?->format('d M Y, H:i'),
                'view_url' => route('delivery-person.bookings.final-delivery-photos.view', [$booking, $p]),
                'can_delete' => $booking->booking_status !== Booking::STATUS_COMPLETED,
            ]);

        return response()->json([
            'success' => true,
            'photos' => $photos,
            'count' => $photos->count(),
        ]);
    }

    public function finalDeliveryPhotosStore(Request $request, Booking $booking): JsonResponse
    {
        $person = $this->person();
        $ctx = $this->authorizeBookingContext($booking);
        $assignment = $ctx['final_assignment'];
        if (! $assignment || (int) $assignment->delivery_person_id !== (int) $person->id) {
            return response()->json(['success' => false, 'message' => 'Unauthorized.'], 403);
        }

        if ($booking->booking_status !== Booking::STATUS_ON_DELIVERY || in_array($assignment->status, [
            \Modules\Admin\Models\DeliveryAssignment::STATUS_CANCELLED,
            \Modules\Admin\Models\DeliveryAssignment::STATUS_FAILED,
            \Modules\Admin\Models\DeliveryAssignment::STATUS_COMPLETED,
        ], true)) {
            return response()->json(['success' => false, 'message' => 'Final delivery photos can only be uploaded after confirming store pickup and before completing delivery.'], 422);
        }

        $request->validate([
            'photos' => ['required', 'array', 'min:1', 'max:10'],
            'photos.*' => ['required', 'image', 'mimes:jpeg,jpg,png,webp', 'max:5120'],
            'notes' => ['nullable', 'string', 'max:500'],
        ]);

        $existingCount = \App\Models\BookingFinalDeliveryPhoto::where('booking_id', $booking->id)->count();
        $files = $request->file('photos', []);
        if (($existingCount + count($files)) > 10) {
            return response()->json(['success' => false, 'message' => 'Maximum 10 final delivery photos allowed per booking.'], 422);
        }

        $created = [];
        foreach ($files as $file) {
            $ext = strtolower($file->getClientOriginalExtension() ?: 'jpg');
            $filename = \Illuminate\Support\Str::uuid() . ".{$ext}";
            $path = "final-delivery-photos/{$booking->id}/{$filename}";
            $sourcePath = $file->getRealPath() ?: $file->getPathname();
            \Illuminate\Support\Facades\Storage::disk('local')->put($path, file_get_contents($sourcePath));

            $photo = \App\Models\BookingFinalDeliveryPhoto::create([
                'booking_id' => $booking->id,
                'delivery_assignment_id' => $assignment->id,
                'delivery_person_id' => $person->id,
                'disk' => 'local',
                'file_path' => $path,
                'original_filename' => $file->getClientOriginalName(),
                'mime_type' => $file->getMimeType() ?: 'image/jpeg',
                'file_size' => $file->getSize(),
                'notes' => $request->input('notes'),
            ]);

            \App\Models\BookingAuditLog::create([
                'booking_id' => $booking->id,
                'actor_type' => 'delivery_person',
                'actor_id' => $person->id,
                'action' => 'final_delivery_photo_uploaded',
                'summary' => "Uploaded final delivery photo #{$photo->id}",
                'metadata' => [
                    'booking_id' => $booking->id,
                    'delivery_assignment_id' => $assignment->id,
                    'delivery_person_id' => $person->id,
                    'photo_id' => $photo->id,
                    'timestamp' => now()->toIso8601String(),
                ],
                'ip_address' => $request->ip(),
            ]);

            $created[] = $photo;
        }

        return response()->json([
            'success' => true,
            'message' => count($created) . ' final delivery photo(s) uploaded.',
        ]);
    }

    public function finalDeliveryPhotosDestroy(Request $request, Booking $booking, \App\Models\BookingFinalDeliveryPhoto $photo): JsonResponse
    {
        $person = $this->person();
        $ctx = $this->authorizeBookingContext($booking);
        $assignment = $ctx['final_assignment'];
        if (! $assignment || (int) $photo->booking_id !== (int) $booking->id || (int) $photo->delivery_assignment_id !== (int) $assignment->id || (int) $photo->delivery_person_id !== (int) $person->id) {
            return response()->json(['success' => false, 'message' => 'Unauthorized.'], 403);
        }

        if ($booking->booking_status === Booking::STATUS_COMPLETED) {
            return response()->json(['success' => false, 'message' => 'Photos cannot be deleted after delivery completion.'], 422);
        }

        \Illuminate\Support\Facades\Storage::disk($photo->disk ?: 'local')->delete($photo->file_path);
        $photoId = $photo->id;
        $photo->delete();

        \App\Models\BookingAuditLog::create([
            'booking_id' => $booking->id,
            'actor_type' => 'delivery_person',
            'actor_id' => $person->id,
            'action' => 'final_delivery_photo_deleted',
            'summary' => "Deleted final delivery photo #{$photoId}",
            'metadata' => [
                'booking_id' => $booking->id,
                'delivery_assignment_id' => $assignment->id,
                'delivery_person_id' => $person->id,
                'photo_id' => $photoId,
                'timestamp' => now()->toIso8601String(),
            ],
            'ip_address' => $request->ip(),
        ]);

        return response()->json(['success' => true, 'message' => 'Photo deleted.']);
    }

    public function finalDeliveryPhotosView(Booking $booking, \App\Models\BookingFinalDeliveryPhoto $photo)
    {
        $person = $this->person();
        $ctx = $this->authorizeBookingContext($booking);
        if (! $ctx['is_final_assignee'] || (int) $photo->booking_id !== (int) $booking->id) {
            abort(403);
        }

        $disk = $photo->disk ?: 'local';
        if (! \Illuminate\Support\Facades\Storage::disk($disk)->exists($photo->file_path)) {
            abort(404);
        }

        return response(\Illuminate\Support\Facades\Storage::disk($disk)->get($photo->file_path), 200, [
            'Content-Type' => $photo->mime_type ?: 'image/jpeg',
            'Cache-Control' => 'private, max-age=3600',
        ]);
    }
}
