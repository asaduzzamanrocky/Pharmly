<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class StockMovement extends Model
{
    public const PURCHASE = 'purchase';

    public const SALE = 'sale';

    public const RETURN = 'return';

    public const ADJUSTMENT = 'adjustment';

    public const TRANSFER = 'transfer';

    public const EXPIRY_WRITE_OFF = 'expiry_write_off';

    public const SUPPLIER_RETURN = 'supplier_return';

    protected $fillable = [
        'medicine_id',
        'batch_id',
        'type',
        'quantity',
        'user_id',
        'reason',
        'reference_type',
        'reference_id',
    ];

    protected $casts = ['quantity' => 'integer'];

    public function batch()
    {
        return $this->belongsTo(Batch::class);
    }

    public function reference()
    {
        return $this->morphTo();
    }
}
