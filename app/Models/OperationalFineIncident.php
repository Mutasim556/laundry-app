<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Modules\Admin\Models\Admin;
use Modules\Admin\Models\DeliveryPerson;

class OperationalFineIncident extends Model
{
    public const JOB_COLLECTION = 'collection';
    public const JOB_FINAL_DELIVERY = 'final_delivery';

    public const FINE_DP_COLLECTION = 'dp_collection_failure';
    public const FINE_DP_FINAL_DELIVERY = 'dp_final_delivery_failure';
    public const FINE_CUST_MISSED_COLLECTION = 'customer_missed_collection';
    public const FINE_CUST_MISSED_FINAL_DELIVERY = 'customer_missed_final_delivery';

    public const PARTY_DELIVERY_PERSON = 'delivery_person';
    public const PARTY_CUSTOMER = 'customer';

    public const STATUS_REPORTED = 'reported';
    public const STATUS_UNDER_REVIEW = 'under_review';
    public const STATUS_APPROVED = 'approved';
    public const STATUS_REJECTED = 'rejected';
    public const STATUS_APPLIED = 'applied';
    public const STATUS_REVERSED = 'reversed';

    protected $fillable = [
        'incident_reference',
        'booking_id',
        'assignment_id',
        'delivery_person_id',
        'user_id',
        'job_type',
        'fine_type',
        'responsible_party',
        'status',
        'configured_fine_minor',
        'assessed_minor',
        'collected_minor',
        'outstanding_minor',
        'currency',
        'arrived_at',
        'contact_attempts_count',
        'waited_minutes',
        'reason',
        'evidence',
        'admin_notes',
        'reported_by_id',
        'reported_by_type',
        'reviewed_by_admin_id',
        'reviewed_at',
        'settled_at',
        'idempotency_key',
    ];

    protected function casts(): array
    {
        return [
            'configured_fine_minor' => 'integer',
            'assessed_minor' => 'integer',
            'collected_minor' => 'integer',
            'outstanding_minor' => 'integer',
            'contact_attempts_count' => 'integer',
            'waited_minutes' => 'integer',
            'evidence' => 'array',
            'arrived_at' => 'datetime',
            'reviewed_at' => 'datetime',
            'settled_at' => 'datetime',
        ];
    }

    public function booking(): BelongsTo
    {
        return $this->belongsTo(Booking::class);
    }

    public function deliveryPerson(): BelongsTo
    {
        return $this->belongsTo(DeliveryPerson::class, 'delivery_person_id');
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
