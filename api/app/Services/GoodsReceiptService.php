<?php

namespace App\Services;

use App\Models\Batch;
use App\Models\GoodsReceipt;
use App\Models\GoodsReceiptItem;
use App\Models\Medicine;
use App\Models\PurchaseOrder;
use App\Models\PurchaseOrderItem;
use App\Models\User;
use App\Support\Money;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Receiving a delivery from a supplier, against a purchase order or without one.
 * Each line becomes a batch (with a `purchase` stock movement); the purchase order's received
 * quantities and status are updated in the same transaction. Receiving more than is still
 * outstanding on a purchase order is refused (extra stock is received without an order).
 */
class GoodsReceiptService
{
    public function __construct(private StockService $stock, private PackReview $packs) {}

    /**
     * @param  array{supplier_id:int,purchase_order_id?:?int,received_date:string,supplier_invoice_no?:?string,notes?:?string,items:array<int,array<string,mixed>>}  $data
     */
    public function receive(User $user, array $data): GoodsReceipt
    {
        return DB::transaction(function () use ($user, $data) {
            $po = null;
            if (! empty($data['purchase_order_id'])) {
                $po = PurchaseOrder::whereKey($data['purchase_order_id'])->lockForUpdate()->firstOrFail();
                if ((int) $po->supplier_id !== (int) $data['supplier_id']) {
                    $this->fail('supplier_id', 'This purchase order belongs to a different supplier.');
                }
                if (! in_array($po->status, [PurchaseOrder::SENT, PurchaseOrder::PARTIAL], true)) {
                    $this->fail('purchase_order_id', "A purchase order that is {$po->status} cannot receive goods.");
                }
            }

            $receipt = GoodsReceipt::create([
                'grn_no' => 'TMP-'.bin2hex(random_bytes(8)),
                'purchase_order_id' => $po?->id,
                'supplier_id' => $data['supplier_id'],
                'received_date' => $data['received_date'],
                'supplier_invoice_no' => $data['supplier_invoice_no'] ?? null,
                'notes' => $data['notes'] ?? null,
                'created_by' => $user->id,
            ]);
            $receipt->update(['grn_no' => sprintf('GRN-%s-%06d', now(config('app.shop_timezone'))->format('Ymd'), $receipt->id)]);

            $total = 0;
            $batchKeys = [];
            $poItems = $po ? $po->items()->lockForUpdate()->get()->keyBy('id') : collect();
            $receivedNow = [];

            foreach ($data['items'] as $i => $line) {
                $field = "items.$i";
                $medicine = Medicine::findOrFail($line['medicine_id']);
                // A medicine an import marked "may be a box of strips" / "pack sizes not worked out" is confirmed or corrected here, before its batch
                // is saved (and before the pack size below is used). The same audited code path as the pack-size tool.
                $this->packs->resolveAtReceipt($medicine, $line['pack_confirm'] ?? null, $user, $field);
                $size = $medicine->saleUnitSizes()[$line['purchase_unit']] ?? null;
                if ($size === null) {
                    $this->fail("$field.purchase_unit", "{$medicine->name} is not packed by the {$line['purchase_unit']}.");
                }

                $key = $medicine->id.'|'.mb_strtolower(trim($line['batch_no']));
                if (isset($batchKeys[$key]) || Batch::where('medicine_id', $medicine->id)->where('batch_no', $line['batch_no'])->exists()) {
                    $this->fail("$field.batch_no", "Batch {$line['batch_no']} of {$medicine->name} already exists.");
                }
                $batchKeys[$key] = true;

                $baseQty = $size * (int) $line['quantity'];
                $packCost = Money::toPaisa($line['pack_cost']);
                $lineTotal = $packCost * (int) $line['quantity'];
                $unitCost = number_format($packCost / 100 / $size, 4, '.', '');

                $poItem = null;
                if ($po) {
                    /** @var PurchaseOrderItem|null $poItem */
                    $poItem = $poItems->get($line['purchase_order_item_id'] ?? 0);
                    if (! $poItem || $poItem->medicine_id !== $medicine->id) {
                        $this->fail("$field.purchase_order_item_id", 'This line is not on the purchase order.');
                    }
                    $receivedNow[$poItem->id] = ($receivedNow[$poItem->id] ?? 0) + $baseQty;
                    if ($poItem->received_base_qty + $receivedNow[$poItem->id] > $poItem->base_qty) {
                        $this->fail("$field.quantity", "More than is still outstanding on the order for {$medicine->name} ({$poItem->remaining_base_qty} in the smallest unit).");
                    }
                }

                $price = app(PriceRules::class)->apply($medicine, $line, $user, $field);
                $batch = $this->stock->receive($medicine, [
                    'selling_price' => $price['selling_price'] ?? $medicine->selling_price,
                    'mrp' => $price['mrp'],
                    'batch_no' => $line['batch_no'],
                    'mfg_date' => $line['mfg_date'] ?? null,
                    'expiry_date' => $line['expiry_date'],
                    'purchase_price' => $unitCost,
                    'qty' => $baseQty,
                ], $user, "Goods received {$receipt->grn_no}", $receipt);

                GoodsReceiptItem::create([
                    'goods_receipt_id' => $receipt->id,
                    'purchase_order_item_id' => $poItem?->id,
                    'medicine_id' => $medicine->id,
                    'batch_id' => $batch->id,
                    'base_qty' => $baseQty,
                    'unit_cost' => $unitCost,
                    'line_total' => Money::fromPaisa($lineTotal),
                ]);

                $total += $lineTotal;
            }

            $receipt->update(['total' => Money::fromPaisa($total)]);
            app(AuditLogger::class)->record('purchase.received', $user, $receipt, "Goods received {$receipt->grn_no}", ['supplier_id' => $receipt->supplier_id, 'total' => $receipt->total, 'lines' => count($data['items'])]);

            if ($po) {
                foreach ($receivedNow as $itemId => $qty) {
                    PurchaseOrderItem::whereKey($itemId)->increment('received_base_qty', $qty);
                }
                $complete = $po->items()->get()->every(fn (PurchaseOrderItem $it) => $it->received_base_qty >= $it->base_qty);
                $po->update(['status' => $complete ? PurchaseOrder::RECEIVED : PurchaseOrder::PARTIAL]);
            }

            return $receipt;
        });
    }

    private function fail(string $field, string $message): never
    {
        throw ValidationException::withMessages([$field => $message]);
    }
}
