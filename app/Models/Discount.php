<?php

namespace App\Models;

use Carbon\Carbon;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\SoftDeletes;

class Discount extends Model
{
    use SoftDeletes;

    public const TYPE_PERCENTAGE = 'percentage';
    public const TYPE_FIXED = 'fixed';

    public const FIXED_SCOPE_PER_UNIT = 'per_unit';
    public const FIXED_SCOPE_PER_LINE = 'per_line';

    public const STATUS_ACTIVE = 'active';
    public const STATUS_SCHEDULED = 'scheduled';
    public const STATUS_EXPIRED = 'expired';
    public const STATUS_INACTIVE = 'inactive';

    protected $fillable = [
        'name',
        'description',
        'discount_type',
        'discount_value',
        'fixed_scope',
        'currency',
        'priority',
        'starts_at',
        'ends_at',
        'is_active',
        'funding_type',
        'notes',
        'created_by_admin_id',
        'updated_by_admin_id',
    ];

    protected function casts(): array
    {
        return [
            'discount_value' => 'decimal:2',
            'priority' => 'integer',
            'starts_at' => 'datetime',
            'ends_at' => 'datetime',
            'is_active' => 'boolean',
        ];
    }

    public function targets(): HasMany
    {
        return $this->hasMany(DiscountTarget::class);
    }

    public function auditLogs(): HasMany
    {
        return $this->hasMany(DiscountAuditLog::class)->orderByDesc('id');
    }

    public function effectiveStatus(?Carbon $now = null): string
    {
        $now = $now ?? now();

        if (! $this->is_active) {
            return self::STATUS_INACTIVE;
        }
        if ($this->ends_at && $now->gt($this->ends_at)) {
            return self::STATUS_EXPIRED;
        }
        if ($this->starts_at && $now->lt($this->starts_at)) {
            return self::STATUS_SCHEDULED;
        }

        return self::STATUS_ACTIVE;
    }

    public function isCurrentlyEligible(?Carbon $now = null): bool
    {
        return $this->effectiveStatus($now) === self::STATUS_ACTIVE;
    }
}
