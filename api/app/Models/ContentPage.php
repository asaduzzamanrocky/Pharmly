<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class ContentPage extends Model
{
    protected $guarded = [];

    protected $casts = ['edited_at' => 'datetime', 'reviewed_at' => 'datetime'];

    public function editor(): BelongsTo
    {
        return $this->belongsTo(User::class, 'edited_by');
    }

    public function reviewer(): BelongsTo
    {
        return $this->belongsTo(User::class, 'reviewed_by');
    }

    /** template (never edited) | edited (changed, awaiting an Admin's review) | reviewed */
    public function status(): string
    {
        if ($this->reviewed_at !== null) {
            return 'reviewed';
        }

        return $this->edited_at !== null ? 'edited' : 'template';
    }
}
