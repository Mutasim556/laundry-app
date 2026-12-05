<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class DiscountTarget extends Model
{
    public const TARGET_SERVICE = 'service';
    public const TARGET_CATEGORY = 'category';
    public const TARGET_ITEM = 'item';

    public const MODE_SINGLE = 'single';
    public const MODE_MULTIPLE = 'multiple';
    public const MODE_ALL = 'all';

    protected $fillable = [
        'discount_id',
        'target_type',
        'selection_mode',
        'target_id',
    ];

    protected function casts(): array
    {
        return [
            'discount_id' => 'integer',
            'target_id' => 'integer',
        ];
    }

    public function discount(): BelongsTo
    {
        return $this->belongsTo(Discount::class);
    }
}
