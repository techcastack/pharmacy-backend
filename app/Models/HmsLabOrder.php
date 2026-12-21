<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class HmsLabOrder extends Model
{
    use HasFactory;

    protected $fillable = [
        'business_id',
        'order_no',
        'patient_id',
        'doctor_id',
        'admission_id',
        'test_id',
        'price',
        'result_value',
        'result_notes',
        'is_abnormal',
        'status',
        'ordered_at',
        'completed_at',
    ];

    protected $casts = [
        'price' => 'float',
        'is_abnormal' => 'boolean',
        'ordered_at' => 'datetime',
        'completed_at' => 'datetime',
    ];

    protected static function boot()
    {
        parent::boot();

        static::creating(function ($model) {
            if (empty($model->order_no)) {
                $nextNum = (static::where('business_id', $model->business_id)->max('id') ?? 0) + 1;
                $no = 'LAB-' . str_pad((string) $nextNum, 5, '0', STR_PAD_LEFT);
                while (static::where('business_id', $model->business_id)->where('order_no', $no)->exists()) {
                    $nextNum++;
                    $no = 'LAB-' . str_pad((string) $nextNum, 5, '0', STR_PAD_LEFT);
                }
                $model->order_no = $no;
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

    public function admission(): BelongsTo
    {
        return $this->belongsTo(HmsIpdAdmission::class, 'admission_id');
    }

    public function test(): BelongsTo
    {
        return $this->belongsTo(HmsLabTest::class, 'test_id');
    }
}
