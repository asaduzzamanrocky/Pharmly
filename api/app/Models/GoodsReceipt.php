<?php

namespace App\Models;

use App\Models\Concerns\BelongsToBranch;
use Illuminate\Database\Eloquent\Model;

/** A delivery from a supplier. Creates batches and `purchase` stock movements, and adds to what is owed to the supplier. */
class GoodsReceipt extends Model
{
    use BelongsToBranch;

    protected $guarded = [];

    protected $casts = ['received_date' => 'date', 'total' => 'decimal:2'];

    public function supplier()
    {
        return $this->belongsTo(Supplier::class);
    }

    public function purchaseOrder()
    {
        return $this->belongsTo(PurchaseOrder::class);
    }

    public function items()
    {
        return $this->hasMany(GoodsReceiptItem::class);
    }

    public function creator()
    {
        return $this->belongsTo(User::class, 'created_by');
    }
}
