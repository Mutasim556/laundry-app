<?php

namespace App\Services;

use App\Models\Booking;
use App\Models\CustomerWallet;
use App\Models\CustomerWalletTransaction;
use Illuminate\Support\Facades\DB;
use InvalidArgumentException;
use Modules\Admin\Models\Setting;

class CustomerWalletService
{
    public const SETTING_ENABLED = 'initial_payment_enabled';
    public const SETTING_AMOUNT_MINOR = 'initial_payment_amount_minor';
    public const SETTING_UPDATED_BY = 'initial_payment_updated_by';
    public const SETTING_UPDATED_AT = 'initial_payment_updated_at';

    public function isInitialPaymentEnabled(): bool
    {
        return (string) Setting::get(self::SETTING_ENABLED, '0') === '1';
    }

    public function getConfiguredInitialPaymentMinor(): int
    {
        return max(0, (int) Setting::get(self::SETTING_AMOUNT_MINOR, 0));
    }

    public function calculateRequiredInitialPaymentMinor(int $finalPayableMinor): int
    {
        if (! $this->isInitialPaymentEnabled() || $finalPayableMinor <= 0) {
            return 0;
        }

        $configured = $this->getConfiguredInitialPaymentMinor();
        if ($configured <= 0) {
            return 0;
        }

        return min($configured, $finalPayableMinor);
    }

    /**
     * Calculate full checkout breakdown including Available Wallet reuse.
     *
     * @return array{
     *   required_minor: int,
     *   available_minor: int,
     *   wallet_used_minor: int,
     *   additional_payment_minor: int,
     *   remaining_available_minor: int,
     *   remaining_booking_payable_minor: int
     * }
     */
    public function calculateCheckoutBreakdown(int $finalPayableMinor, ?int $userId): array
    {
        $requiredMinor = $this->calculateRequiredInitialPaymentMinor($finalPayableMinor);
        $availableMinor = 0;

        if ($userId && $requiredMinor > 0) {
            $wallet = $this->getOrCreateWallet($userId);
            $availableMinor = max(0, (int) $wallet->available_minor);
        } elseif ($userId) {
            $wallet = CustomerWallet::where('user_id', $userId)->first();
            $availableMinor = $wallet ? max(0, (int) $wallet->available_minor) : 0;
        }

        $walletUsedMinor = min($availableMinor, $requiredMinor);
        $additionalPaymentMinor = max(0, $requiredMinor - $walletUsedMinor);
        $remainingAvailableMinor = max(0, $availableMinor - $walletUsedMinor);
        $remainingBookingPayableMinor = max(0, $finalPayableMinor - $requiredMinor);

        return [
            'required_minor' => $requiredMinor,
            'available_minor' => $availableMinor,
            'wallet_used_minor' => $walletUsedMinor,
            'additional_payment_minor' => $additionalPaymentMinor,
            'remaining_available_minor' => $remainingAvailableMinor,
            'remaining_booking_payable_minor' => $remainingBookingPayableMinor,
        ];
    }

    /**
     * Atomically reserve required initial payment directly from Available Balance (no online payment needed).
     */
    public function reserveFromAvailableForBooking(
        int $userId,
        Booking $booking,
        int $amountMinor,
        ?string $idempotencyKey = null
    ): CustomerWalletTransaction {
        if ($amountMinor <= 0) {
            throw new InvalidArgumentException('Reservation amount must be positive.');
        }

        $key = $idempotencyKey ?: "wallet_reserve:{$booking->id}:{$amountMinor}";

        return DB::transaction(function () use ($userId, $booking, $amountMinor, $key) {
            $existing = CustomerWalletTransaction::where('idempotency_key', $key)->first();
            if ($existing) {
                return $existing;
            }

            $wallet = CustomerWallet::where('user_id', $userId)->lockForUpdate()->first();
            if (! $wallet) {
                $wallet = $this->getOrCreateWallet($userId, $booking->currency ?: 'GBP');
                $wallet = CustomerWallet::where('id', $wallet->id)->lockForUpdate()->firstOrFail();
            }

            if ((int) $wallet->available_minor < $amountMinor) {
                throw new InvalidArgumentException('Insufficient available wallet balance.');
            }

            $wallet->available_minor -= $amountMinor;
            $wallet->reserved_minor += $amountMinor;
            $wallet->total_minor = $wallet->available_minor + $wallet->reserved_minor;
            $wallet->save();

            $reserveTx = CustomerWalletTransaction::create([
                'wallet_id' => $wallet->id,
                'user_id' => $userId,
                'booking_id' => $booking->id,
                'type' => CustomerWalletTransaction::TYPE_BOOKING_RESERVATION,
                'direction' => CustomerWalletTransaction::DIRECTION_RESERVE,
                'amount_minor' => $amountMinor,
                'currency' => $wallet->currency,
                'balance_available_after_minor' => $wallet->available_minor,
                'balance_reserved_after_minor' => $wallet->reserved_minor,
                'balance_total_after_minor' => $wallet->total_minor,
                'status' => CustomerWalletTransaction::STATUS_COMPLETED,
                'idempotency_key' => $key,
                'notes' => "Reserved from Available Balance for booking {$booking->reference}",
            ]);

            $booking->forceFill([
                'initial_payment_paid_minor' => $amountMinor,
                'wallet_allocated_minor' => $amountMinor,
                'initial_payment_status' => 'allocated',
                'initial_payment_gateway' => 'wallet',
                'initial_payment_paid_at' => $booking->initial_payment_paid_at ?? now(),
            ])->save();

            return $reserveTx;
        });
    }

