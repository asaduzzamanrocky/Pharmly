<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class StorefrontImage extends Model
{
    protected $guarded = [];

    protected $casts = ['widths' => 'array'];
}
