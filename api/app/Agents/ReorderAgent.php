<?php

namespace App\Agents;

use App\Models\AgentTask;
use App\Models\Batch;
use App\Models\Medicine;
use App\Models\User;
use App\Services\MedicineRequestService;
use App\Services\PurchaseOrderService;
use App\Support\Money;
use Illuminate\Support\Facades\DB;

/**
 * Daily: finds medicines whose sellable stock has fallen to the reorder level, works out how much to order from how fast
 * they sell, and drafts one purchase order per supplier. Approving creates a DRAFT purchase order (a manager still has to
 * send it). It never contacts a supplier.
 */
class ReorderAgent extends Agent
{
    /** Cover this many days of sales (at least twice the reorder level). */
    private const COVER_DAYS = 21;

    public function key(): string
    {
        return 'reorder';
    }

    public function label(): string
    {
        return 'Reorder agent';
    }

    public function description(): string
    {
        return 'Checks stock against reorder levels and sales speed and drafts purchase orders per supplier.';
    }

    public function systemPrompt(): string
    {
        return 'You write short, plain-language notes for a pharmacy manager about what to reorder and why. Use only the facts you are given. '
            .'Never give medical or dosing advice.';
    }

    public function schedule(): ?string
    {
        return '0 8 * * *';        // every day at 08:00
    }

