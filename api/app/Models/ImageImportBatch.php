<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/** One bulk run that brought pictures in: a ZIP import or an open-licence fetch. A whole batch can be undone. */
class ImageImportBatch extends Model
{
    protected $guarded = [];

    protected $casts = ['report' => 'array', 'counts' => 'array', 'approve_all' => 'boolean', 'applied_at' => 'datetime', 'undone_at' => 'datetime'];

    public function images(): HasMany
    {
        return $this->hasMany(MedicineImage::class, 'batch_id');
    }

    public function creator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }
}
