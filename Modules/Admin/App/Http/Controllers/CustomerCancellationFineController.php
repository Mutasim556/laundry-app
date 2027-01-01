<?php

namespace Modules\Admin\App\Http\Controllers;

use App\Http\Controllers\Controller;
use App\Services\CustomerCancellationFineService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\View\View;
use Modules\Admin\Models\Setting;

class CustomerCancellationFineController extends Controller
{
    public function __construct(
        protected CustomerCancellationFineService $fineService
    ) {}

    public function index(): View
    {
        $enabled = $this->fineService->isEnabled();
        $stage1Minor = $this->fineService->getStage1FineMinor();
        $stage2Minor = $this->fineService->getStage2FineMinor();

        return view('admin::settings.customer-cancellation-fines', [
            'enabled' => $enabled,
            'stage1Formatted' => $stage1Minor !== null ? number_format($stage1Minor / 100, 2, '.', '') : '',
            'stage2Formatted' => $stage2Minor !== null ? number_format($stage2Minor / 100, 2, '.', '') : '',
            'currency' => currencyCode(),
            'updatedBy' => Setting::get(CustomerCancellationFineService::SETTING_UPDATED_BY),
            'updatedAt' => Setting::get(CustomerCancellationFineService::SETTING_UPDATED_AT),
        ]);
    }

    public function update(Request $request): JsonResponse
    {
        $validated = $request->validate([
            'enabled' => ['required', 'boolean'],
            'stage1_amount' => ['nullable', 'numeric', 'min:0', 'max:100000'],
            'stage2_amount' => ['nullable', 'numeric', 'min:0', 'max:100000'],
        ]);

        $enabled = (bool) $validated['enabled'];
        $stage1Minor = ($validated['stage1_amount'] !== null && $validated['stage1_amount'] !== '')
            ? (string) ((int) round(((float) $validated['stage1_amount']) * 100))
            : null;
        $stage2Minor = ($validated['stage2_amount'] !== null && $validated['stage2_amount'] !== '')
            ? (string) ((int) round(((float) $validated['stage2_amount']) * 100))
            : null;

        $adminName = Auth::guard('admin')->user()?->name ?? 'Admin';
        $now = now()->format('d M Y, H:i');

        Setting::set(CustomerCancellationFineService::SETTING_ENABLED, $enabled ? '1' : '0');
        Setting::set(CustomerCancellationFineService::SETTING_STAGE1_MINOR, $stage1Minor);
        Setting::set(CustomerCancellationFineService::SETTING_STAGE2_MINOR, $stage2Minor);
        Setting::set(CustomerCancellationFineService::SETTING_UPDATED_BY, $adminName);
        Setting::set(CustomerCancellationFineService::SETTING_UPDATED_AT, $now);

        return response()->json([
            'success' => true,
            'message' => 'Customer Cancellation Fines settings updated successfully.',
            'enabled' => $enabled,
            'stage1_formatted' => $stage1Minor !== null ? number_format(((int) $stage1Minor) / 100, 2, '.', '') : 'Not Configured',
            'stage2_formatted' => $stage2Minor !== null ? number_format(((int) $stage2Minor) / 100, 2, '.', '') : 'Not Configured',
            'currency' => currencyCode(),
            'updated_by' => $adminName,
            'updated_at' => $now,
        ]);
    }

    public function bookingCancellationPreview(\App\Models\Booking $booking): JsonResponse
    {
        $pendingRequest = $booking->cancellationRequests()
            ->where('status', \App\Models\CustomerCancellationRequest::STATUS_PENDING_REVIEW)
            ->first();

        $source = $pendingRequest ? 'customer_requested' : 'admin_initiated';
        $preview = $this->fineService->previewFine($booking);

        $everCollection = $booking->deliveryAssignments()->where('assignment_type', 'customer_collection')->exists()
            || $booking->booking_status === \App\Models\Booking::STATUS_DELIVERY_MAN_ASSIGNED;
        $currentCollection = $booking->deliveryAssignments()->where('assignment_type', 'customer_collection')->where('status', '!=', 'unassigned')->exists();
        $hasStore = $booking->assigned_store_id !== null || $booking->store_id !== null;

        $walletReleaseRequiresReview = ($hasStore || $everCollection) && (int) $preview['wallet_reserved_minor'] > 0;

        if ($source === 'admin_initiated') {
            $preview['applicable_fine_minor'] = 0;
            $preview['fine_retained_minor'] = 0;
            $preview['wallet_release_minor'] = $walletReleaseRequiresReview ? 0 : $preview['wallet_reserved_minor'];
            $preview['unpaid_fine_minor'] = 0;
        }

        return response()->json([
            'success' => true,
            'reference' => $booking->reference,
            'customer_name' => $booking->customer_name ?: ($booking->user?->name ?? 'Customer'),
            'booking_status' => $booking->booking_status === \App\Models\Booking::STATUS_DELIVERY_MAN_ASSIGNED
                ? 'Collection Delivery Person Assigned'
                : $booking->getStatusLabel(),
            'has_store_assignment' => $hasStore,
            'current_collection_assigned' => $currentCollection,
            'ever_collection_assigned' => $everCollection,
            'wallet_release_requires_review' => $walletReleaseRequiresReview,
            'cancellation_source' => $source,
            'customer_request' => $pendingRequest ? [
                'id' => $pendingRequest->id,
                'reason' => $pendingRequest->reason,
                'description' => $pendingRequest->description,
                'created_at' => $pendingRequest->created_at?->format('d M Y, H:i'),
            ] : null,
            'preview' => $preview,
        ]);
    }

