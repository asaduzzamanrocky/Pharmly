<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class CustomerAddress extends Model
{
    protected $fillable = ['store_account_id', 'label', 'recipient_name', 'recipient_phone', 'address_line', 'area', 'city', 'district_id', 'area_id', 'is_default'];

    protected $casts = ['is_default' => 'boolean'];
}
