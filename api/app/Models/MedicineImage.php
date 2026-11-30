<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** A picture of a medicine (or a generic illustration) with where it came from. Only APPROVED records are ever public. */
class MedicineImage extends Model
{
    public const PENDING = 'pending';

    public const APPROVED = 'approved';

    public const REJECTED = 'rejected';

    public const SOURCES = ['own_photo', 'manufacturer_permission', 'wikimedia_commons', 'dailymed', 'zip_import'];

    protected $guarded = [];

    protected $casts = ['widths' => 'array', 'formats' => 'array', 'retrieved_at' => 'datetime', 'approved_at' => 'datetime'];

    public function medicine(): BelongsTo
    {
        return $this->belongsTo(Medicine::class);
    }

    public function generic(): BelongsTo
    {
        return $this->belongsTo(Generic::class);
    }

    public function approver(): BelongsTo
    {
        return $this->belongsTo(User::class, 'approved_by');
    }

    public function scopeApproved(Builder $q): Builder
    {
        return $q->where('medicine_images.status', self::APPROVED);
    }

    /** A record of a medicine is a "medicine" picture; a record of a generic is an illustration. */
    public function level(): string
    {
        return $this->medicine_id ? 'medicine' : 'generic';
    }
}
