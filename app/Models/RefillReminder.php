<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

class RefillReminder extends Model
{
    use HasFactory;

    protected $fillable = [
        'business_id',
        'party_id',
        'customer_name',
        'phone',
        'medicine_summary',
        'refill_interval_days',
        'next_refill_date',
        'last_reminded_at',
        'status',
        'notes',
    ];

    protected $casts = [
        'refill_interval_days' => 'integer',
        'next_refill_date' => 'date:Y-m-d',
        'last_reminded_at' => 'datetime',
    ];
}
