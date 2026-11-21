<?php

namespace App\Models;

use App\Models\Concerns\BelongsToBranch;
use App\Models\Scopes\BranchScope;
use App\Services\MedicineRequestService;
use Carbon\Carbon;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;

class Batch extends Model
{
    use BelongsToBranch;

    /** Stock belongs to a branch: while a branch is set, only its batches are visible. */
    protected static function booted(): void
    {
        static::addGlobalScope(new BranchScope);

        // Stock arrived: customers waiting for this medicine are flagged "available" (nothing is reserved or sent).
        static::created(function (Batch $b) {
            if ($b->qty_available > 0 && $b->expiry_date->toDateString() >= self::today()) {
                static::flagRequests($b->medicine_id);
            }
        });
        static::updated(function (Batch $b) {
            if ($b->wasChanged('qty_available') && $b->qty_available > (int) $b->getOriginal('qty_available') && $b->expiry_date->toDateString() >= self::today()) {
                static::flagRequests($b->medicine_id);
            }
        });
    }

    /** Receiving stock must never fail because of this side effect, so a problem is reported and the stock still saves. */
    private static function flagRequests(int $medicineId): void
    {
        try {
            MedicineRequestService::flagAvailable($medicineId);
        } catch (\Throwable $e) {
            report($e);
        }
    }

    protected $fillable = [
        'medicine_id',
        'batch_no',
        'mfg_date',
        'expiry_date',
        'purchase_price',
        'mrp',
        'selling_price',
        'qty_received',
        'qty_available',
    ];

    protected $casts = [
        'mfg_date' => 'date:Y-m-d',
        'expiry_date' => 'date:Y-m-d',
        'purchase_price' => 'decimal:2',
        'mrp' => 'decimal:2',
        'selling_price' => 'decimal:2',
        'qty_received' => 'integer',
        'qty_available' => 'integer',
    ];

    protected $appends = ['status', 'days_to_expiry'];

    public function medicine()
    {
        return $this->belongsTo(Medicine::class);
    }

    /**
     * Today's date in the shop's own timezone (Asia/Dhaka). Expiry dates are plain
     * calendar dates, so "expired" must follow the shop's day, not UTC's: otherwise a
     * batch that expired yesterday would stay sellable until 6 am.
     */
    public static function today(): string
    {
        return now(config('app.shop_timezone'))->toDateString();
    }

    /** active, expired (stock left past its date) or depleted (nothing left). */
    public function getStatusAttribute(): string
    {
        if ($this->qty_available <= 0) {
            return 'depleted';
        }

        return $this->expiry_date->toDateString() < self::today() ? 'expired' : 'active';
    }

    /** Days from today to expiry; negative when already expired, 0 on the last valid day. */
    public function getDaysToExpiryAttribute(): int
    {
        return (int) Carbon::parse(self::today())->diffInDays(Carbon::parse($this->expiry_date->toDateString()), false);
    }

    /**
     * Batches that may be sold: stock left and not expired.
     * expiry_date is the last day the batch is valid.
     */
    public function scopeSellable(Builder $query): Builder
    {
        return $query->where('qty_available', '>', 0)
            ->whereDate('expiry_date', '>=', self::today());
    }

    /** First-expiry-first-out order. */
    public function scopeFefo(Builder $query): Builder
    {
        return $query->orderBy('expiry_date')->orderBy('id');
    }
}
