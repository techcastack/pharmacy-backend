<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class HmsBed extends Model
{
    use HasFactory;

    protected $fillable = [
        'business_id',
        'ward_id',
        'bed_no',
        'status',
        'current_admission_id',
    ];

    public function ward(): BelongsTo
    {
        return $this->belongsTo(HmsWard::class, 'ward_id');
    }

    public function currentAdmission(): BelongsTo
    {
        return $this->belongsTo(HmsIpdAdmission::class, 'current_admission_id');
    }
}
