<?php

namespace App\Models;

use App\Models\Concerns\BelongsToBranch;
use Illuminate\Database\Eloquent\Model;

class Sale extends Model
{
    use BelongsToBranch;

    protected $fillable = [
        'invoice_no',
        'user_id',
        'customer_id',
        'cash_shift_id',
        'subtotal',
        'tax_total',
        'discount',
        'total',
        'amount_paid',
        'change_given',
        'status',
        'prices_include_vat',
        'discount_percent',
        'discount_override_by',
    ];

    protected $casts = [
        'subtotal' => 'decimal:2',
        'tax_total' => 'decimal:2',
        'discount' => 'decimal:2',
        'total' => 'decimal:2',
        'amount_paid' => 'decimal:2',
        'change_given' => 'decimal:2',
        'prices_include_vat' => 'boolean',
        'discount_percent' => 'decimal:2',
    ];

    public function items()
    {
        return $this->hasMany(SaleItem::class)->orderBy('line_no')->orderBy('id');
    }

    public function payments()
    {
        return $this->hasMany(Payment::class);
    }

    public function user()
    {
        return $this->belongsTo(User::class);
    }

    public function returns()
    {
        return $this->hasMany(SaleReturn::class);
    }

    public function customer()
    {
        return $this->belongsTo(Customer::class);
    }
}
