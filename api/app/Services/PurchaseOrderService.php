<?php

namespace App\Services;

use App\Models\Medicine;
use App\Models\PurchaseOrder;
use App\Models\PurchaseOrderItem;
use App\Models\User;
use App\Support\Money;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Purchase orders to a supplier. Lines are ordered in boxes, strips or tablets (the medicine's pack
 * sizes); everything is stored in the smallest unit like the rest of the system.
 * Status: draft (editable) -> sent -> partially_received -> received, or cancelled before any receipt.
 */
class PurchaseOrderService
{
    /**
     * @param  array{supplier_id:int,order_date:string,expected_date?:?string,notes?:?string,items:array<int,array{medicine_id:int,purchase_unit:string,quantity:int,pack_cost:mixed}>}  $data
     */
    public function create(User $user, array $data): PurchaseOrder
    {
        return DB::transaction(function () use ($user, $data) {
            $order = PurchaseOrder::create([
                'po_no' => 'TMP-'.bin2hex(random_bytes(8)),
                'supplier_id' => $data['supplier_id'],
                'status' => PurchaseOrder::DRAFT,
                'order_date' => $data['order_date'],
                'expected_date' => $data['expected_date'] ?? null,
                'notes' => $data['notes'] ?? null,
                'created_by' => $user->id,
            ]);
            $order->update(['po_no' => sprintf('PO-%s-%06d', now(config('app.shop_timezone'))->format('Ymd'), $order->id)]);
            $this->writeItems($order, $data['items']);

            return $order;
        });
    }

    /** Only a draft can be changed. */
    public function update(PurchaseOrder $order, array $data): PurchaseOrder
    {
        return DB::transaction(function () use ($order, $data) {
            $order = PurchaseOrder::whereKey($order->id)->lockForUpdate()->firstOrFail();
            $this->requireStatus($order, [PurchaseOrder::DRAFT], 'Only a draft purchase order can be edited.');

            $order->update([
                'supplier_id' => $data['supplier_id'],
                'order_date' => $data['order_date'],
                'expected_date' => $data['expected_date'] ?? null,
                'notes' => $data['notes'] ?? null,
            ]);
            $order->items()->delete();
            $this->writeItems($order, $data['items']);

            return $order;
        });
    }

    public function send(PurchaseOrder $order): PurchaseOrder
    {
        return DB::transaction(function () use ($order) {
            $order = PurchaseOrder::whereKey($order->id)->lockForUpdate()->firstOrFail();
            $this->requireStatus($order, [PurchaseOrder::DRAFT], 'Only a draft purchase order can be sent.');
            if (! $order->items()->exists()) {
                $this->fail('Add at least one item before sending.');
            }
            $order->update(['status' => PurchaseOrder::SENT, 'sent_at' => now()]);

            return $order;
        });
    }

    /** Cancel before anything was received. */
    public function cancel(PurchaseOrder $order): PurchaseOrder
    {
        return DB::transaction(function () use ($order) {
            $order = PurchaseOrder::whereKey($order->id)->lockForUpdate()->firstOrFail();
            $this->requireStatus($order, [PurchaseOrder::DRAFT, PurchaseOrder::SENT], 'Only a draft or sent purchase order with nothing received can be cancelled.');
            $order->update(['status' => PurchaseOrder::CANCELLED, 'cancelled_at' => now()]);

            return $order;
        });
    }

    /** @param array<int,array<string,mixed>> $items */
    private function writeItems(PurchaseOrder $order, array $items): void
    {
        $medicines = Medicine::whereIn('id', collect($items)->pluck('medicine_id'))->get()->keyBy('id');
        $errors = [];
        $total = 0;
        $seen = [];

        foreach ($items as $i => $line) {
            $m = $medicines[$line['medicine_id']];
            $size = $m->saleUnitSizes()[$line['purchase_unit']] ?? null;

            if ($size === null) {
                $errors["items.$i.purchase_unit"] = "{$m->name} is not packed by the {$line['purchase_unit']}.";

                continue;
            }
            if (isset($seen[$m->id][$line['purchase_unit']])) {
                $errors["items.$i.medicine_id"] = "{$m->name} is already on this order in the same unit.";

                continue;
            }
            $seen[$m->id][$line['purchase_unit']] = true;

            $packCost = Money::toPaisa($line['pack_cost']);
            $lineTotal = $packCost * (int) $line['quantity'];
            $total += $lineTotal;

            PurchaseOrderItem::create([
                'purchase_order_id' => $order->id,
                'medicine_id' => $m->id,
                'purchase_unit' => $line['purchase_unit'],
                'unit_size' => $size,
                'quantity' => (int) $line['quantity'],
                'base_qty' => $size * (int) $line['quantity'],
                'pack_cost' => Money::fromPaisa($packCost),
                'unit_cost' => number_format($packCost / 100 / $size, 4, '.', ''),
                'line_total' => Money::fromPaisa($lineTotal),
            ]);
        }

        if ($errors) {
            throw ValidationException::withMessages($errors);
        }

        $order->update(['total' => Money::fromPaisa($total)]);
    }

    /** @param array<int,string> $allowed */
    private function requireStatus(PurchaseOrder $order, array $allowed, string $message): void
    {
        if (! in_array($order->status, $allowed, true)) {
            $this->fail($message);
        }
    }

    private function fail(string $message): never
    {
        throw ValidationException::withMessages(['purchase_order' => $message]);
    }
}
