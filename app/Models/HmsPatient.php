<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

class HmsPatient extends Model
{
    use HasFactory;

    protected $fillable = [
        'business_id',
        'uhid',
        'name',
        'phone',
        'alt_phone',
        'gender',
        'dob',
        'age',
        'blood_group',
        'address',
        'emergency_contact',
        'allergies',
        'chronic_conditions',
        'insurance_provider',
        'insurance_policy_no',
        'notes',
    ];

    protected $casts = [
        'age' => 'integer',
        'dob' => 'date:Y-m-d',
    ];

    protected static function boot()
    {
        parent::boot();

        static::creating(function ($model) {
            if (empty($model->uhid)) {
                $nextNum = (static::where('business_id', $model->business_id)->max('id') ?? 0) + 1;
                $uhid = 'UHID-' . str_pad((string) $nextNum, 5, '0', STR_PAD_LEFT);
                while (static::where('business_id', $model->business_id)->where('uhid', $uhid)->exists()) {
                    $nextNum++;
                    $uhid = 'UHID-' . str_pad((string) $nextNum, 5, '0', STR_PAD_LEFT);
                }
                $model->uhid = $uhid;
            }
        });
    }
}
