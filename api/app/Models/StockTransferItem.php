<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class StockTransferItem extends Model
{
    protected $guarded = [];

    public function transfer()
    {
        return $this->belongsTo(StockTransfer::class, 'stock_transfer_id');
    }

    public function batch()
    {
        return $this->belongsTo(Batch::class)->withoutGlobalScopes();
    }

    public function destinationBatch()
    {
        return $this->belongsTo(Batch::class, 'destination_batch_id')->withoutGlobalScopes();
    }

    public function medicine()
    {
        return $this->belongsTo(Medicine::class);
    }
}
