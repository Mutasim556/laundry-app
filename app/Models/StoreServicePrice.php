<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Modules\Admin\Models\Service;
use Modules\Admin\Models\Store;

class StoreServicePrice extends Model
{
    public const METHOD_COMMISSION = 'commission';
    public const METHOD_FIXED = 'fixed';

    protected $fillable = [
        'store_id',
        'service_id',
        'pricing_method',
        'fixed_payout_minor',
        'currency',
        'created_by_admin_id',
        'updated_by_admin_id',
    ];

    protected $casts = [
        'fixed_payout_minor' => 'integer',
    ];

    public function store(): BelongsTo
    {
        return $this->belongsTo(Store::class);
    }

    public function service(): BelongsTo
    {
        return $this->belongsTo(Service::class);
    }
}
