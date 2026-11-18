<?php

namespace App\Models;

use Illuminate\Foundation\Auth\User as Authenticatable;
use Laravel\Sanctum\HasApiTokens;

/**
 * An online store login (guard "customer"). It starts unverified and separate from the shop's
 * `customers` records: only after the phone number is verified with a one-time code is it linked
 * (`customer_id`) to the shop customer who has the same number. It never has staff roles.
 */
class StoreAccount extends Authenticatable
{
    use HasApiTokens;

    protected $guarded = [];

    protected $hidden = ['password'];

    protected $casts = ['password' => 'hashed', 'phone_verified_at' => 'datetime'];

    public function isVerified(): bool
    {
        return $this->phone_verified_at !== null;
    }

    /** The shop customer this login is linked to (only after phone verification). */
    public function shopCustomer()
    {
        return $this->belongsTo(Customer::class, 'customer_id');
    }

    public function addresses()
    {
        return $this->hasMany(CustomerAddress::class);
    }

    public function orders()
    {
        return $this->hasMany(Order::class);
    }

    /** Mark the phone as proven and link the shop customer that has the same number, if there is one. */
    public function markVerified(): void
    {
        $this->forceFill([
            'phone_verified_at' => $this->phone_verified_at ?? now(),
            'customer_id' => Customer::where('phone', $this->phone)->value('id'),
        ])->save();
    }
}
