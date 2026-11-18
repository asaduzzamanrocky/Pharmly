<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/** One line of a customer's credit account: charge (sold on account), payment (money received) or credit (goods returned). */
class CustomerDue extends Model
{
    public const CHARGE = 'charge';

    public const PAYMENT = 'payment';

    public const CREDIT = 'credit';

    protected $guarded = [];

    protected $casts = ['amount' => 'decimal:2'];

    public function customer()
    {
        return $this->belongsTo(Customer::class);
    }

    public function sale()
    {
        return $this->belongsTo(Sale::class);
    }

    public function user()
    {
        return $this->belongsTo(User::class);
    }
}
