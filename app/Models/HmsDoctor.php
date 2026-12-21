<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class HmsDoctor extends Model
{
    use HasFactory;

    protected $fillable = [
        'business_id',
        'department_id',
        'name',
        'qualification',
        'specialization',
        'reg_no',
        'phone',
        'email',
        'consultation_fee',
        'schedule_days',
        'schedule_time',
        'status',
    ];

    protected $casts = [
        'consultation_fee' => 'float',
        'status' => 'boolean',
    ];

    public function department(): BelongsTo
    {
        return $this->belongsTo(HmsDepartment::class, 'department_id');
    }
}
