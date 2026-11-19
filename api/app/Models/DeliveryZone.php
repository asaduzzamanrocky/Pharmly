<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;

class DeliveryZone extends Model
{
    public const INSIDE = 'inside';

    public const OUTSIDE = 'outside';

    protected $fillable = ['name', 'kind', 'is_serviceable', 'delivery_partner_id', 'cod_allowed', 'free_delivery_threshold', 'estimated_time', 'is_active'];

    protected $casts = ['is_serviceable' => 'boolean', 'cod_allowed' => 'boolean', 'is_active' => 'boolean', 'free_delivery_threshold' => 'decimal:2'];

    public function partner(): BelongsTo
    {
        return $this->belongsTo(DeliveryPartner::class, 'delivery_partner_id');
    }

    public function locations(): BelongsToMany
    {
        return $this->belongsToMany(Location::class, 'delivery_zone_locations');
    }

    public function rates(): HasMany
    {
        return $this->hasMany(DeliveryRate::class)->orderByDesc('effective_from');
    }
}
