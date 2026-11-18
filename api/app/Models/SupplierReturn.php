<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

/** Stock sent back to a supplier from a batch (`supplier_return` stock movement). The credit lowers what is owed. */
class SupplierReturn extends Model
{
    protected $guarded = [];

    protected $casts = ['unit_cost' => 'decimal:4', 'credit_amount' => 'decimal:2', 'returned_at' => 'datetime'];

    public function supplier()
    {
        return $this->belongsTo(Supplier::class);
    }

    public function batch()
    {
        return $this->belongsTo(Batch::class);
    }

    public function medicine()
    {
        return $this->belongsTo(Medicine::class);
    }

    public function user()
    {
        return $this->belongsTo(User::class);
    }
}
