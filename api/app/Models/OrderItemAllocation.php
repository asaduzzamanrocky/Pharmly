<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class OrderItemAllocation extends Model
{
    protected $guarded = [];

    public function batch()
    {
        return $this->belongsTo(Batch::class)->withoutGlobalScopes();
    }
}
