<?php

namespace App\Services;

use App\Models\Booking;
use App\Models\BookingAuditLog;
use App\Models\BookingStoreHandover;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Modules\Admin\Models\DeliveryAssignment;

class BookingStageResetService
{
    /**
     * Ordered workflow stages for recovery.
     *
     * @var array<int, string>
     */
    public const WORKFLOW_ORDER = [
        Booking::STATUS_PROCESSING,
        Booking::STATUS_STORE_ASSIGNED,
        Booking::STATUS_DELIVERY_MAN_ASSIGNED,
        Booking::STATUS_FINALIZED,
        Booking::STATUS_DELIVERY_MAN_PICKED_UP,
        Booking::STATUS_STORE_RECEIVED,
        Booking::STATUS_STORE_PROCESSING,
        Booking::STATUS_STORE_COMPLETE,
        Booking::STATUS_DELIVERY_MAN_ASSIGNED_FOR_STORE_PICKUP,
        Booking::STATUS_ON_DELIVERY,
    ];

    /**
     * Check whether the booking has EVER received a verified successful online payment (Stripe/PayPal),
     * even if subsequently refunded or partially refunded.
     */
    public function hasVerifiedOnlinePayment(Booking $booking): bool
    {
        return $booking->customerPayments()
            ->whereIn('payment_method', ['stripe', 'paypal'])
            ->where(function ($q) {
                $q->whereIn('status', ['paid', 'succeeded', 'captured', 'completed', 'refunded', 'partially_refunded'])
                    ->orWhereNotNull('verified_at');
            })
            ->exists();
    }

    /**
     * @return array<int, array{value: string, label: string}>
     */
    public function getValidTargetStages(Booking $booking): array
    {
        if (in_array($booking->booking_status, [Booking::STATUS_COMPLETED, Booking::STATUS_CANCELLED], true)) {
            return [];
        }

        $idx = array_search($booking->booking_status, self::WORKFLOW_ORDER, true);
        if ($idx === false || $idx === 0) {
            return [];
        }

        $options = [];
        for ($i = 0; $i < $idx; $i++) {
            $st = self::WORKFLOW_ORDER[$i];
            $options[] = [
                'value' => $st,
                'label' => Booking::STATUS_LABELS[$st] ?? ucwords(str_replace('_', ' ', $st)),
            ];
        }

        return $options;
    }

    /**
     * @return array<string, mixed>
     */
    public function preview(Booking $booking, string $targetStage): array
    {
        if ($this->hasVerifiedOnlinePayment($booking)) {
            return [
                'allowed' => false,
                'code' => 'ONLINE_PAYMENT_STAGE_RESET_LOCKED',
                'blocking_reason' => 'This booking has a completed online payment. Returning to an earlier booking stage is not allowed.',
                'impacts' => [
                    ['area' => 'Online Payment Lock', 'status' => 'Blocked', 'detail' => 'Verified online payment exists in booking history.'],
                ],
            ];
        }

        $validValues = array_column($this->getValidTargetStages($booking), 'value');
        if (! in_array($targetStage, $validValues, true)) {
            return [
                'allowed' => false,
                'blocking_reason' => 'Selected target stage is not a valid earlier stage for this booking.',
                'impacts' => [],
            ];
        }

        $targetIdx = array_search($targetStage, self::WORKFLOW_ORDER, true);
        $hasAcceptedHandover = BookingStoreHandover::query()
            ->where('booking_id', $booking->id)
            ->where('status', BookingStoreHandover::STATUS_ACCEPTED)
            ->exists();

        $activeColJob = $booking->deliveryAssignments()
            ->where('assignment_type', 'customer_collection')
            ->whereNotIn('status', ['cancelled', 'declined'])
            ->latest('id')
            ->first();

        $activeFinalJob = $booking->deliveryAssignments()
            ->where('assignment_type', DeliveryAssignment::TYPE_FINAL_DELIVERY)
            ->whereNotIn('status', ['cancelled', 'declined'])
            ->latest('id')
            ->first();

        $impacts = [];
        $blocked = false;
        $blockingReason = null;

        // Block resetting before Store Received if Store physically accepted handover
        $storeReceivedIdx = array_search(Booking::STATUS_STORE_RECEIVED, self::WORKFLOW_ORDER, true);
        if ($hasAcceptedHandover && $targetIdx < $storeReceivedIdx) {
            $blocked = true;
            $blockingReason = 'Store has already confirmed physical handover of laundry. Resolve physical custody/return before resetting earlier than Store Received.';
            $impacts[] = ['area' => 'Store Handover', 'status' => 'Blocked', 'detail' => 'Confirmed physical handover exists.'];
        } else {
            $impacts[] = ['area' => 'Store Handover', 'status' => 'No Change Needed', 'detail' => 'No conflicting confirmed handover.'];
        }

        // Check Collection Job physical pickup
        $processingIdx = array_search(Booking::STATUS_PROCESSING, self::WORKFLOW_ORDER, true);
        if ($activeColJob && $activeColJob->picked_up_at !== null && $targetIdx <= $processingIdx) {
            $blocked = true;
            $blockingReason = $blockingReason ?: 'Collection Delivery Person has a recorded physical pickup timestamp. Resolve physical custody before resetting to Processing.';
            $impacts[] = ['area' => 'Collection Job', 'status' => 'Blocked', 'detail' => 'Physical pickup recorded at ' . $activeColJob->picked_up_at->format('d M Y, H:i') . '.'];
        } elseif ($activeColJob && $targetIdx < array_search(Booking::STATUS_DELIVERY_MAN_ASSIGNED, self::WORKFLOW_ORDER, true)) {
            $impacts[] = ['area' => 'Collection Assignment', 'status' => 'Can Safely Reverse', 'detail' => 'Active un-picked-up assignment will be marked cancelled (history preserved).'];
        } else {
            $impacts[] = ['area' => 'Collection Job', 'status' => 'No Change Needed', 'detail' => 'Compatible with target stage.'];
        }

        // Check Final Delivery Job
        $finalAssignedIdx = array_search(Booking::STATUS_DELIVERY_MAN_ASSIGNED_FOR_STORE_PICKUP, self::WORKFLOW_ORDER, true);
        if ($activeFinalJob && $targetIdx < $finalAssignedIdx) {
            if ($activeFinalJob->picked_up_at !== null) {
                $blocked = true;
                $blockingReason = $blockingReason ?: 'Final Delivery Person has already picked up laundry from Store.';
                $impacts[] = ['area' => 'Final Delivery Job', 'status' => 'Blocked', 'detail' => 'Store pickup already recorded.'];
            } else {
                $impacts[] = ['area' => 'Final Delivery Job', 'status' => 'Can Safely Reverse', 'detail' => 'Active final delivery assignment will be marked cancelled (history preserved).'];
            }
        }

        $impacts[] = ['area' => 'Payments & Earnings', 'status' => 'No Change Needed', 'detail' => 'Verified payments, commissions, and settled earnings remain untouched.'];

        return [
            'allowed' => ! $blocked,
            'blocking_reason' => $blockingReason,
            'current_stage_label' => Booking::STATUS_LABELS[$booking->booking_status] ?? $booking->booking_status,
            'target_stage_label' => Booking::STATUS_LABELS[$targetStage] ?? $targetStage,
            'impacts' => $impacts,
        ];
    }

