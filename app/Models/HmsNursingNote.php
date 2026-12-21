<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class HmsNursingNote extends Model
{
    use HasFactory;

    protected $fillable = [
        'business_id',
        'admission_id',
        'note_type',
        'vitals',
        'note',
        'recorded_by',
        'recorded_at',
    ];

    protected $casts = [
        'vitals' => 'json',
        'recorded_at' => 'datetime',
    ];

    public function admission(): BelongsTo
    {
        return $this->belongsTo(HmsIpdAdmission::class, 'admission_id');
    }
}
