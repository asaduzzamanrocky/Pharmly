<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/** A prescription uploaded with an online order. The file lives on the private disk, never in public storage. */
class Prescription extends Model
{
    protected $guarded = [];

    protected $hidden = ['image_path'];

    protected $casts = ['issued_date' => 'date', 'verified_at' => 'datetime', 'agent_reading' => 'array'];

    public function order()
    {
        return $this->belongsTo(Order::class);
    }

    /** The online account that uploaded it. */
    public function customer()
    {
        return $this->belongsTo(StoreAccount::class, 'store_account_id');
    }

    public function verifier()
    {
        return $this->belongsTo(User::class, 'verified_by');
    }
}
