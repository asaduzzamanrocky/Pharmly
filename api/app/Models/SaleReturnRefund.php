<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class SaleReturnRefund extends Model
{
    protected $fillable = ['sale_return_id', 'payment_id', 'method', 'amount'];

    protected $casts = ['amount' => 'decimal:2'];

    public function payment()
    {
        return $this->belongsTo(Payment::class);
    }
}
