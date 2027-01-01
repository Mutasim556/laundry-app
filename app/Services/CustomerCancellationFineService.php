<?php

namespace App\Services;

use App\Models\Booking;
use App\Models\CustomerCancellationRequest;
use App\Models\CustomerWallet;
use App\Models\CustomerWalletTransaction;
use Illuminate\Support\Facades\DB;
use Modules\Admin\Models\Setting;

class CustomerCancellationFineService
{
    public const SETTING_ENABLED = 'customer_cancellation_fines_enabled';
    public const SETTING_STAGE1_MINOR = 'customer_cancellation_fine_stage1_minor';
    public const SETTING_STAGE2_MINOR = 'customer_cancellation_fine_stage2_minor';
    public const SETTING_UPDATED_BY = 'customer_cancellation_fines_updated_by';
    public const SETTING_UPDATED_AT = 'customer_cancellation_fines_updated_at';

    public function isEnabled(): bool
    {
        return (string) Setting::get(self::SETTING_ENABLED, '0') === '1';
    }

    public function getStage1FineMinor(): ?int
    {
        $val = Setting::get(self::SETTING_STAGE1_MINOR);

        return ($val === null || $val === '') ? null : max(0, (int) $val);
    }

    public function getStage2FineMinor(): ?int
    {
        $val = Setting::get(self::SETTING_STAGE2_MINOR);

        return ($val === null || $val === '') ? null : max(0, (int) $val);
    }

    public function determineFineStage(Booking $booking): string
    {
        $hasCollectionAssignment = $booking->deliveryAssignments()
            ->where('assignment_type', 'customer_collection')
            ->exists();

        if ($hasCollectionAssignment || $booking->booking_status === Booking::STATUS_DELIVERY_MAN_ASSIGNED) {
            return CustomerCancellationRequest::STAGE_AFTER_COLLECTION;
        }

        if ($booking->assigned_store_id !== null || $booking->store_id !== null || $booking->booking_status === Booking::STATUS_STORE_ASSIGNED) {
            return CustomerCancellationRequest::STAGE_AFTER_STORE;
        }

        return CustomerCancellationRequest::STAGE_NONE;
    }

    public function previewFine(Booking $booking): array
    {
        $enabled = $this->isEnabled();
        $stage = $this->determineFineStage($booking);
        $configuredMinor = match ($stage) {
            CustomerCancellationRequest::STAGE_AFTER_COLLECTION => $this->getStage2FineMinor(),
            CustomerCancellationRequest::STAGE_AFTER_STORE => $this->getStage1FineMinor(),
            default => 0,
        };

        $applicableFineMinor = ($enabled && $configuredMinor !== null) ? $configuredMinor : 0;
        $walletReservedMinor = max(0, (int) ($booking->wallet_allocated_minor ?? 0));
        $fineRetainedMinor = min($applicableFineMinor, $walletReservedMinor);
        $walletReleaseMinor = max(0, $walletReservedMinor - $fineRetainedMinor);
        $unpaidFineMinor = max(0, $applicableFineMinor - $fineRetainedMinor);

        $stageLabel = match ($stage) {
            CustomerCancellationRequest::STAGE_AFTER_COLLECTION => 'After Collection Delivery Person Assigned',
            CustomerCancellationRequest::STAGE_AFTER_STORE => 'After Store Assigned',
            default => 'Before Store Assignment',
        };

        return [
            'fines_enabled' => $enabled,
            'fine_stage' => $stage,
            'fine_stage_label' => $stageLabel,
            'fine_configured_minor' => $configuredMinor,
            'applicable_fine_minor' => $applicableFineMinor,
            'wallet_reserved_minor' => $walletReservedMinor,
            'fine_retained_minor' => $fineRetainedMinor,
            'wallet_release_minor' => $walletReleaseMinor,
            'unpaid_fine_minor' => $unpaidFineMinor,
            'currency' => $booking->currency ?: currencyCode(),
        ];
    }

