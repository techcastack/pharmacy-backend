<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class HmsIpdAdmission extends Model
{
    use HasFactory;

    protected $fillable = [
        'business_id',
        'admission_no',
        'patient_id',
        'doctor_id',
        'ward_id',
        'bed_id',
        'admitted_at',
        'discharged_at',
        'admission_reason',
        'diagnosis',
        'advance_amount',
        'checklist_json',
        'insurance_status',
        'status',
        'discharge_summary',
    ];

    protected $casts = [
        'admitted_at' => 'datetime',
        'discharged_at' => 'datetime',
        'advance_amount' => 'float',
        'checklist_json' => 'array',
    ];

    protected static function boot()
    {
        parent::boot();

        static::creating(function ($model) {
            if (empty($model->admission_no)) {
                $nextNum = (static::where('business_id', $model->business_id)->max('id') ?? 0) + 1;
                $no = 'IPD-' . str_pad((string) $nextNum, 5, '0', STR_PAD_LEFT);
                while (static::where('business_id', $model->business_id)->where('admission_no', $no)->exists()) {
                    $nextNum++;
                    $no = 'IPD-' . str_pad((string) $nextNum, 5, '0', STR_PAD_LEFT);
                }
                $model->admission_no = $no;
            }
        });
    }

    public function patient(): BelongsTo
    {
        return $this->belongsTo(HmsPatient::class, 'patient_id');
    }

    public function doctor(): BelongsTo
    {
        return $this->belongsTo(HmsDoctor::class, 'doctor_id');
    }

    public function ward(): BelongsTo
    {
        return $this->belongsTo(HmsWard::class, 'ward_id');
    }

    public function bed(): BelongsTo
    {
        return $this->belongsTo(HmsBed::class, 'bed_id');
    }

    public function nursingNotes(): HasMany
    {
        return $this->hasMany(HmsNursingNote::class, 'admission_id')->latest('recorded_at');
    }
}