    public function approveRequest(Request $request, \App\Models\CustomerCancellationRequest $cancellationRequest): JsonResponse
    {
        $validated = $request->validate([
            'admin_notes' => ['nullable', 'string', 'max:500'],
        ]);

        return \Illuminate\Support\Facades\DB::transaction(function () use ($cancellationRequest, $validated, $request) {
            $lockedReq = \App\Models\CustomerCancellationRequest::whereKey($cancellationRequest->id)->lockForUpdate()->firstOrFail();
            if ($lockedReq->status !== \App\Models\CustomerCancellationRequest::STATUS_PENDING_REVIEW) {
                return response()->json(['success' => false, 'message' => 'This cancellation request has already been processed.'], 422);
            }

            $booking = \App\Models\Booking::whereKey($lockedReq->booking_id)->lockForUpdate()->firstOrFail();
            if ($booking->booking_status === \App\Models\Booking::STATUS_CANCELLED) {
                return response()->json(['success' => false, 'message' => 'Booking is already cancelled.'], 422);
            }

            $fineMinor = (int) $lockedReq->fine_applied_minor;
            $settlement = ['retained_minor' => 0, 'released_minor' => 0, 'unpaid_minor' => $fineMinor];
            if ((int) $booking->wallet_allocated_minor > 0) {
                $settlement = $this->fineService->settleFineAndWallet(
                    $booking,
                    $fineMinor,
                    $lockedReq->reason,
                    "req_settle:{$lockedReq->id}"
                );
            }

            $booking->forceFill([
                'booking_status' => \App\Models\Booking::STATUS_CANCELLED,
                'cancelled_at' => now(),
                'cancelled_by_admin_id' => Auth::guard('admin')->id(),
                'cancellation_reason' => $lockedReq->reason . ($lockedReq->description ? ' — ' . $lockedReq->description : ''),
            ])->save();

            $lockedReq->forceFill([
                'status' => \App\Models\CustomerCancellationRequest::STATUS_APPROVED,
                'wallet_released_minor' => $settlement['released_minor'],
                'unpaid_fine_minor' => $settlement['unpaid_minor'],
                'reviewed_by_admin_id' => Auth::guard('admin')->id(),
                'reviewed_at' => now(),
                'admin_notes' => $validated['admin_notes'] ?? null,
                'settled_at' => now(),
            ])->save();

            \App\Models\BookingAuditLog::create([
                'booking_id' => $booking->id,
                'actor_type' => 'admin',
                'actor_id' => Auth::guard('admin')->id(),
                'actor_name' => Auth::guard('admin')->user()?->name ?? 'Admin',
                'action' => 'cancellation_request_approved',
                'summary' => "Approved customer cancellation request (#{$lockedReq->id}). Fine: {$lockedReq->currency} " . number_format($fineMinor / 100, 2),
                'ip_address' => $request->ip(),
            ]);

            return response()->json([
                'success' => true,
                'message' => 'Cancellation request approved and settled.',
            ]);
        });
    }

    public function rejectRequest(Request $request, \App\Models\CustomerCancellationRequest $cancellationRequest): JsonResponse
    {
        $validated = $request->validate([
            'admin_notes' => ['required', 'string', 'min:3', 'max:500'],
        ]);

        if ($cancellationRequest->status !== \App\Models\CustomerCancellationRequest::STATUS_PENDING_REVIEW) {
            return response()->json(['success' => false, 'message' => 'This cancellation request has already been processed.'], 422);
        }

        $cancellationRequest->forceFill([
            'status' => \App\Models\CustomerCancellationRequest::STATUS_REJECTED,
            'reviewed_by_admin_id' => Auth::guard('admin')->id(),
            'reviewed_at' => now(),
            'admin_notes' => $validated['admin_notes'],
        ])->save();

        \App\Models\BookingAuditLog::create([
            'booking_id' => $cancellationRequest->booking_id,
            'actor_type' => 'admin',
            'actor_id' => Auth::guard('admin')->id(),
            'actor_name' => Auth::guard('admin')->user()?->name ?? 'Admin',
            'action' => 'cancellation_request_rejected',
            'summary' => "Rejected customer cancellation request (#{$cancellationRequest->id}): {$validated['admin_notes']}",
            'ip_address' => $request->ip(),
        ]);

        return response()->json([
            'success' => true,
            'message' => 'Cancellation request rejected. Booking remains active.',
        ]);
    }
}
