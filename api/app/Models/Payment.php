<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class Payment extends Model
{
    protected $fillable = ['sale_id', 'method', 'amount', 'reference', 'reference_key'];

    protected $casts = ['amount' => 'decimal:2'];
}
