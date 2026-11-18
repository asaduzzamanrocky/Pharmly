<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class PurchaseOrderItem extends Model
{
    protected $guarded = [];

    protected $casts = [
        'pack_cost' => 'decimal:2',
        'unit_cost' => 'decimal:4',
        'line_total' => 'decimal:2',
    ];

    public function order()
    {
        return $this->belongsTo(PurchaseOrder::class, 'purchase_order_id');
    }

    public function medicine()
    {
        return $this->belongsTo(Medicine::class);
    }

    public function getRemainingBaseQtyAttribute(): int
    {
        return max(0, $this->base_qty - $this->received_base_qty);
    }
}
