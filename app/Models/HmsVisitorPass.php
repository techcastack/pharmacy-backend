<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class HmsVisitorPass extends Model
{
    use HasFactory;

    protected $fillable = [
        'business_id',
        'pass_no',
        'patient_id',
        'bed_id',
        'visitor_name',
        'phone',
        'relation',
        'purpose',
        'in_time',
        'out_time',
        'status',
        'notes',
        'issued_by',
    ];

    protected $casts = [
        'in_time' => 'datetime',
        'out_time' => 'datetime',
    ];

    protected static function boot()
    {
        parent::boot();

        static::creating(function ($model) {
            if (empty($model->pass_no)) {
                $last = static::where('business_id', $model->business_id)->max('id') ?? 0;
                $model->pass_no = 'VP-' . str_pad((string) ($last + 1), 5, '0', STR_PAD_LEFT);
            }
        });
    }

    public function patient(): BelongsTo
    {
        return $this->belongsTo(HmsPatient::class, 'patient_id');
    }

    public function bed(): BelongsTo
    {
        return $this->belongsTo(HmsBed::class, 'bed_id');
    }

    public function issuer(): BelongsTo
    {
        return $this->belongsTo(User::class, 'issued_by');
    }
}
