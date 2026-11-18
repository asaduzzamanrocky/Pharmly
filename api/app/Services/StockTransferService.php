<?php

namespace App\Services;

use App\Models\Batch;
use App\Models\Medicine;
use App\Models\StockMovement;
use App\Models\StockTransfer;
use App\Models\StockTransferItem;
use App\Models\User;
use App\Support\BranchContext;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Moving stock between branches. A request names batches and quantities; when it is approved the quantity leaves the source
 * batch (a negative `transfer` movement) and arrives in the same batch number in the destination branch (a positive one),
 * keeping expiry date and cost. Stock is only ever moved by these movements.
 */
class StockTransferService
{
    public function __construct(private BranchContext $branches, private AuditLogger $audit) {}

    /**
     * @param  array{from_branch_id?:int,to_branch_id:int,note?:?string,items:array<int,array{batch_id:int,purchase_unit:string,quantity:int}>}  $data
     */
    public function request(User $user, array $data): StockTransfer
    {
        $from = (int) (($user->hasRole('Admin') && ! empty($data['from_branch_id'])) ? $data['from_branch_id'] : ($user->branch_id ?: $this->branches->mainId()));
        $to = (int) $data['to_branch_id'];

        if ($from === $to) {
            $this->fail('to_branch_id', 'Choose a different branch to send the stock to.');
        }

        return DB::transaction(function () use ($user, $data, $from, $to) {
            $transfer = StockTransfer::create([
                'transfer_no' => 'TMP-'.bin2hex(random_bytes(8)), 'from_branch_id' => $from, 'to_branch_id' => $to,
                'status' => StockTransfer::PENDING, 'note' => $data['note'] ?? null, 'requested_by' => $user->id,
            ]);
            $transfer->update(['transfer_no' => sprintf('TR-%s-%06d', now(config('app.shop_timezone'))->format('Ymd'), $transfer->id)]);

            $seen = [];
            foreach ($data['items'] as $i => $line) {
                $batch = Batch::withoutGlobalScopes()->where('id', $line['batch_id'])->where('branch_id', $from)->first();
                if (! $batch) {
                    $this->fail("items.$i.batch_id", 'That batch is not in the sending branch.');
                }
                if (isset($seen[$batch->id])) {
                    $this->fail("items.$i.batch_id", 'The same batch is on this transfer twice.');
                }
                $seen[$batch->id] = true;

                $size = Medicine::findOrFail($batch->medicine_id)->saleUnitSizes()[$line['purchase_unit']] ?? null;
                if ($size === null) {
                    $this->fail("items.$i.purchase_unit", 'That medicine is not packed that way.');
                }
                $qty = $size * (int) $line['quantity'];
                if ($qty > $batch->qty_available) {
                    $this->fail("items.$i.quantity", "Only {$batch->qty_available} are left in batch {$batch->batch_no} (in the smallest unit).");
                }

                StockTransferItem::create(['stock_transfer_id' => $transfer->id, 'batch_id' => $batch->id, 'medicine_id' => $batch->medicine_id, 'base_qty' => $qty]);
            }

            $this->audit->record('transfer.requested', $user, $transfer, "Transfer {$transfer->transfer_no} requested", ['from' => $from, 'to' => $to]);

            return $transfer;
        });
    }

    /** Who may approve: an Admin, or a Manager of the sending branch who did not make the request. */
    public function canApprove(User $user, StockTransfer $t): bool
    {
        if ($user->hasRole('Admin')) {
            return true;
        }

        return $user->hasRole('Manager') && (int) ($user->branch_id ?: $this->branches->mainId()) === (int) $t->from_branch_id && $user->id !== $t->requested_by;
    }

    public function approve(StockTransfer $transfer, User $user): StockTransfer
    {
        return $this->branches->withAll(fn () => DB::transaction(function () use ($transfer, $user) {
            $transfer = StockTransfer::whereKey($transfer->id)->lockForUpdate()->firstOrFail();
            if ($transfer->status !== StockTransfer::PENDING) {
                $this->fail('transfer', "This transfer is already {$transfer->status}.");
            }

            foreach ($transfer->items()->get() as $item) {
                $source = Batch::withoutGlobalScopes()->whereKey($item->batch_id)->lockForUpdate()->firstOrFail();
                if ($item->base_qty > $source->qty_available) {
                    $this->fail('transfer', "Batch {$source->batch_no} no longer has enough stock ({$source->qty_available} left).");
                }

                // Into the destination branch: the same batch number, expiry date and cost.
                $dest = Batch::withoutGlobalScopes()->where('medicine_id', $source->medicine_id)->where('branch_id', $transfer->to_branch_id)->where('batch_no', $source->batch_no)->lockForUpdate()->first();
                if ($dest) {
                    $dest->increment('qty_available', $item->base_qty);
                    $dest->increment('qty_received', $item->base_qty);
                } else {
                    $dest = new Batch([
                        'medicine_id' => $source->medicine_id, 'batch_no' => $source->batch_no, 'mfg_date' => $source->mfg_date,
                        'expiry_date' => $source->expiry_date, 'purchase_price' => $source->getRawOriginal('purchase_price'),
                        'qty_received' => $item->base_qty, 'qty_available' => $item->base_qty,
                    ]);
                    $dest->branch_id = $transfer->to_branch_id;
                    $dest->save();
                }

                $source->decrement('qty_available', $item->base_qty);

                foreach ([[$source, -$item->base_qty, "Transfer {$transfer->transfer_no} to {$transfer->to->name}"], [$dest, $item->base_qty, "Transfer {$transfer->transfer_no} from {$transfer->from->name}"]] as [$batch, $qty, $reason]) {
                    StockMovement::create([
                        'medicine_id' => $batch->medicine_id, 'batch_id' => $batch->id, 'type' => StockMovement::TRANSFER, 'quantity' => $qty,
                        'user_id' => $user->id, 'reason' => $reason, 'reference_type' => $transfer->getMorphClass(), 'reference_id' => $transfer->getKey(),
                    ]);
                }
                $item->update(['destination_batch_id' => $dest->id]);
            }

            $transfer->update(['status' => StockTransfer::COMPLETED, 'decided_by' => $user->id, 'decided_at' => now()]);
            $this->audit->record('transfer.completed', $user, $transfer, "Transfer {$transfer->transfer_no} approved", ['items' => $transfer->items()->count()]);

            return $transfer;
        }));
    }

    public function reject(StockTransfer $transfer, User $user, string $reason): StockTransfer
    {
        return DB::transaction(function () use ($transfer, $user, $reason) {
            $transfer = StockTransfer::whereKey($transfer->id)->lockForUpdate()->firstOrFail();
            if ($transfer->status !== StockTransfer::PENDING) {
                $this->fail('transfer', "This transfer is already {$transfer->status}.");
            }
            $transfer->update(['status' => StockTransfer::REJECTED, 'decided_by' => $user->id, 'decided_at' => now(), 'decision_note' => $reason]);
            $this->audit->record('transfer.rejected', $user, $transfer, "Transfer {$transfer->transfer_no} rejected", ['reason' => $reason]);

            return $transfer;
        });
    }

    private function fail(string $field, string $message): never
    {
        throw ValidationException::withMessages([$field => $message]);
    }
}
