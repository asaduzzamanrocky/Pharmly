<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class SaleReturnItem extends Model
{
    protected $fillable = ['sale_return_id', 'sale_item_id', 'medicine_id', 'batch_id', 'base_qty', 'refund_amount'];

    protected $casts = ['base_qty' => 'integer', 'refund_amount' => 'decimal:2'];

    public function saleItem()
    {
        return $this->belongsTo(SaleItem::class);
    }

    public function medicine()
    {
        return $this->belongsTo(Medicine::class);
    }

    public function batch()
    {
        return $this->belongsTo(Batch::class)->withoutGlobalScopes();
    }
}
