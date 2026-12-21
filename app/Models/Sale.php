<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Factories\HasFactory;

class Sale extends Model
{
    use HasFactory;

    /**
     * The attributes that are mass assignable.
     *
     * @var array
     */
    protected $fillable = [
        'business_id',
        'party_id',
        'patient_id',
        'doctor_id',
        'prescription_id',
        'ipd_admission_id',
        'user_id',
        'tax_id',
        'discountAmount',
        'dueAmount',
        'isPaid',
        "tax_amount",
        'paidAmount',
        'totalAmount',
        'lossProfit',
        'paymentType',
        'invoiceNumber',
        'saleDate',
        'sale_data',
        'meta',
        'payment_type_id',
        'change_amount',
        'discount_type',
        'discount_percent',
        'shipping_charge',
        'rounding_amount',
        'rounding_option',
        'type',
        'prescriber_name',
        'prescriber_reg_no',
        'rx_patient_name',
        'rx_patient_age_gender',
        'cash_shift_id',
        'actual_total_amount',
        'bill_date',
    ];

    public function details()
    {
        return $this->hasMany(SaleDetails::class);
    }

    public function tax() : BelongsTo
    {
        return $this->belongsTo(Tax::class);
    }

    public function party() : BelongsTo
    {
        return $this->belongsTo(Party::class);
    }

    public function user() : BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function business() : BelongsTo
    {
        return $this->belongsTo(Business::class);
    }

    public function saleReturns()
    {
        return $this->hasMany(SaleReturn::class, 'sale_id');
    }

    public function paymentTypes()
    {
        return $this->belongsToMany(PaymentType::class, 'payment_type_sale', 'sale_id', 'payment_type_id')
            ->withPivot('amount', 'ref_code')
            ->withTimestamps();
    }

    public function payment_type()
    {
        return $this->belongsTo(PaymentType::class, 'payment_type_id');
    }

    public static function boot()
    {
        parent::boot();

        static::creating(function ($model) {
            $id = Sale::where('business_id', auth()->user()->business_id)->count() + 1;
            $model->invoiceNumber = "S-" . str_pad($id, 5, '0', STR_PAD_LEFT);
        });
    }

    /**
     * The attributes that should be cast to native types.
     *
     * @var array
     */
    protected $casts = [
        'discountAmount' => 'double',
        'dueAmount' => 'double',
        'isPaid' => 'boolean',
        'vat_amount' => 'double',
        'vat_percent' => 'double',
        'paidAmount' => 'double',
        'totalAmount' => 'double',
        'meta' => 'json',
        'sale_data' => 'json',
    ];
}
