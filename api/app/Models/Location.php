<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/** A division, district or area (upazila) where the shop may deliver. */
class Location extends Model
{
    public const DIVISION = 'division';

    public const DISTRICT = 'district';

    public const AREA = 'area';

    protected $fillable = ['type', 'name', 'name_key', 'name_bn', 'parent_id', 'is_active'];

    protected $casts = ['is_active' => 'boolean'];

    public function parent(): BelongsTo
    {
        return $this->belongsTo(self::class, 'parent_id');
    }

    public function children(): HasMany
    {
        return $this->hasMany(self::class, 'parent_id');
    }
}
