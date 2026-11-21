<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class StorefrontSection extends Model
{
    protected $guarded = [];

    protected $casts = ['settings' => 'array', 'enabled' => 'boolean'];
}
