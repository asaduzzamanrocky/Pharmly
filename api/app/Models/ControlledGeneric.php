<?php

namespace App\Models;

use App\Services\ControlledList;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** One generic name on the Admin-managed controlled list. Never pre-filled from memory. */
class ControlledGeneric extends Model
{
    protected $fillable = ['name', 'name_key', 'generic_id', 'drug_class_id', 'source', 'is_official', 'added_by'];

    protected $casts = ['is_official' => 'boolean'];

    protected static function booted(): void
    {
        // The controlled list is read once per request: any change starts it afresh.
        static::saved(fn () => ControlledList::flush());
        static::deleted(fn () => ControlledList::flush());
    }

    public function generic(): BelongsTo
    {
        return $this->belongsTo(Generic::class);
    }

    public function drugClass(): BelongsTo
    {
        return $this->belongsTo(DrugClass::class);
    }

    public function addedBy(): BelongsTo
    {
        return $this->belongsTo(User::class, 'added_by');
    }
}
