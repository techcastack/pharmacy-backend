<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class HmsPrescription extends Model
{
    use HasFactory;

    protected $fillable = [
        'business_id',
        'appointment_id',
        'patient_id',
        'doctor_id',
        'rx_no',
        'diagnosis',
        'advice',
        'follow_up_date',
        'dispensed_sale_id',
        'status',
    ];

    protected $casts = [
        'follow_up_date' => 'date:Y-m-d',
    ];

    protected static function boot()
    {
        parent::boot();

        static::creating(function ($model) {
            if (empty($model->rx_no)) {
                $nextNum = (static::where('business_id', $model->business_id)->max('id') ?? 0) + 1;
                $rxNo = 'RX-' . str_pad((string) $nextNum, 5, '0', STR_PAD_LEFT);
                while (static::where('business_id', $model->business_id)->where('rx_no', $rxNo)->exists()) {
                    $nextNum++;
                    $rxNo = 'RX-' . str_pad((string) $nextNum, 5, '0', STR_PAD_LEFT);
                }
                $model->rx_no = $rxNo;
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

    public function appointment(): BelongsTo
    {
        return $this->belongsTo(HmsAppointment::class, 'appointment_id');
    }

    public function items(): HasMany
    {
        return $this->hasMany(HmsPrescriptionItem::class, 'prescription_id');
    }

    public function dispensedSale(): BelongsTo
    {
        return $this->belongsTo(Sale::class, 'dispensed_sale_id');
    }
}
