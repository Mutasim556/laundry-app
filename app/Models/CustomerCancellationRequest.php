<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Modules\Admin\Models\Admin;

class CustomerCancellationRequest extends Model
{
    public const TYPE_DIRECT = 'direct_cancellation';
    public const TYPE_ADMIN_REVIEW = 'admin_review_request';

    public const STATUS_PENDING_REVIEW = 'pending_review';
    public const STATUS_APPROVED = 'approved';
    public const STATUS_REJECTED = 'rejected';
    public const STATUS_COMPLETED = 'completed';

    public const STAGE_NONE = 'none';
    public const STAGE_AFTER_STORE = 'after_store_assigned';
    public const STAGE_AFTER_COLLECTION = 'after_collection_assigned';

    protected $fillable = [
        'booking_id',
        'user_id',
        'request_type',
        'status',
        'fine_stage',
        'fine_configured_minor',
        'fine_applied_minor',
        'wallet_released_minor',
        'refund_amount_minor',
        'unpaid_fine_minor',
        'currency',
        'reason',
        'description',
        'booking_status_at_request',
        'financial_snapshot',
        'idempotency_key',
        'reviewed_by_admin_id',
        'reviewed_at',
        'admin_notes',
        'settled_at',
    ];

    protected function casts(): array
    {
        return [
            'fine_configured_minor' => 'integer',
            'fine_applied_minor' => 'integer',
            'wallet_released_minor' => 'integer',
            'refund_amount_minor' => 'integer',
            'unpaid_fine_minor' => 'integer',
            'financial_snapshot' => 'array',
            'reviewed_at' => 'datetime',
            'settled_at' => 'datetime',
        ];
    }

    public function booking(): BelongsTo
    {
        return $this->belongsTo(Booking::class);
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function reviewedByAdmin(): BelongsTo
    {
        return $this->belongsTo(Admin::class, 'reviewed_by_admin_id');
    }
}
