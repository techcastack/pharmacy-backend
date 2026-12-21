<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class HmsDischargeBill extends Model
{
    use HasFactory;

    protected $fillable = [
        'business_id',
        'bill_no',
        'admission_id',
        'patient_id',
        'room_days',
        'room_charges',
        'pharmacy_charges',
        'lab_charges',
        'doctor_fees',
        'other_charges',
        'subtotal',
        'discount_amount',
        'tpa_provider',
        'tpa_claim_no',
        'tpa_approved_amount',
        'advance_paid',
        'net_payable',
        'paid_amount',
        'balance_due',
        'payment_status',
        'notes',
        'billed_at',
    ];

    protected $casts = [
        'room_days' => 'integer',
        'room_charges' => 'float',
        'pharmacy_charges' => 'float',
        'lab_charges' => 'float',
        'doctor_fees' => 'float',
        'other_charges' => 'float',
        'subtotal' => 'float',
        'discount_amount' => 'float',
        'tpa_approved_amount' => 'float',
        'advance_paid' => 'float',
        'net_payable' => 'float',
        'paid_amount' => 'float',
        'balance_due' => 'float',
        'billed_at' => 'datetime',
    ];

    protected static function boot()
    {
        parent::boot();

        static::creating(function ($model) {
            if (empty($model->bill_no)) {
                $nextNum = (static::where('business_id', $model->business_id)->max('id') ?? 0) + 1;
                $no = 'IPDB-' . str_pad((string) $nextNum, 5, '0', STR_PAD_LEFT);
                while (static::where('business_id', $model->business_id)->where('bill_no', $no)->exists()) {
                    $nextNum++;
                    $no = 'IPDB-' . str_pad((string) $nextNum, 5, '0', STR_PAD_LEFT);
                }
                $model->bill_no = $no;
            }
        });
    }

    public function admission(): BelongsTo
    {
        return $this->belongsTo(HmsIpdAdmission::class, 'admission_id');
    }

    public function patient(): BelongsTo
    {
        return $this->belongsTo(HmsPatient::class, 'patient_id');
    }
}
