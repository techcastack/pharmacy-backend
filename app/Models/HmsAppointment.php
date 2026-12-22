<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasOne;

class HmsAppointment extends Model
{
    use HasFactory;

    protected $fillable = [
        'business_id',
        'patient_id',
        'doctor_id',
        'department_id',
        'appointment_date',
        'token_no',
        'visit_type',
        'consultation_fee',
        'payment_status',
        'status',
        'chief_complaint',
        'vitals',
        'notes',
        'cancel_reason',
    ];

    protected $casts = [
        'appointment_date' => 'date:Y-m-d',
        'token_no' => 'integer',
        'consultation_fee' => 'float',
        'vitals' => 'json',
    ];

    protected static function boot()
    {
        parent::boot();

        static::creating(function ($model) {
            if (empty($model->token_no)) {
                $maxToken = static::where('business_id', $model->business_id)
                    ->where('doctor_id', $model->doctor_id)
                    ->whereDate('appointment_date', $model->appointment_date)
                    ->max('token_no');
                $model->token_no = ((int) $maxToken) + 1;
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

    public function department(): BelongsTo
    {
        return $this->belongsTo(HmsDepartment::class, 'department_id');
    }

    public function prescription(): HasOne
    {
        return $this->hasOne(HmsPrescription::class, 'appointment_id')->latestOfMany();
    }
}
