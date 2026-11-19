<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** A delivery charge that starts on `effective_from` (a shop calendar day). Old rows are kept, never overwritten by a later day. */
class DeliveryRate extends Model
{
    protected $fillable = ['delivery_zone_id', 'base_charge', 'extra_per_item', 'effective_from', 'created_by'];

    protected $casts = ['base_charge' => 'decimal:2', 'extra_per_item' => 'decimal:2', 'effective_from' => 'date:Y-m-d'];

    public function zone(): BelongsTo
    {
        return $this->belongsTo(DeliveryZone::class, 'delivery_zone_id');
    }
}
