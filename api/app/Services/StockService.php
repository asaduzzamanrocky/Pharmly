<?php

namespace App\Services;

use App\Models\Batch;
use App\Models\Medicine;
use App\Models\StockMovement;
use App\Models\User;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * The only place that changes batch quantities. Every change writes a
 * stock_movements row, so stock is always explained by its movements.
 * All quantities are in the smallest unit (tablet / capsule / bottle).
 */
class StockService
{
    /** Receive a new batch into stock (writes a "purchase" movement). */
    public function receive(Medicine $medicine, array $data, ?User $user = null, ?string $reason = null, ?Model $reference = null, bool $skipPackCheck = false): Batch
    {
        $skipPackCheck || PackReview::assertConfirmedBeforeStock($medicine);

        return DB::transaction(function () use ($medicine, $data, $user, $reason, $reference) {
            $batch = Batch::create([
                'medicine_id' => $medicine->id,
                'batch_no' => $data['batch_no'],
                'mfg_date' => $data['mfg_date'] ?? null,
                'expiry_date' => $data['expiry_date'],
                'purchase_price' => $data['purchase_price'] ?? 0,
                // the batch keeps the MRP and the selling price it came with (per smallest unit); a past sale never reads them
                'mrp' => $data['mrp'] ?? $medicine->mrp,
                'selling_price' => $data['selling_price'] ?? $medicine->selling_price,
                'qty_received' => $data['qty'],
                'qty_available' => $data['qty'],
            ]);

            StockMovement::create([
                'medicine_id' => $medicine->id,
                'batch_id' => $batch->id,
                'type' => StockMovement::PURCHASE,
                'quantity' => $data['qty'],
                'user_id' => $user?->id,
                'reason' => $reason ?? 'Stock received',
                'reference_type' => $reference?->getMorphClass(),
                'reference_id' => $reference?->getKey(),
            ]);

            return $batch;
        });
    }

    /**
     * Pick batches for $qty units, earliest expiry first. Expired and empty
     * batches are skipped. Must be called inside a transaction (rows are locked).
     *
     * @return array<int,array{batch:Batch,qty:int}> empty if stock is not enough
     */
    public function allocateFefo(int $medicineId, int $qty): array
    {
        $batches = Batch::where('medicine_id', $medicineId)
            ->sellable()
            ->fefo()
            ->lockForUpdate()
            ->get();

        if ($batches->sum('qty_available') < $qty) {
            return [];
        }

        $allocations = [];
        $remaining = $qty;

        foreach ($batches as $batch) {
            if ($remaining <= 0) {
                break;
            }
            $take = min($remaining, $batch->qty_available);
            $allocations[] = ['batch' => $batch, 'qty' => $take];
            $remaining -= $take;
        }

        return $allocations;
    }

    /** Put stock back into the batch it was sold from (writes a "return" movement). */
    public function returnToBatch(Batch $batch, int $qty, Model $reference, ?User $user, string $reason = 'Sales return'): void
    {
        $batch->increment('qty_available', $qty);

        StockMovement::create([
            'medicine_id' => $batch->medicine_id,
            'batch_id' => $batch->id,
            'type' => StockMovement::RETURN,
            'quantity' => $qty,
            'user_id' => $user?->id,
            'reason' => $reason,
            'reference_type' => $reference->getMorphClass(),
            'reference_id' => $reference->getKey(),
        ]);
    }

    /** Remove what is left of an expired batch (writes an expiry_write_off movement). */
    public function writeOffExpired(Batch $batch, ?User $user, ?string $reason = null): void
    {
        DB::transaction(function () use ($batch, $user, $reason) {
            $batch = Batch::whereKey($batch->id)->lockForUpdate()->firstOrFail();
            $qty = $batch->qty_available;

            if ($qty <= 0) {
                return;
            }

            $batch->update(['qty_available' => 0]);

            StockMovement::create([
                'medicine_id' => $batch->medicine_id,
                'batch_id' => $batch->id,
                'type' => StockMovement::EXPIRY_WRITE_OFF,
                'quantity' => -$qty,
                'user_id' => $user?->id,
                'reason' => $reason ?: 'Expired stock written off',
            ]);
            app(AuditLogger::class)->record('stock.written_off', $user, $batch, "Expired batch {$batch->batch_no} written off", ['quantity' => $qty, 'reason' => $reason]);
        });
    }

    /**
     * A correction of a batch's quantity (damage, theft, a miscount, stock found). `$signed` is in the smallest unit:
     * negative removes stock, positive adds it. Written as an `adjustment` movement and to the audit log.
     */
    public function adjust(Batch $batch, int $signed, User $user, string $reason, bool $skipPackCheck = false): StockMovement
    {
        $signed > 0 && ! $skipPackCheck && PackReview::assertConfirmedBeforeStock(Medicine::findOrFail($batch->medicine_id));

        return DB::transaction(function () use ($batch, $signed, $user, $reason) {
            $batch = Batch::whereKey($batch->id)->lockForUpdate()->firstOrFail();
            $before = $batch->qty_available;

            if ($signed === 0) {
                throw ValidationException::withMessages(['quantity' => __('The quantity cannot be zero.')]);
            }
            if ($before + $signed < 0) {
                throw ValidationException::withMessages(['quantity' => __('Only :before are in this batch (in the smallest unit).', ['before' => $before])]);
            }

            $batch->increment('qty_available', $signed);
            if ($signed > 0) {
                $batch->increment('qty_received', $signed);     // keeps received >= available
            }

            $movement = StockMovement::create([
                'medicine_id' => $batch->medicine_id, 'batch_id' => $batch->id, 'type' => StockMovement::ADJUSTMENT,
                'quantity' => $signed, 'user_id' => $user->id, 'reason' => $reason,
            ]);
            app(AuditLogger::class)->record('stock.adjusted', $user, $batch, "Stock of batch {$batch->batch_no} adjusted", ['change' => $signed, 'before' => $before, 'after' => $before + $signed, 'reason' => $reason]);

            return $movement;
        });
    }

    /** Take $qty out of a batch for a sale. */
    public function issueForSale(Batch $batch, int $qty, Model $sale, ?User $user, string $reason = 'POS sale'): void
    {
        $batch->decrement('qty_available', $qty);

        StockMovement::create([
            'medicine_id' => $batch->medicine_id,
            'batch_id' => $batch->id,
            'type' => StockMovement::SALE,
            'quantity' => -$qty,
            'user_id' => $user?->id,
            'reason' => $reason,
            'reference_type' => $sale->getMorphClass(),
            'reference_id' => $sale->getKey(),
        ]);
    }
}
