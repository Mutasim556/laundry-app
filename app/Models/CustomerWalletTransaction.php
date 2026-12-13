<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class CustomerWalletTransaction extends Model
{
    public const TYPE_INITIAL_PAYMENT_CREDIT = 'initial_payment_credit';
    public const TYPE_BOOKING_RESERVATION = 'booking_reservation';
    public const TYPE_BOOKING_ALLOCATION = 'booking_allocation';
    public const TYPE_RESERVATION_RELEASE = 'reservation_release';
    public const TYPE_REFUND_CREDIT = 'refund_credit';
    public const TYPE_ADMIN_ADJUSTMENT = 'admin_adjustment';
    public const TYPE_WALLET_DEBIT = 'wallet_debit';

    public const DIRECTION_CREDIT = 'credit';
    public const DIRECTION_DEBIT = 'debit';
    public const DIRECTION_RESERVE = 'reserve';
    public const DIRECTION_RELEASE = 'release';

    public const STATUS_COMPLETED = 'completed';
    public const STATUS_PENDING = 'pending';
    public const STATUS_FAILED = 'failed';
    public const STATUS_REVERSED = 'reversed';

    protected $fillable = [
        'wallet_id',
        'user_id',
        'booking_id',
        'booking_customer_payment_id',
        'type',
        'direction',
        'amount_minor',
        'currency',
        'balance_available_after_minor',
        'balance_reserved_after_minor',
        'balance_total_after_minor',
        'status',
        'payment_gateway',
        'external_reference',
        'idempotency_key',
        'notes',
        'created_by_admin_id',
        'metadata',
    ];

    protected function casts(): array
    {
        return [
            'amount_minor' => 'integer',
            'balance_available_after_minor' => 'integer',
            'balance_reserved_after_minor' => 'integer',
            'balance_total_after_minor' => 'integer',
            'metadata' => 'array',
        ];
    }

    public function wallet(): BelongsTo
    {
        return $this->belongsTo(CustomerWallet::class, 'wallet_id');
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function booking(): BelongsTo
    {
        return $this->belongsTo(Booking::class);
    }

    public function payment(): BelongsTo
    {
        return $this->belongsTo(BookingCustomerPayment::class, 'booking_customer_payment_id');
    }
}
