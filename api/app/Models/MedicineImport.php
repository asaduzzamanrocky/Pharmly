<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** One uploaded catalogue file and what was done with it (dry run, apply). The file stays in private storage. */
class MedicineImport extends Model
{
    protected $guarded = [];

    protected $casts = [
        'columns' => 'array', 'mapping' => 'array', 'report' => 'array',
        'dry_run_at' => 'datetime', 'applied_at' => 'datetime',
    ];

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }
}
