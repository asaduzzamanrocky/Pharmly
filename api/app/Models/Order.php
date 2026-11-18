<?php

namespace App\Models;

use App\Models\Concerns\BelongsToBranch;
use Illuminate\Database\Eloquent\Model;

/** An online store order. Statuses: pending, on_hold, confirmed, packed, shipped, delivered, cancelled. */
class Order extends Model
{
    use BelongsToBranch;

    public const PENDING = 'pending';

    public const ON_HOLD = 'on_hold';

    public const CONFIRMED = 'confirmed';

    public const PACKED = 'packed';

    public const SHIPPED = 'shipped';

    public const DELIVERED = 'delivered';

    public const CANCELLED = 'cancelled';

    protected $guarded = [];

    protected $casts = [
        'requires_prescription' => 'boolean',
        'subtotal' => 'decimal:2',
        'tax_total' => 'decimal:2',
        'delivery_fee' => 'decimal:2',
        'total' => 'decimal:2',
        'confirmed_at' => 'datetime',
        'packed_at' => 'datetime',
        'shipped_at' => 'datetime',
        'delivered_at' => 'datetime',
        'cancelled_at' => 'datetime',
    ];

    /** The online account that placed the order (what the admin shows as the customer). */
    public function customer()
    {
        return $this->belongsTo(StoreAccount::class, 'store_account_id');
    }

    /** The shop customer record, set only when the account's phone was verified and matched one. */
    public function shopCustomer()
    {
        return $this->belongsTo(Customer::class, 'customer_id');
    }

    public function items()
    {
        return $this->hasMany(OrderItem::class);
    }

    public function delivery()
    {
        return $this->hasOne(Delivery::class);
    }

    public function refund()
    {
        return $this->hasOne(OrderRefund::class);
    }

    public function prescriptions()
    {
        return $this->hasMany(Prescription::class);
    }

    public function confirmedBy()
    {
        return $this->belongsTo(User::class, 'confirmed_by');
    }

    /** Stock is taken from batches at confirmation and given back if the order is cancelled afterwards. */
    public function holdsStock(): bool
    {
        return in_array($this->status, [self::CONFIRMED, self::PACKED, self::SHIPPED], true);
    }
}