    public function getOrCreateWallet(int $userId, string $currency = 'GBP'): CustomerWallet
    {
        return CustomerWallet::firstOrCreate(
            ['user_id' => $userId],
            [
                'currency' => strtoupper($currency),
                'available_minor' => 0,
                'reserved_minor' => 0,
                'total_minor' => 0,
            ]
        );
    }

    /**
     * Atomically credit verified online initial payment into the Customer Wallet
     * and immediately reserve/allocate it against the booking.
     */
    public function creditAndReserveForBooking(
        int $userId,
        Booking $booking,
        int $amountMinor,
        string $gateway,
        string $externalReference,
        ?int $paymentId = null,
        ?string $idempotencyKey = null
    ): CustomerWalletTransaction {
        if ($amountMinor <= 0) {
            throw new InvalidArgumentException('Initial payment amount must be positive.');
        }

        $key = $idempotencyKey ?: "init_pay:{$booking->id}:{$gateway}:{$externalReference}";

        return DB::transaction(function () use ($userId, $booking, $amountMinor, $gateway, $externalReference, $paymentId, $key) {
            $existing = CustomerWalletTransaction::where('idempotency_key', $key)->first();
            if ($existing) {
                return $existing;
            }

            $wallet = CustomerWallet::where('user_id', $userId)->lockForUpdate()->first();
            if (! $wallet) {
                $wallet = $this->getOrCreateWallet($userId, $booking->currency ?: 'GBP');
                $wallet = CustomerWallet::where('id', $wallet->id)->lockForUpdate()->firstOrFail();
            }

            // 1. Credit verified online payment to wallet
            $wallet->available_minor += $amountMinor;
            $wallet->total_minor = $wallet->available_minor + $wallet->reserved_minor;
            $wallet->save();

            CustomerWalletTransaction::create([
                'wallet_id' => $wallet->id,
                'user_id' => $userId,
                'booking_id' => $booking->id,
                'booking_customer_payment_id' => $paymentId,
                'type' => CustomerWalletTransaction::TYPE_INITIAL_PAYMENT_CREDIT,
                'direction' => CustomerWalletTransaction::DIRECTION_CREDIT,
                'amount_minor' => $amountMinor,
                'currency' => $wallet->currency,
                'balance_available_after_minor' => $wallet->available_minor,
                'balance_reserved_after_minor' => $wallet->reserved_minor,
                'balance_total_after_minor' => $wallet->total_minor,
                'status' => CustomerWalletTransaction::STATUS_COMPLETED,
                'payment_gateway' => $gateway,
                'external_reference' => $externalReference,
                'idempotency_key' => $key . ':credit',
                'notes' => "Verified {$gateway} initial payment for booking {$booking->reference}",
            ]);

            // 2. Immediately reserve & allocate full required amount (combines existing available + new online credit)
            $totalReserveMinor = max($amountMinor, (int) ($booking->initial_payment_required_minor ?: $amountMinor));
            if ((int) $wallet->available_minor < $totalReserveMinor) {
                $totalReserveMinor = (int) $wallet->available_minor;
            }

            $wallet->available_minor -= $totalReserveMinor;
            $wallet->reserved_minor += $totalReserveMinor;
            $wallet->total_minor = $wallet->available_minor + $wallet->reserved_minor;
            $wallet->save();

            $reserveTx = CustomerWalletTransaction::create([
                'wallet_id' => $wallet->id,
                'user_id' => $userId,
                'booking_id' => $booking->id,
                'booking_customer_payment_id' => $paymentId,
                'type' => CustomerWalletTransaction::TYPE_BOOKING_RESERVATION,
                'direction' => CustomerWalletTransaction::DIRECTION_RESERVE,
                'amount_minor' => $totalReserveMinor,
                'currency' => $wallet->currency,
                'balance_available_after_minor' => $wallet->available_minor,
                'balance_reserved_after_minor' => $wallet->reserved_minor,
                'balance_total_after_minor' => $wallet->total_minor,
                'status' => CustomerWalletTransaction::STATUS_COMPLETED,
                'payment_gateway' => $gateway,
                'external_reference' => $externalReference,
                'idempotency_key' => $key,
                'notes' => "Reserved & allocated to booking {$booking->reference}",
            ]);

            $booking->forceFill([
                'initial_payment_paid_minor' => $totalReserveMinor,
                'wallet_allocated_minor' => $totalReserveMinor,
                'initial_payment_status' => 'allocated',
                'initial_payment_gateway' => $gateway,
                'initial_payment_paid_at' => $booking->initial_payment_paid_at ?? now(),
            ])->save();

            return $reserveTx;
        });
    }

