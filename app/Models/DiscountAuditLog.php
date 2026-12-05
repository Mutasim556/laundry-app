<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class DiscountAuditLog extends Model
{
    public $timestamps = false;

    protected $fillable = [
        'discount_id',
        'admin_id',
        'action',
        'changes',
        'created_at',
    ];

    protected function casts(): array
    {
        return [
            'changes' => 'array',
            'created_at' => 'datetime',
        ];
    }
}
