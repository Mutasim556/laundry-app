<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class BookingNotificationLog extends Model
{
    public const TYPE_STORE_FINALIZED = 'store_finalized';
    public const TYPE_PAYMENT_RECEIVED = 'payment_received';

    public const STATUS_PENDING = 'pending';
    public const STATUS_QUEUED = 'queued';
    public const STATUS_SENT = 'sent';
    public const STATUS_FAILED = 'failed';
    public const STATUS_NO_RECIPIENT = 'no_recipient';

    protected $fillable = [
        'booking_id',
        'notification_type',
        'recipient_email',
        'subject',
        'status',
        'attempts',
        'queued_at',
        'sent_at',
        'failed_at',
        'error_message',
        'triggered_by_type',
        'triggered_by_id',
        'idempotency_key',
        'metadata',
    ];

    protected $casts = [
        'attempts' => 'integer',
        'queued_at' => 'datetime',
        'sent_at' => 'datetime',
        'failed_at' => 'datetime',
        'metadata' => 'array',
    ];

    public function booking(): BelongsTo
    {
        return $this->belongsTo(Booking::class);
    }
}
