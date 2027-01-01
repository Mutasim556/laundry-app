<?php

namespace Modules\Admin\App\Http\Controllers;

use App\Http\Controllers\Controller;
use App\Models\OperationalFineIncident;
use App\Services\DeliveryNoShowFineService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\View\View;
use Modules\Admin\Models\Setting;

class DeliveryNoShowFineController extends Controller
{
    public function __construct(
        protected DeliveryNoShowFineService $fineService
    ) {}

    public function settings(): View
    {
        $fmt = fn (?int $m) => $m !== null ? number_format($m / 100, 2, '.', '') : '';

        return view('admin::settings.delivery-no-show-fines', [
            'enabled' => $this->fineService->isEnabled(),
            'dpCollection' => $fmt($this->fineService->getFineMinor(OperationalFineIncident::FINE_DP_COLLECTION)),
            'dpFinalDelivery' => $fmt($this->fineService->getFineMinor(OperationalFineIncident::FINE_DP_FINAL_DELIVERY)),
            'custCollection' => $fmt($this->fineService->getFineMinor(OperationalFineIncident::FINE_CUST_MISSED_COLLECTION)),
            'waitingMinutes' => $this->fineService->getWaitingMinutes(),
            'minContacts' => $this->fineService->getMinContactAttempts(),
            'currency' => currencyCode(),
            'updatedBy' => Setting::get(DeliveryNoShowFineService::SETTING_UPDATED_BY),
            'updatedAt' => Setting::get(DeliveryNoShowFineService::SETTING_UPDATED_AT),
        ]);
    }

