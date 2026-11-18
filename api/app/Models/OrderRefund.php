<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/** Money paid back for a cancelled, already-paid online order (a payment reversal). */
class OrderRefund extends Model
{
    protected $guarded = [];

    protected $casts = ['amount' => 'decimal:2', 'refunded_at' => 'datetime'];

    public function order()
    {
        return $this->belongsTo(Order::class);
    }

    public function user()
    {
        return $this->belongsTo(User::class);
    }
}
