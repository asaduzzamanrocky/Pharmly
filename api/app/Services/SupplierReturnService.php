<?php

namespace App\Services;

use App\Models\Batch;
use App\Models\GoodsReceiptItem;
use App\Models\Medicine;
use App\Models\StockMovement;
use App\Models\SupplierReturn;
use App\Models\User;
use App\Support\Money;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Sending stock back to a supplier from one batch. The stock leaves through a `supplier_return` movement
 * (never edited directly) and the credit is deducted from what is owed to that supplier.
 */
class SupplierReturnService
{
    /**
     * @param  array{supplier_id:int,batch_id:int,purchase_unit:string,quantity:int,reason:string,credit_amount?:mixed}  $data
     */
    public function create(User $user, array $data): SupplierReturn
    {
        return DB::transaction(function () use ($user, $data) {
            $batch = Batch::whereKey($data['batch_id'])->lockForUpdate()->firstOrFail();
            $medicine = Medicine::findOrFail($batch->medicine_id);

            $size = $medicine->saleUnitSizes()[$data['purchase_unit']] ?? null;
            if ($size === null) {
                $this->fail('purchase_unit', "{$medicine->name} is not packed by the {$data['purchase_unit']}.");
            }

            // A batch that came from a delivery can only go back to the supplier who delivered it.
            $deliveredBy = GoodsReceiptItem::where('batch_id', $batch->id)->join('goods_receipts', 'goods_receipts.id', '=', 'goods_receipt_items.goods_receipt_id')->value('goods_receipts.supplier_id');
            if ($deliveredBy && (int) $deliveredBy !== (int) $data['supplier_id']) {
                $this->fail('supplier_id', 'This batch was delivered by a different supplier.');
            }

            $baseQty = $size * (int) $data['quantity'];
            if ($baseQty > $batch->qty_available) {
                $this->fail('quantity', "Only {$batch->qty_available} are left in this batch (in the smallest unit).");
            }

            $unitCost = (string) $batch->getRawOriginal('purchase_price');
            $credit = isset($data['credit_amount']) && $data['credit_amount'] !== ''
                ? Money::toPaisa($data['credit_amount'])
                : (int) round((float) $unitCost * $baseQty * 100);

            $return = SupplierReturn::create([
                'return_no' => 'TMP-'.bin2hex(random_bytes(8)),
                'supplier_id' => $data['supplier_id'],
                'batch_id' => $batch->id,
                'medicine_id' => $medicine->id,
                'base_qty' => $baseQty,
                'unit_cost' => $unitCost,
                'credit_amount' => Money::fromPaisa($credit),
                'reason' => $data['reason'],
                'user_id' => $user->id,
                'returned_at' => now(),
            ]);
            $return->update(['return_no' => sprintf('SR-%s-%06d', now(config('app.shop_timezone'))->format('Ymd'), $return->id)]);

            $batch->decrement('qty_available', $baseQty);
            StockMovement::create([
                'medicine_id' => $medicine->id,
                'batch_id' => $batch->id,
                'type' => StockMovement::SUPPLIER_RETURN,
                'quantity' => -$baseQty,
                'user_id' => $user->id,
                'reason' => 'Returned to supplier: '.$data['reason'],
                'reference_type' => $return->getMorphClass(),
                'reference_id' => $return->getKey(),
            ]);

            app(AuditLogger::class)->record('supplier.return', $user, $return, "Stock returned to a supplier ({$return->return_no})", ['batch' => $batch->batch_no, 'quantity' => $baseQty, 'credit' => $return->credit_amount, 'reason' => $data['reason']]);

            return $return;
        });
    }

    private function fail(string $field, string $message): never
    {
        throw ValidationException::withMessages([$field => $message]);
    }
}
