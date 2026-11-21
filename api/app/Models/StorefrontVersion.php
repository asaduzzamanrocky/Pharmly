<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class StorefrontVersion extends Model
{
    protected $guarded = [];

    protected $casts = ['theme' => 'array', 'seo' => 'array', 'is_sample' => 'boolean', 'published_at' => 'datetime'];

    public function sections(): HasMany
    {
        return $this->hasMany(StorefrontSection::class, 'version_id')->orderBy('position');
    }

    public function menuItems(): HasMany
    {
        return $this->hasMany(StorefrontMenuItem::class, 'version_id')->orderBy('position');
    }

    public function creator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }

    public function publisher(): BelongsTo
    {
        return $this->belongsTo(User::class, 'published_by');
    }
}
