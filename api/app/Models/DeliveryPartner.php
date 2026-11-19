<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

/** Who delivers: the shop's own riders, or a courier company behind the CourierProvider interface. */
class DeliveryPartner extends Model
{
    public const OWN = 'own_riders';

    public const COURIER = 'courier';

    protected $fillable = ['name', 'type', 'courier_key', 'is_active', 'notes'];

    protected $casts = ['is_active' => 'boolean'];

    public function zones(): HasMany
    {
        return $this->hasMany(DeliveryZone::class);
    }

    /** The CourierProvider key used when an order of this partner is shipped (own riders = the manual driver). */
    public function courierKey(): string
    {
        return $this->type === self::OWN ? 'manual' : ($this->courier_key ?: 'manual');
    }
}