    public function updateSettings(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'enabled' => ['required', 'boolean'],
            'dp_collection' => ['nullable', 'numeric', 'min:0', 'max:100000'],
            'dp_final_delivery' => ['nullable', 'numeric', 'min:0', 'max:100000'],
            'cust_collection' => ['nullable', 'numeric', 'min:0', 'max:100000'],
            'waiting_minutes' => ['required', 'integer', 'min:1', 'max:120'],
            'min_contacts' => ['required', 'integer', 'min:1', 'max:10'],
        ]);

        $toMinor = fn ($v) => ($v !== null && $v !== '') ? (string) ((int) round(((float) $v) * 100)) : null;
        $adminName = Auth::guard('admin')->user()?->name ?? 'Admin';
        $now = now()->format('d M Y, H:i');

        Setting::set(DeliveryNoShowFineService::SETTING_ENABLED, $validated['enabled'] ? '1' : '0');
        Setting::set(DeliveryNoShowFineService::SETTING_DP_COLLECTION_MINOR, $toMinor($validated['dp_collection'] ?? null));
        Setting::set(DeliveryNoShowFineService::SETTING_DP_FINAL_DELIVERY_MINOR, $toMinor($validated['dp_final_delivery'] ?? null));
        Setting::set(DeliveryNoShowFineService::SETTING_CUST_MISSED_COLLECTION_MINOR, $toMinor($validated['cust_collection'] ?? null));
        Setting::set(DeliveryNoShowFineService::SETTING_WAITING_MINUTES, (string) $validated['waiting_minutes']);
        Setting::set(DeliveryNoShowFineService::SETTING_MIN_CONTACT_ATTEMPTS, (string) $validated['min_contacts']);
        Setting::set(DeliveryNoShowFineService::SETTING_UPDATED_BY, $adminName);
        Setting::set(DeliveryNoShowFineService::SETTING_UPDATED_AT, $now);

        return response()->json([
            'success' => true,
            'message' => 'Delivery & No-Show Fines settings updated successfully.',
            'enabled' => (bool) $validated['enabled'],
            'updated_by' => $adminName,
            'updated_at' => $now,
        ]);
    }

    public function index(Request $request): View
    {
        $incidents = OperationalFineIncident::query()
            ->with(['booking:id,reference', 'deliveryPerson', 'user:id,name,email'])
            ->latest('id')
            ->paginate(20);

        return view('admin::delivery-no-show-incidents.index', [
            'incidents' => $incidents,
            'currency' => currencyCode(),
        ]);
    }

    public function approve(Request $request, OperationalFineIncident $incident): JsonResponse
    {
        $validated = $request->validate([
            'admin_notes' => ['nullable', 'string', 'max:500'],
            'authorize_wallet_debit' => ['nullable', 'boolean'],
        ]);

        $adminId = (int) (Auth::guard('admin')->id() ?? 0);

        try {
            $updated = $this->fineService->approveAndSettle(
                $incident,
                $adminId,
                $validated['admin_notes'] ?? null,
                (bool) ($validated['authorize_wallet_debit'] ?? false)
            );
        } catch (\InvalidArgumentException $e) {
            return response()->json(['success' => false, 'message' => $e->getMessage()], 422);
        }

        $booking = $updated->booking()->first();
        $bookingCancelled = false;
        if ($booking && ! in_array($booking->booking_status, [\App\Models\Booking::STATUS_CANCELLED, \App\Models\Booking::STATUS_COMPLETED], true)) {
            try {
                app(\App\Services\BookingCancellationService::class)->cancelByAdmin(
                    $booking,
                    $adminId,
                    "Cancelled automatically after approving incident {$updated->incident_reference}"
                );
                $bookingCancelled = true;
                $walletSvc = app(\App\Services\CustomerWalletService::class);
                $walletSvc->releaseBookingReservation($booking, "Booking cancelled after incident {$updated->incident_reference}");
                if ((int) $updated->outstanding_minor > 0 && $booking->user_id) {
                    $w = \App\Models\CustomerWallet::where('user_id', $booking->user_id)->first();
                    $debit = min((int) $updated->outstanding_minor, (int) ($w?->available_minor ?? 0));
                    if ($debit > 0) {
                        $walletSvc->adminAdjustWallet(
                            (int) $booking->user_id,
                            -$debit,
                            $adminId,
                            "Customer Missed Collection Fine ({$updated->incident_reference}) for {$booking->reference}",
                            "inc-fine-debit:{$updated->id}"
                        );
                        $updated->forceFill([
                            'collected_minor' => (int) $updated->collected_minor + $debit,
                            'outstanding_minor' => max(0, (int) $updated->outstanding_minor - $debit),
                        ])->save();
                    }
                }
            } catch (\Throwable $e) {
                // Keep incident approved even if booking cancellation encounters a guard
            }
        }

        return response()->json([
            'success' => true,
            'message' => $bookingCancelled
                ? "Incident {$updated->incident_reference} approved and booking cancelled."
                : "Incident {$updated->incident_reference} approved.",
            'status' => $updated->status,
            'booking_cancelled' => $bookingCancelled,
        ]);
    }

    public function reject(Request $request, OperationalFineIncident $incident): JsonResponse
    {
        $validated = $request->validate([
            'admin_notes' => ['required', 'string', 'min:3', 'max:500'],
        ]);

        $updated = $this->fineService->rejectIncident(
            $incident,
            (int) (Auth::guard('admin')->id() ?? 0),
            $validated['admin_notes']
        );

        return response()->json([
            'success' => true,
            'message' => "Incident {$updated->incident_reference} rejected.",
            'status' => $updated->status,
        ]);
    }

    public function bookingIncidents(\App\Models\Booking $booking): JsonResponse
    {
        $incidents = OperationalFineIncident::query()
            ->where('booking_id', $booking->id)
            ->with(['deliveryPerson', 'user:id,name,email', 'reviewedByAdmin:id,name'])
            ->latest('id')
            ->get();

        $curr = $booking->currency ?: currencyCode();
        $total = $incidents->count();
        $pending = $incidents->whereIn('status', [OperationalFineIncident::STATUS_REPORTED, OperationalFineIncident::STATUS_UNDER_REVIEW])->count();
        $approvedMinor = (int) $incidents->whereIn('status', [OperationalFineIncident::STATUS_APPROVED, OperationalFineIncident::STATUS_APPLIED])->sum('assessed_minor');
        $collectedMinor = (int) $incidents->sum('collected_minor');

        $formatRow = function (OperationalFineIncident $inc) use ($curr) {
            $isCustFinal = $inc->fine_type === OperationalFineIncident::FINE_CUST_MISSED_FINAL_DELIVERY;
            $isPending = in_array($inc->status, [OperationalFineIncident::STATUS_REPORTED, OperationalFineIncident::STATUS_UNDER_REVIEW], true);

            return [
                'id' => $inc->id,
                'incident_reference' => $inc->incident_reference,
                'job_type' => $inc->job_type,
                'fine_type' => $inc->fine_type,
                'fine_type_label' => ucwords(str_replace('_', ' ', $inc->fine_type)),
                'responsible_party' => ucwords(str_replace('_', ' ', $inc->responsible_party)),
                'delivery_person_name' => $inc->deliveryPerson?->full_name ?? $inc->deliveryPerson?->first_name ?? '—',
                'status' => $inc->status,
                'status_label' => ucfirst(str_replace('_', ' ', $inc->status)),
                'currency' => $inc->currency ?: $curr,
                'assessed_formatted' => number_format($inc->assessed_minor / 100, 2),
                'collected_formatted' => number_format($inc->collected_minor / 100, 2),
                'outstanding_formatted' => number_format($inc->outstanding_minor / 100, 2),
                'reason' => $inc->reason,
                'arrived_at' => $inc->arrived_at?->format('d M Y, H:i') ?? '—',
                'waited_minutes' => $inc->waited_minutes,
                'contact_attempts_count' => $inc->contact_attempts_count,
                'evidence' => $inc->evidence,
                'admin_notes' => $inc->admin_notes,
                'reviewed_by' => $inc->reviewedByAdmin?->name,
                'created_at' => $inc->created_at?->format('d M Y, H:i') ?? '—',
                'can_approve_fine' => $isPending && ! $isCustFinal,
                'can_reject' => $isPending,
                'rescheduling_only' => $isCustFinal,
            ];
        };

        return response()->json([
            'success' => true,
            'currency' => $curr,
            'kpis' => [
                'total' => $total,
                'pending' => $pending,
                'approved_formatted' => number_format($approvedMinor / 100, 2),
                'collected_formatted' => number_format($collectedMinor / 100, 2),
            ],
            'collection' => $incidents->where('job_type', OperationalFineIncident::JOB_COLLECTION)->map($formatRow)->values(),
            'final_delivery' => $incidents->where('job_type', OperationalFineIncident::JOB_FINAL_DELIVERY)->map($formatRow)->values(),
        ]);
    }
}