    public function execute(Booking $booking, string $targetStage, int $adminId, string $reason, ?string $notes = null): Booking
    {
        return DB::transaction(function () use ($booking, $targetStage, $adminId, $reason, $notes) {
            /** @var Booking $locked */
            $locked = Booking::whereKey($booking->id)->lockForUpdate()->firstOrFail();

            $preview = $this->preview($locked, $targetStage);
            if (! $preview['allowed']) {
                throw ValidationException::withMessages([
                    'target_stage' => [$preview['blocking_reason'] ?? 'Stage reset is blocked.'],
                ]);
            }

            $oldStatus = $locked->booking_status;
            $targetIdx = array_search($targetStage, self::WORKFLOW_ORDER, true);
            $jobChanges = [];

            // Clear downstream completed_operational_stages after targetStage
            $stages = is_array($locked->completed_operational_stages) ? $locked->completed_operational_stages : [];
            for ($i = $targetIdx + 1; $i < count(self::WORKFLOW_ORDER); $i++) {
                unset($stages[self::WORKFLOW_ORDER[$i]]);
            }
            $locked->completed_operational_stages = $stages;

            // If resetting before Store Assigned (e.g. Processing), clear active store pointer while preserving history
            if ($targetIdx < array_search(Booking::STATUS_STORE_ASSIGNED, self::WORKFLOW_ORDER, true)) {
                $locked->assigned_store_id = null;
                \Modules\Admin\App\Models\BookingStoreAssignment::query()
                    ->where('booking_id', $locked->id)
                    ->where('is_current', true)
                    ->update(['is_current' => false]);
            }

            if ($targetIdx < array_search(Booking::STATUS_DELIVERY_MAN_ASSIGNED, self::WORKFLOW_ORDER, true)) {
                $colJobs = $locked->deliveryAssignments()
                    ->where('assignment_type', 'customer_collection')
                    ->whereNotIn('status', ['cancelled', 'declined'])
                    ->get();
                foreach ($colJobs as $cj) {
                    $cj->update(['status' => 'cancelled']);
                    $jobChanges[] = "Collection job #{$cj->id} marked cancelled";
                }
            }

            if ($targetIdx < array_search(Booking::STATUS_DELIVERY_MAN_ASSIGNED_FOR_STORE_PICKUP, self::WORKFLOW_ORDER, true)) {
                $fdJobs = $locked->deliveryAssignments()
                    ->where('assignment_type', DeliveryAssignment::TYPE_FINAL_DELIVERY)
                    ->whereNotIn('status', ['cancelled', 'declined'])
                    ->get();
                foreach ($fdJobs as $fj) {
                    $fj->update(['status' => 'cancelled']);
                    $jobChanges[] = "Final delivery job #{$fj->id} marked cancelled";
                }
            }

            $locked->booking_status = $targetStage;
            $locked->version = ((int) $locked->version) + 1;
            $locked->save();

            BookingAuditLog::create([
                'booking_id' => $locked->id,
                'actor_type' => 'admin',
                'actor_id' => $adminId,
                'action' => 'stage_reset_by_admin',
                'summary' => 'Stage Reset by Admin',
                'changes' => [
                    'before_status' => $oldStatus,
                    'after_status' => $targetStage,
                    'reason' => trim($reason),
                    'notes' => $notes ? trim($notes) : null,
                    'job_changes' => $jobChanges,
                ],
            ]);

            return $locked->fresh();
        });
    }
}
