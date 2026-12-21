<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class HmsWardIndent extends Model
{
    use HasFactory;

    protected $fillable = [
        'business_id',
        'indent_no',
        'admission_id',
        'ward_id',
        'requested_by',
        'priority',
        'status',
        'issued_sale_id',
        'notes',
        'issued_at',
    ];

    protected $casts = [
        'issued_at' => 'datetime',
    ];

    protected static function boot()
    {
        parent::boot();

        static::creating(function ($model) {
            if (empty($model->indent_no)) {
                $nextNum = (static::where('business_id', $model->business_id)->max('id') ?? 0) + 1;
                $no = 'IND-' . str_pad((string) $nextNum, 5, '0', STR_PAD_LEFT);
                while (static::where('business_id', $model->business_id)->where('indent_no', $no)->exists()) {
                    $nextNum++;
                    $no = 'IND-' . str_pad((string) $nextNum, 5, '0', STR_PAD_LEFT);
                }
                $model->indent_no = $no;
            }
        });
    }

    public function admission(): BelongsTo
    {
        return $this->belongsTo(HmsIpdAdmission::class, 'admission_id');
    }

    public function ward(): BelongsTo
    {
        return $this->belongsTo(HmsWard::class, 'ward_id');
    }

    public function items(): HasMany
    {
        return $this->hasMany(HmsWardIndentItem::class, 'indent_id');
    }

    public function issuedSale(): BelongsTo
    {
        return $this->belongsTo(Sale::class, 'issued_sale_id');
    }
}
