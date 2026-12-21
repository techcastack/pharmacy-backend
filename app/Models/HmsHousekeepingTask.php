<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class HmsHousekeepingTask extends Model
{
    use HasFactory;

    protected $fillable = [
        'business_id',
        'ward_id',
        'bed_id',
        'area_name',
        'task_type',
        'priority',
        'assigned_to',
        'status',
        'notes',
        'completed_at',
    ];

    protected $casts = [
        'completed_at' => 'datetime',
    ];

    public function ward(): BelongsTo
    {
        return $this->belongsTo(HmsWard::class, 'ward_id');
    }

    public function bed(): BelongsTo
    {
        return $this->belongsTo(HmsBed::class, 'bed_id');
    }
}
