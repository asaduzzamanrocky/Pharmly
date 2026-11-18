<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class RefillReminder extends Model
{
    protected $guarded = [];

    protected $casts = ['next_due_date' => 'date', 'last_sent_at' => 'datetime', 'active' => 'boolean'];

    public function account()
    {
        return $this->belongsTo(StoreAccount::class, 'store_account_id');
    }

    public function medicine()
    {
        return $this->belongsTo(Medicine::class);
    }
}
