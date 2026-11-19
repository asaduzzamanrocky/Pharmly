<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class Branch extends Model
{
    protected $fillable = ['name', 'code', 'address', 'phone', 'is_active', 'district_id'];

    protected $casts = ['is_main' => 'boolean', 'is_active' => 'boolean'];
}
