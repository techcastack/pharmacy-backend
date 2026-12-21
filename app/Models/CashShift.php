<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class CashShift extends Model
{
    use HasFactory;

    protected $fillable = [
        'business_id',
        'user_id',
        'opened_at',
        'closed_at',
        'opening_cash',
        'cash_sales',
        'upi_sales',
        'card_sales',
        'other_sales',
        'cash_returns',
        'expected_cash',
        'counted_cash',
        'variance',
        'status',
        'notes',
    ];

    protected $casts = [
        'opened_at' => 'datetime',
        'closed_at' => 'datetime',
        'opening_cash' => 'float',
        'cash_sales' => 'float',
        'upi_sales' => 'float',
        'card_sales' => 'float',
        'other_sales' => 'float',
        'cash_returns' => 'float',
        'expected_cash' => 'float',
        'counted_cash' => 'float',
        'variance' => 'float',
    ];

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }
}