    /**
     * Release reserved funds back to available balance on cancellation/refund.
     */
    public function releaseBookingReservation(
        Booking $booking,
        string $reason = 'Booking cancelled',
        ?string $idempotencyKey = null
    ): ?CustomerWalletTransaction {
        $allocated = (int) ($booking->wallet_allocated_minor ?? 0);
        if ($allocated <= 0 || ! $booking->user_id) {
            return null;
        }

        $key = $idempotencyKey ?: "release:{$booking->id}:{$allocated}";

        return DB::transaction(function () use ($booking, $allocated, $reason, $key) {
            $existing = CustomerWalletTransaction::where('idempotency_key', $key)->first();
            if ($existing) {
                return $existing;
            }

            $wallet = CustomerWallet::where('user_id', $booking->user_id)->lockForUpdate()->first();
            if (! $wallet) {
                return null;
            }

            $releaseAmount = min($allocated, (int) $wallet->reserved_minor);
            if ($releaseAmount <= 0) {
                return null;
            }

            $wallet->reserved_minor -= $releaseAmount;
            $wallet->available_minor += $releaseAmount;
            $wallet->total_minor = $wallet->available_minor + $wallet->reserved_minor;
            $wallet->save();

            $tx = CustomerWalletTransaction::create([
                'wallet_id' => $wallet->id,
                'user_id' => $booking->user_id,
                'booking_id' => $booking->id,
                'type' => CustomerWalletTransaction::TYPE_RESERVATION_RELEASE,
                'direction' => CustomerWalletTransaction::DIRECTION_RELEASE,
                'amount_minor' => $releaseAmount,
                'currency' => $wallet->currency,
                'balance_available_after_minor' => $wallet->available_minor,
                'balance_reserved_after_minor' => $wallet->reserved_minor,
                'balance_total_after_minor' => $wallet->total_minor,
                'status' => CustomerWalletTransaction::STATUS_COMPLETED,
                'idempotency_key' => $key,
                'notes' => "{$reason} (Booking {$booking->reference})",
            ]);

            $booking->forceFill([
                'wallet_allocated_minor' => 0,
                'initial_payment_status' => 'refunded',
            ])->save();

            return $tx;
        });
    }

    /**
     * Auditable Admin wallet adjustment (credit or debit available balance).
     */
    public function adminAdjustWallet(
        int $userId,
        int $deltaMinor,
        int $adminId,
        string $notes,
        ?string $idempotencyKey = null
    ): CustomerWalletTransaction {
        if ($deltaMinor === 0) {
            throw new InvalidArgumentException('Adjustment amount cannot be zero.');
        }

        return DB::transaction(function () use ($userId, $deltaMinor, $adminId, $notes, $idempotencyKey) {
            if ($idempotencyKey) {
                $existing = CustomerWalletTransaction::where('idempotency_key', $idempotencyKey)->first();
                if ($existing) {
                    return $existing;
                }
            }

            $wallet = CustomerWallet::where('user_id', $userId)->lockForUpdate()->first();
            if (! $wallet) {
                $wallet = $this->getOrCreateWallet($userId);
                $wallet = CustomerWallet::where('id', $wallet->id)->lockForUpdate()->firstOrFail();
            }

            if ($deltaMinor < 0 && ($wallet->available_minor + $deltaMinor) < 0) {
                throw new InvalidArgumentException('Insufficient available wallet balance for debit adjustment.');
            }

            $wallet->available_minor += $deltaMinor;
            $wallet->total_minor = $wallet->available_minor + $wallet->reserved_minor;
            $wallet->save();

            return CustomerWalletTransaction::create([
                'wallet_id' => $wallet->id,
                'user_id' => $userId,
                'type' => CustomerWalletTransaction::TYPE_ADMIN_ADJUSTMENT,
                'direction' => $deltaMinor > 0
                    ? CustomerWalletTransaction::DIRECTION_CREDIT
                    : CustomerWalletTransaction::DIRECTION_DEBIT,
                'amount_minor' => abs($deltaMinor),
                'currency' => $wallet->currency,
                'balance_available_after_minor' => $wallet->available_minor,
                'balance_reserved_after_minor' => $wallet->reserved_minor,
                'balance_total_after_minor' => $wallet->total_minor,
                'status' => CustomerWalletTransaction::STATUS_COMPLETED,
                'idempotency_key' => $idempotencyKey,
                'notes' => $notes,
                'created_by_admin_id' => $adminId,
            ]);
        });
    }
}
