<?php

namespace App\Services;

use App\Models\Booking;
use App\Models\BookingAuditLog;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class BookingCancellationService
{
    /**
     * @return array{allowed: bool, code: string, reason: ?string}
     */
    public function canCustomerCancel(Booking $booking): array
    {
        if ($booking->booking_status === Booking::STATUS_CANCELLED) {
            return [
                'allowed' => false,
                'code' => 'already_cancelled',
                'reason' => 'This booking is already cancelled.',
            ];
        }

        if ($booking->booking_status === Booking::STATUS_COMPLETED) {
            return [
                'allowed' => false,
                'code' => 'already_completed',
                'reason' => 'Completed bookings cannot be cancelled.',
            ];
        }

        $hasCollectionAssignment = $booking->deliveryAssignments()
            ->where('assignment_type', 'customer_collection')
            ->exists();

        if ($hasCollectionAssignment) {
            return [
                'allowed' => false,
                'code' => 'delivery_person_assigned',
                'reason' => 'You can no longer cancel this booking because a Delivery Person has been assigned. Please contact support.',
            ];
        }

        $blockedStages = [
            Booking::STATUS_DELIVERY_MAN_ASSIGNED,
            Booking::STATUS_DELIVERY_MAN_PICKED_UP,
            Booking::STATUS_STORE_RECEIVED,
            Booking::STATUS_STORE_PROCESSING,
            Booking::STATUS_STORE_COMPLETE,
            Booking::STATUS_DELIVERY_MAN_ASSIGNED_FOR_STORE_PICKUP,
            Booking::STATUS_ON_DELIVERY,
        ];

        if (in_array($booking->booking_status, $blockedStages, true)) {
            return [
                'allowed' => false,
                'code' => 'operational_stage_started',
                'reason' => 'Cancellation is unavailable because operational processing has already started. Please contact support.',
            ];
        }

        return [
            'allowed' => true,
            'code' => 'eligible',
            'reason' => null,
        ];
    }

    /**
     * @return array{allowed: bool, code: string, reason: ?string}
     */
    public function canAdminCancel(Booking $booking): array
    {
        if ($booking->booking_status === Booking::STATUS_CANCELLED) {
            return [
                'allowed' => false,
                'code' => 'already_cancelled',
                'reason' => 'Booking is already cancelled.',
            ];
        }

        if ($booking->booking_status === Booking::STATUS_COMPLETED) {
            return [
                'allowed' => false,
                'code' => 'already_completed',
                'reason' => 'Completed bookings cannot be cancelled.',
            ];
        }

        return [
            'allowed' => true,
            'code' => 'eligible',
            'reason' => null,
        ];
    }

    public function cancelByCustomer(Booking $booking, ?int $userId, string $reason, ?string $notes = null): Booking
    {
        return DB::transaction(function () use ($booking, $userId, $reason, $notes) {
            /** @var Booking $locked */
            $locked = Booking::whereKey($booking->id)->lockForUpdate()->firstOrFail();

            $eligibility = $this->canCustomerCancel($locked);
            if (! $eligibility['allowed']) {
                $msg = $eligibility['code'] === 'delivery_person_assigned'
                    ? 'This booking can no longer be cancelled because a Delivery Person has been assigned.'
                    : ($eligibility['reason'] ?? 'This booking cannot be cancelled.');
                throw ValidationException::withMessages(['cancellation' => [$msg]]);
            }

            $oldStatus = $locked->booking_status;
            $fullReason = $notes ? trim($reason) . ' — ' . trim($notes) : trim($reason);

            $locked->booking_status = Booking::STATUS_CANCELLED;
            $locked->cancelled_at = now();
            $locked->cancellation_reason = $fullReason;
            $locked->version = ((int) $locked->version) + 1;
            $locked->save();

            if ((int) $locked->wallet_allocated_minor > 0 && empty($locked->store_id)) {
                app(CustomerWalletService::class)->releaseBookingReservation(
                    $locked,
                    'Booking cancelled by customer before store assignment'
                );
            }

            BookingAuditLog::create([
                'booking_id' => $locked->id,
                'actor_type' => 'customer',
                'actor_id' => $userId,
                'action' => 'cancelled_by_customer',
                'summary' => 'Booking cancelled by customer',
                'changes' => [
                    'before_status' => $oldStatus,
                    'after_status' => Booking::STATUS_CANCELLED,
                    'cancellation_reason' => $fullReason,
                ],
            ]);

            return $locked->fresh();
        });
    }

    /**
     * @param  array{apply_charge?: bool, charge_amount_minor?: int, charge_reason?: ?string, admin_notes?: ?string}  $chargeOptions
     */
    public function cancelByAdmin(Booking $booking, int $adminId, string $reason, array $chargeOptions = []): Booking
    {
        return DB::transaction(function () use ($booking, $adminId, $reason, $chargeOptions) {
            /** @var Booking $locked */
            $locked = Booking::whereKey($booking->id)->lockForUpdate()->firstOrFail();

            $eligibility = $this->canAdminCancel($locked);
            if (! $eligibility['allowed']) {
                throw ValidationException::withMessages(['cancellation' => [$eligibility['reason'] ?? 'Booking cannot be cancelled.']]);
            }

            $oldStatus = $locked->booking_status;
            $applyCharge = ! empty($chargeOptions['apply_charge']);
            $chargeMinor = $applyCharge ? max(0, (int) ($chargeOptions['charge_amount_minor'] ?? 0)) : 0;
            $chargeReason = $applyCharge ? trim((string) ($chargeOptions['charge_reason'] ?? '')) : null;
            $adminNotes = trim((string) ($chargeOptions['admin_notes'] ?? ''));

            $postPickupStages = [
                Booking::STATUS_DELIVERY_MAN_PICKED_UP,
                Booking::STATUS_STORE_RECEIVED,
                Booking::STATUS_STORE_PROCESSING,
                Booking::STATUS_STORE_COMPLETE,
                Booking::STATUS_DELIVERY_MAN_ASSIGNED_FOR_STORE_PICKUP,
                Booking::STATUS_ON_DELIVERY,
            ];
            $custodyFollowUp = in_array($oldStatus, $postPickupStages, true);

            $locked->booking_status = Booking::STATUS_CANCELLED;
            $locked->cancelled_at = now();
            $locked->cancelled_by_admin_id = $adminId;
            $locked->cancellation_reason = trim($reason);
            $locked->version = ((int) $locked->version) + 1;
            $locked->save();

            BookingAuditLog::create([
                'booking_id' => $locked->id,
                'actor_type' => 'admin',
                'actor_id' => $adminId,
                'action' => 'cancelled_by_admin',
                'summary' => 'Booking cancelled by admin',
                'changes' => [
                    'before_status' => $oldStatus,
                    'after_status' => Booking::STATUS_CANCELLED,
                    'cancellation_reason' => trim($reason),
                    'manual_charge_applied' => $applyCharge && $chargeMinor > 0,
                    'manual_charge_minor' => $chargeMinor,
                    'manual_charge_currency' => $locked->currency ?: 'GBP',
                    'manual_charge_status' => ($applyCharge && $chargeMinor > 0) ? 'recorded_outstanding' : null,
                    'manual_charge_reason' => $chargeReason,
                    'admin_notes' => $adminNotes ?: null,
                    'physical_custody_follow_up_required' => $custodyFollowUp,
                ],
            ]);

            return $locked->fresh();
        });
    }
}
