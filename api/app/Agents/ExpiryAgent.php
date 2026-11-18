<?php

namespace App\Agents;

use App\Models\AgentTask;
use App\Models\Batch;
use App\Models\User;
use App\Services\StockService;
use App\Services\SupplierReturnService;
use Carbon\Carbon;
use Illuminate\Support\Facades\DB;

/**
 * Daily: looks at batches that have expired or are about to, and suggests one of
 * - write off an expired batch (approving removes its stock through an expiry_write_off movement),
 * - return a near-expiry batch to the supplier that delivered it (approving records a supplier return),
 * - give a discount on batches expiring within 30 days (information only: the shop has no price-per-batch feature).
 */
class ExpiryAgent extends Agent
{
    private const MAX_PER_KIND = 25;

    public function key(): string
    {
        return 'expiry';
    }

    public function label(): string
    {
        return 'Expiry agent';
    }

    public function description(): string
    {
        return 'Lists batches near expiry and suggests a discount, a return to the supplier, or a write-off.';
    }

    public function systemPrompt(): string
    {
        return 'You write short, plain-language notes for a pharmacy manager about batches that are expiring. Use only the facts you are given. '
            .'Never give medical or dosing advice.';
    }

    public function schedule(): ?string
    {
        return '30 7 * * *';       // every day at 07:30
    }

    public function approverRoles(): array
    {
        return ['Admin', 'Manager'];
    }

    public function run(): int
    {
        $today = Batch::today();
        $made = 0;

        $base = fn () => DB::table('batches')->join('medicines', 'medicines.id', '=', 'batches.medicine_id')->where('batches.qty_available', '>', 0)
            ->select('batches.id', 'batches.batch_no', 'batches.qty_available', 'batches.expiry_date', 'batches.purchase_price', 'medicines.name', 'medicines.strength');

        // 1. Expired: write off.
        foreach ($base()->whereDate('batches.expiry_date', '<', $today)->orderBy('batches.expiry_date')->limit(self::MAX_PER_KIND)->get() as $b) {
            $value = number_format($b->qty_available * (float) $b->purchase_price, 2, '.', '');
            $what = "{$b->name} {$b->strength}, batch {$b->batch_no}: {$b->qty_available} left, expired {$this->day($b->expiry_date)} (cost value {$value} BDT)";
            $task = $this->tasks->propose($this->key(), 'write_off_batch', "Write off expired {$b->name} (batch {$b->batch_no})",
                $this->runner->ask($this, "Say in one plain sentence why this expired batch should be written off. Facts: $what."),
                ['batch_id' => $b->id, 'display' => ["Remove the {$b->qty_available} units left in batch {$b->batch_no} from stock as an expiry write-off ($value BDT at cost).", $what]],
                ['batch_id' => $b->id], null, "expiry:writeoff:{$b->id}");
            $made += $task ? 1 : 0;
        }

        // 2. Expiring in 15 to 90 days, delivered by a known supplier: return it.
        $limit = Carbon::parse($today)->addDays(90)->toDateString();
        $from = Carbon::parse($today)->addDays(15)->toDateString();
        foreach ($base()->whereDate('batches.expiry_date', '>=', $from)->whereDate('batches.expiry_date', '<=', $limit)->orderBy('batches.expiry_date')->limit(self::MAX_PER_KIND * 4)->get() as $b) {
            $supplier = DB::table('goods_receipt_items AS i')->join('goods_receipts AS r', 'r.id', '=', 'i.goods_receipt_id')->join('suppliers AS s', 's.id', '=', 'r.supplier_id')
                ->where('i.batch_id', $b->id)->first(['s.id', 's.name']);
            if (! $supplier) {
                continue;
            }
            if ($made >= self::MAX_PER_KIND * 2) {
                break;
            }
            $credit = number_format($b->qty_available * (float) $b->purchase_price, 2, '.', '');
            $what = "{$b->name} {$b->strength}, batch {$b->batch_no}: {$b->qty_available} left, expires {$this->day($b->expiry_date)}, delivered by {$supplier->name}";
            $task = $this->tasks->propose($this->key(), 'return_batch', "Return {$b->name} (batch {$b->batch_no}) to {$supplier->name}",
                $this->runner->ask($this, "Say in one plain sentence why this batch should be returned to its supplier before it expires. Facts: $what."),
                ['batch_id' => $b->id, 'supplier_id' => $supplier->id, 'display' => ["Send all {$b->qty_available} units back to {$supplier->name} and record a supplier return (credit about $credit BDT at cost).", $what]],
                ['batch_id' => $b->id], null, "expiry:return:{$b->id}");
            $made += $task ? 1 : 0;
        }

        // 3. Expiring within 30 days: one list for a discount decision.
        $soon = $base()->whereDate('batches.expiry_date', '>=', $today)->whereDate('batches.expiry_date', '<=', Carbon::parse($today)->addDays(30)->toDateString())
            ->orderBy('batches.expiry_date')->limit(self::MAX_PER_KIND)->get();
        if ($soon->isNotEmpty()) {
            $lines = $soon->map(fn ($b) => "{$b->name} {$b->strength}, batch {$b->batch_no}: {$b->qty_available} left, expires {$this->day($b->expiry_date)}")->all();
            $task = $this->tasks->propose($this->key(), 'info', 'Batches expiring within 30 days ('.count($lines).')',
                $this->runner->ask($this, 'Say in two plain sentences that these batches should be sold soon, for example with a discount at the counter. Facts: '.implode('; ', $lines).'.'),
                ['display' => $lines], [], null, 'expiry:discount');
            $made += $task ? 1 : 0;
        }

        return $made;
    }

    private function day(mixed $date): string
    {
        return substr((string) $date, 0, 10);
    }

    public function execute(AgentTask $task, User $by): array
    {
        $p = $task->proposal;

        return match ($task->type) {
            'write_off_batch' => $this->writeOff($p, $by),
            'return_batch' => $this->returnBatch($p, $by),
            default => ['acknowledged' => true],
        };
    }

    private function writeOff(array $p, User $by): array
    {
        $batch = Batch::findOrFail($p['batch_id']);
        if ($batch->status !== 'expired') {
            throw new \RuntimeException('This batch is not expired (any more).');
        }
        app(StockService::class)->writeOffExpired($batch, $by, 'Expired stock written off (expiry agent, approved)');

        return ['written_off' => $batch->batch_no];
    }

    private function returnBatch(array $p, User $by): array
    {
        $batch = Batch::findOrFail($p['batch_id']);
        if ($batch->qty_available < 1) {
            throw new \RuntimeException('Nothing is left in this batch.');
        }
        $return = app(SupplierReturnService::class)->create($by, [
            'supplier_id' => $p['supplier_id'], 'batch_id' => $batch->id, 'purchase_unit' => 'unit',
            'quantity' => $batch->qty_available, 'reason' => 'Near expiry (expiry agent, approved)',
        ]);

        return ['supplier_return' => $return->return_no];
    }
}
