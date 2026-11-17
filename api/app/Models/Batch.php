<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;

class Batch extends Model
{
    protected $fillable = [
        'medicine_id',
        'batch_no',
        'mfg_date',
        'expiry_date',
        'purchase_price',
        'qty_received',
        'qty_available',
    ];

    protected $casts = [
        'mfg_date' => 'date:Y-m-d',
        'expiry_date' => 'date:Y-m-d',
        'purchase_price' => 'decimal:2',
        'qty_received' => 'integer',
        'qty_available' => 'integer',
    ];

    public function medicine()
    {
        return $this->belongsTo(Medicine::class);
    }

    /**
     * Batches that may be sold: stock left and not expired.
     * expiry_date is the last day the batch is valid.
     */
    public function scopeSellable(Builder $query): Builder
    {
        return $query->where('qty_available', '>', 0)
            ->whereDate('expiry_date', '>=', now()->toDateString());
    }

    /** First-expiry-first-out order. */
    public function scopeFefo(Builder $query): Builder
    {
        return $query->orderBy('expiry_date')->orderBy('id');
    }
}
