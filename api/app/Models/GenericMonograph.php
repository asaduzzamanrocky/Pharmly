<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class GenericMonograph extends Model
{
    protected $guarded = [];

    protected $casts = ['sections' => 'array', 'retrieved_at' => 'datetime', 'edited_at' => 'datetime', 'reviewed_at' => 'datetime'];

    public function generic(): BelongsTo
    {
        return $this->belongsTo(Generic::class);
    }

    public function editor(): BelongsTo
    {
        return $this->belongsTo(User::class, 'edited_by');
    }

    public function reviewer(): BelongsTo
    {
        return $this->belongsTo(User::class, 'reviewed_by');
    }

    public function isReviewed(): bool
    {
        return $this->status === 'reviewed';
    }
}
