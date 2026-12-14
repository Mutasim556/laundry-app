<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class CustomerWallet extends Model
{
    protected $fillable = [
        'user_id',
        'currency',
        'available_minor',
        'reserved_minor',
        'total_minor',
    ];

    protected function casts(): array
    {
        return [
            'available_minor' => 'integer',
            'reserved_minor' => 'integer',
            'total_minor' => 'integer',
        ];
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function transactions(): HasMany
    {
        return $this->hasMany(CustomerWalletTransaction::class, 'wallet_id')->latest('id');
    }
}
