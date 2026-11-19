<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** A customer's request for a medicine the shop does not stock. No stock is reserved, no money taken. */
class MedicineRequest extends Model
{
    public const NEW = 'new';

    public const CONTACTED = 'contacted';

    public const AVAILABLE = 'available';

    public const CANCELLED = 'cancelled';

    public const FULFILLED = 'fulfilled';

    public const STATUSES = [self::NEW, self::CONTACTED, self::AVAILABLE, self::CANCELLED, self::FULFILLED];

    /** Still waiting for the shop: counts as demand and blocks a duplicate. */
    public const OPEN = [self::NEW, self::CONTACTED, self::AVAILABLE];

    protected $fillable = [
        'medicine_id', 'free_name', 'strength', 'dosage_form', 'quantity', 'store_account_id', 'phone', 'customer_name',
        'note', 'status', 'assigned_to', 'staff_note', 'contacted_at', 'available_at', 'notified_at', 'fulfilled_at', 'closed_at', 'scrubbed_at', 'ip',
    ];

    protected $casts = [
        'quantity' => 'integer',
        'contacted_at' => 'datetime',
        'available_at' => 'datetime',
        'notified_at' => 'datetime',
        'fulfilled_at' => 'datetime',
        'closed_at' => 'datetime',
        'scrubbed_at' => 'datetime',
    ];

    public function medicine(): BelongsTo
    {
        return $this->belongsTo(Medicine::class);
    }

    public function account(): BelongsTo
    {
        return $this->belongsTo(StoreAccount::class, 'store_account_id');
    }

    public function assignee(): BelongsTo
    {
        return $this->belongsTo(User::class, 'assigned_to');
    }

    public function scopeOpen(Builder $q): Builder
    {
        return $q->whereIn('status', self::OPEN);
    }

    /** What to show for the medicine: the catalogue name or the free text. */
    public function displayName(): string
    {
        return $this->medicine?->name ?? (string) $this->free_name;
    }
}
