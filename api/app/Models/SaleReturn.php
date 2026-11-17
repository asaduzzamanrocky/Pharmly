<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class SaleReturn extends Model
{
    protected $fillable = ['sale_id', 'user_id', 'reason', 'refund_total', 'cash_shift_id'];

    protected $casts = ['refund_total' => 'decimal:2'];

    public function sale()
    {
        return $this->belongsTo(Sale::class);
    }

    public function user()
    {
        return $this->belongsTo(User::class);
    }

    public function items()
    {
        return $this->hasMany(SaleReturnItem::class);
    }

    public function refunds()
    {
        return $this->hasMany(SaleReturnRefund::class);
    }
}