    /**
     * Atomically settle cancellation fine against booking-reserved wallet funds
     * and release any remaining reserved funds back to Available Balance.
     *
     * @return array{retained_minor: int, released_minor: int, unpaid_minor: int}
     */
    public function settleFineAndWallet(
        Booking $booking,
        int $fineMinor,
        string $reason,
        ?string $idempotencyKey = null
    ): array {
        $key = $idempotencyKey ?: "cancel_fine_settle:{$booking->id}:{$fineMinor}";

        return DB::transaction(function () use ($booking, $fineMinor, $reason, $key) {
            $reservedMinor = max(0, (int) ($booking->wallet_allocated_minor ?? 0));
            $retainedMinor = min(max(0, $fineMinor), $reservedMinor);
            $releasedMinor = max(0, $reservedMinor - $retainedMinor);
            $unpaidMinor = max(0, $fineMinor - $retainedMinor);

            if ($reservedMinor > 0 && $booking->user_id) {
                $existing = CustomerWalletTransaction::where('idempotency_key', $key . ':debit')->first();
                if (! $existing) {
                    $wallet = CustomerWallet::where('user_id', $booking->user_id)->lockForUpdate()->first();
                    if ($wallet) {
                        if ($retainedMinor > 0 && (int) $wallet->reserved_minor >= $retainedMinor) {
                            $wallet->reserved_minor -= $retainedMinor;
                            $wallet->total_minor = $wallet->available_minor + $wallet->reserved_minor;
                            $wallet->save();

                            CustomerWalletTransaction::create([
                                'wallet_id' => $wallet->id,
                                'user_id' => $booking->user_id,
                                'booking_id' => $booking->id,
                                'type' => CustomerWalletTransaction::TYPE_WALLET_DEBIT,
                                'direction' => CustomerWalletTransaction::DIRECTION_DEBIT,
                                'amount_minor' => $retainedMinor,
                                'currency' => $wallet->currency,
                                'balance_available_after_minor' => $wallet->available_minor,
                                'balance_reserved_after_minor' => $wallet->reserved_minor,
                                'balance_total_after_minor' => $wallet->total_minor,
                                'status' => CustomerWalletTransaction::STATUS_COMPLETED,
                                'idempotency_key' => $key . ':debit',
                                'notes' => "Cancellation fine retained ({$reason}) for booking {$booking->reference}",
                            ]);

                            \App\Models\BookingAuditLog::create([
                                'booking_id' => $booking->id,
                                'actor_type' => 'system',
                                'actor_name' => 'Financial Settlement',
                                'action' => 'cancellation_fine_income_recognized',
                                'summary' => "Admin cancellation fine income recognized: {$wallet->currency} " . number_format($retainedMinor / 100, 2) . " for {$booking->reference}.",
                            ]);
                        }

                        if ($releasedMinor > 0 && (int) $wallet->reserved_minor >= $releasedMinor) {
                            $wallet->reserved_minor -= $releasedMinor;
                            $wallet->available_minor += $releasedMinor;
                            $wallet->total_minor = $wallet->available_minor + $wallet->reserved_minor;
                            $wallet->save();

                            CustomerWalletTransaction::create([
                                'wallet_id' => $wallet->id,
                                'user_id' => $booking->user_id,
                                'booking_id' => $booking->id,
                                'type' => CustomerWalletTransaction::TYPE_RESERVATION_RELEASE,
                                'direction' => CustomerWalletTransaction::DIRECTION_RELEASE,
                                'amount_minor' => $releasedMinor,
                                'currency' => $wallet->currency,
                                'balance_available_after_minor' => $wallet->available_minor,
                                'balance_reserved_after_minor' => $wallet->reserved_minor,
                                'balance_total_after_minor' => $wallet->total_minor,
                                'status' => CustomerWalletTransaction::STATUS_COMPLETED,
                                'idempotency_key' => $key . ':release',
                                'notes' => "Remaining deposit released after cancellation fine for booking {$booking->reference}",
                            ]);
                        }
                    }
                }

                $booking->forceFill([
                    'wallet_allocated_minor' => 0,
                    'initial_payment_status' => $releasedMinor > 0 ? 'partially_refunded' : 'fine_retained',
                ])->save();
            }

            return [
                'retained_minor' => $retainedMinor,
                'released_minor' => $releasedMinor,
                'unpaid_minor' => $unpaidMinor,
            ];
        });
    }
}
