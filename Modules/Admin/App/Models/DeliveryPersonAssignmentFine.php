<?php

namespace Modules\Admin\Models;

use App\Models\Booking;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class DeliveryPersonAssignmentFine extends Model
{
    protected $table = 'delivery_person_assignment_fines';

    public const STATUS_APPLIED = 'applied';
    public const STATUS_REVERSED = 'reversed';

    protected $fillable = [
        'fine_reference',
        'booking_id',
        'booking_reference',
        'outgoing_delivery_person_id',
        'incoming_delivery_person_id',
        'original_assignment_id',
        'new_assignment_id',
        'assignment_type',
        'fine_amount_minor',
        'currency',
        'fine_reason',
        'balance_before_minor',
        'balance_after_minor',
        'ledger_entry_id',
        'admin_id',
        'idempotency_key',
        'status',
        'reversal_ledger_entry_id',
        'reversed_by_admin_id',
        'reversed_at',
        'reversal_reason',
    ];

    protected $casts = [
        'fine_amount_minor' => 'integer',
        'balance_before_minor' => 'integer',
        'balance_after_minor' => 'integer',
        'reversed_at' => 'datetime',
    ];

    public function booking(): BelongsTo
    {
        return $this->belongsTo(Booking::class);
    }

    public function outgoingDeliveryPerson(): BelongsTo
    {
        return $this->belongsTo(DeliveryPerson::class, 'outgoing_delivery_person_id')->withTrashed();
    }

    public function incomingDeliveryPerson(): BelongsTo
    {
        return $this->belongsTo(DeliveryPerson::class, 'incoming_delivery_person_id')->withTrashed();
    }

    public function originalAssignment(): BelongsTo
    {
        return $this->belongsTo(DeliveryAssignment::class, 'original_assignment_id');
    }

    public function ledgerEntry(): BelongsTo
    {
        return $this->belongsTo(DeliveryPersonLedgerEntry::class, 'ledger_entry_id');
    }

    public function reversalLedgerEntry(): BelongsTo
    {
        return $this->belongsTo(DeliveryPersonLedgerEntry::class, 'reversal_ledger_entry_id');
    }

    public function admin(): BelongsTo
    {
        return $this->belongsTo(Admin::class, 'admin_id');
    }

    public function reversedByAdmin(): BelongsTo
    {
        return $this->belongsTo(Admin::class, 'reversed_by_admin_id');
    }
}
