<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class SaleItem extends Model
{
    protected $fillable = [
        'sale_id',
        'line_no',
        'medicine_id',
        'batch_id',
        'sale_unit',
        'unit_size',
        'base_qty',
        'unit_price',
        'tax_amount',
        'line_total',
        'tax_rate',
        'returned_qty',
    ];

    protected $casts = [
        'line_no' => 'integer',
        'unit_size' => 'integer',
        'base_qty' => 'integer',
        'unit_price' => 'decimal:2',
        'tax_amount' => 'decimal:2',
        'line_total' => 'decimal:2',
        'tax_rate' => 'decimal:2',
        'returned_qty' => 'integer',
    ];

    public function medicine()
    {
        return $this->belongsTo(Medicine::class);
    }

    public function batch()
    {
        return $this->belongsTo(Batch::class)->withoutGlobalScopes();
    }
}