    public function run(): int
    {
        $today = Batch::today();
        $since = now()->subDays(30)->utc()->toDateTimeString();

        $sellable = DB::table('batches')->selectRaw('medicine_id, SUM(CASE WHEN qty_available > 0 AND expiry_date >= ? THEN qty_available ELSE 0 END) AS q', [$today])
            ->groupBy('medicine_id')->pluck('q', 'medicine_id');

        $sold = DB::table('sale_items')->join('sales', 'sales.id', '=', 'sale_items.sale_id')->where('sales.created_at', '>=', $since)
            ->groupBy('sale_items.medicine_id')->selectRaw('sale_items.medicine_id, SUM(sale_items.base_qty - sale_items.returned_qty) AS q')->pluck('q', 'medicine_id')->all();
        foreach (DB::table('order_items')->join('orders', 'orders.id', '=', 'order_items.order_id')->whereIn('orders.status', ['confirmed', 'packed', 'shipped', 'delivered'])
            ->where('orders.confirmed_at', '>=', $since)->groupBy('order_items.medicine_id')->selectRaw('order_items.medicine_id, SUM(order_items.base_qty) AS q')->pluck('q', 'medicine_id') as $id => $q) {
            $sold[$id] = ($sold[$id] ?? 0) + $q;
        }

        // Already on order from a supplier: do not order it twice.
        $onOrder = DB::table('purchase_order_items')->join('purchase_orders', 'purchase_orders.id', '=', 'purchase_order_items.purchase_order_id')
            ->whereIn('purchase_orders.status', ['sent', 'partially_received'])
            ->groupBy('purchase_order_items.medicine_id')->selectRaw('purchase_order_items.medicine_id, SUM(purchase_order_items.base_qty - purchase_order_items.received_base_qty) AS q')->pluck('q', 'medicine_id');

        $bySupplier = [];
        $noSupplier = [];

        foreach (Medicine::where('is_active', true)->whereIn('id', $sellable->keys())->get() as $m) {
            $have = (int) ($sellable[$m->id] ?? 0);
            if ($have > $m->reorder_level) {
                continue;
            }

            $perDay = ($sold[$m->id] ?? 0) / 30;
            $target = max($m->reorder_level * 2, (int) ceil($perDay * self::COVER_DAYS));
            $need = $target - $have - (int) ($onOrder[$m->id] ?? 0);
            if ($need <= 0) {
                continue;
            }

            $last = DB::table('goods_receipt_items AS i')->join('goods_receipts AS r', 'r.id', '=', 'i.goods_receipt_id')->where('i.medicine_id', $m->id)
                ->orderByDesc('r.received_date')->orderByDesc('r.id')->first(['r.supplier_id', 'i.unit_cost']);

            $sizes = $m->saleUnitSizes();
            $unit = array_key_last($sizes);                 // the biggest pack the medicine has
            $size = $sizes[$unit];
            $packs = (int) ceil($need / $size);
            $line = [
                'medicine_id' => $m->id, 'purchase_unit' => $unit, 'quantity' => $packs,
                'pack_cost' => $last ? number_format((float) $last->unit_cost * $size, 2, '.', '') : '0.00',
                'text' => "{$m->name} {$m->strength}: order {$packs} {$unit}".($packs === 1 ? '' : 's')." ({$need} in the smallest unit) - in stock {$have}, reorder level {$m->reorder_level}, selling about ".round($perDay, 1).' a day',
                'cost_known' => (bool) $last,
            ];

            $last ? $bySupplier[$last->supplier_id][] = $line : $noSupplier[] = $line;
        }

        $made = 0;
        $suppliers = DB::table('suppliers')->whereIn('id', array_keys($bySupplier))->pluck('name', 'id');

        foreach ($bySupplier as $supplierId => $lines) {
            $total = array_sum(array_map(fn ($l) => Money::toPaisa($l['pack_cost']) * $l['quantity'], $lines));
            $facts = "Supplier {$suppliers[$supplierId]}. ".implode('. ', array_column($lines, 'text')).'.';
            $summary = $this->runner->ask($this, "Explain in two or three plain sentences why these items should be reordered. Facts: $facts");

            $task = $this->tasks->propose(
                $this->key(), 'create_purchase_order', "Reorder from {$suppliers[$supplierId]} (".count($lines).' items)', $summary,
                [
                    'supplier_id' => (int) $supplierId,
                    'items' => array_map(fn ($l) => array_intersect_key($l, array_flip(['medicine_id', 'purchase_unit', 'quantity', 'pack_cost'])), $lines),
                    'display' => array_merge(
                        ["Create a DRAFT purchase order to {$suppliers[$supplierId]} (estimated cost ".Money::fromPaisa($total).' BDT, from the last purchase prices). You send it later.'],
                        array_map(fn ($l) => $l['text'].($l['cost_known'] ? '' : ' [no earlier price: enter the cost]'), $lines),
                    ),
                ],
                ['lines' => count($lines)], null, "reorder:supplier:$supplierId",
            );
            $made += $task ? 1 : 0;
        }

        if ($noSupplier) {
            $task = $this->tasks->propose(
                $this->key(), 'info', 'Low stock but no supplier known ('.count($noSupplier).' items)',
                'These medicines are running low, but nothing has ever been received for them, so there is no supplier to order from. Create a purchase order by hand.',
                ['display' => array_column($noSupplier, 'text')], [], null, 'reorder:no-supplier',
            );
            $made += $task ? 1 : 0;
        }

        // Medicines customers asked for online that the shop does not stock (a request is demand even if it never sold a unit).
        $demand = array_values(array_filter(app(MedicineRequestService::class)->demand(10), fn ($d) => $d['requests'] >= 1));
        if ($demand) {
            $task = $this->tasks->propose(
                $this->key(), 'info', 'Customers are asking for '.count($demand).' medicines you do not stock',
                'These medicines were requested on the online store. Consider buying them. (A request reserves nothing and takes no money.)',
                ['display' => array_map(fn ($d) => "{$d['name']}: {$d['requests']} request".($d['requests'] === 1 ? '' : 's')." ({$d['quantity']} units asked)", $demand)],
                ['requests' => array_sum(array_column($demand, 'requests'))], null, 'reorder:requested',
            );
            $made += $task ? 1 : 0;
        }

        return $made;
    }

    /** Approved: draft a purchase order. It is NOT sent. */
    public function execute(AgentTask $task, User $by): array
    {
        $p = $task->proposal;
        if ($task->type === 'info') {
            return ['acknowledged' => true];
        }

        $po = app(PurchaseOrderService::class)->create($by, [
            'supplier_id' => $p['supplier_id'],
            'order_date' => now(config('app.shop_timezone'))->toDateString(),
            'notes' => 'Drafted by the reorder agent and approved by '.$by->name,
            'items' => $p['items'],
        ]);

        return ['purchase_order' => $po->po_no, 'purchase_order_id' => $po->id];
    }
}
