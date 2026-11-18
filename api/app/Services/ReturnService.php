<?php

namespace App\Services;

use App\Models\CashShift;
use App\Models\Payment;
use App\Models\Sale;
use App\Models\SaleItem;
use App\Models\SaleReturn;
use App\Models\SaleReturnItem;
use App\Models\SaleReturnRefund;
use App\Models\User;
use App\Support\Money;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Sales returns. Stock goes back into the batch it was sold from (with a "return" stock
 * movement) and the money goes back by the payment method(s) the customer originally used.
 * A customer can never get back more than they bought or more than they paid.
 */
class ReturnService
{
    public function __construct(private StockService $stock) {}

    /**
     * @param  array{items:array<int,array{line_no:int,unit:string,quantity:int}>,reason?:?string}  $data
     */
    public function create(User $user, Sale $sale, array $data): SaleReturn
    {
        return DB::transaction(function () use ($user, $sale, $data) {
            // Lock the sale so two returns on the same sale cannot both pass the limit check.
            $sale = Sale::whereKey($sale->id)->lockForUpdate()->firstOrFail();

            $lines = SaleItem::with('medicine')->where('sale_id', $sale->id)
                ->orderBy('line_no')->orderBy('id')->lockForUpdate()->get()->groupBy('line_no');

            $return = SaleReturn::create(['sale_id' => $sale->id, 'user_id' => $user->id, 'reason' => $data['reason'] ?? null]);

            $gross = Money::toPaisa($sale->subtotal) + Money::toPaisa($sale->tax_total);
            $total = Money::toPaisa($sale->total);
            $rowAmounts = [];                 // SaleReturnItem id => paisa

            foreach ($data['items'] as $i => $request) {
                $rows = $lines[$request['line_no']] ?? $this->fail("items.$i.line_no", 'That line is not part of this sale.');
                $first = $rows->first();

                // Pack sizes as sold; other units use the medicine's current pack sizes.
                $sizes = $first->medicine->saleUnitSizes();
                $sizes[$first->sale_unit] = $first->unit_size;
                $size = $sizes[$request['unit']] ?? $this->fail("items.$i.unit", "{$first->medicine->name} is not sold by {$request['unit']}.");

                $baseQty = $size * (int) $request['quantity'];
                $remaining = $rows->sum(fn (SaleItem $r) => $r->base_qty - $r->returned_qty);
                if ($baseQty > $remaining) {
                    $this->fail("items.$i.quantity", "Cannot return more than was sold: only {$remaining} of {$first->medicine->name} (smallest unit) can still be returned.");
                }

                // Take it back from the last batch sold first, each into its own batch.
                $left = $baseQty;
                foreach ($rows->reverse() as $row) {
                    $available = $row->base_qty - $row->returned_qty;
                    if ($available <= 0 || $left <= 0) {
                        continue;
                    }
                    $take = min($left, $available);

                    // line_total (before VAT) + tax_amount is what was paid for the row, whichever VAT mode applied.
                    $rowGross = (int) round((Money::toPaisa($row->line_total) + Money::toPaisa($row->tax_amount)) * $take / $row->base_qty);
                    $refund = $gross > 0 ? (int) round($rowGross * $total / $gross) : 0;   // shares the bill's discount

                    $this->stock->returnToBatch($row->batch()->lockForUpdate()->first(), $take, $return, $user, 'Sales return');
                    $row->increment('returned_qty', $take);

                    $item = SaleReturnItem::create([
                        'sale_return_id' => $return->id,
                        'sale_item_id' => $row->id,
                        'medicine_id' => $row->medicine_id,
                        'batch_id' => $row->batch_id,
                        'base_qty' => $take,
                        'refund_amount' => Money::fromPaisa($refund),
                    ]);
                    $rowAmounts[$item->id] = $refund;
                    $left -= $take;
                }
            }

            // How much can still be refunded on this sale, and has everything now come back?
            $refundedBefore = (int) round(SaleReturnRefund::whereIn('payment_id', $sale->payments()->select('id'))->sum('amount') * 100);
            $refundable = $total - $refundedBefore;
            $everythingReturned = ! SaleItem::where('sale_id', $sale->id)->whereColumn('returned_qty', '<', 'base_qty')->exists();

            $refundTotal = min(array_sum($rowAmounts), $refundable);
            if ($everythingReturned) {
                $refundTotal = $refundable;   // absorbs paisa rounding, so the customer gets back exactly what they paid
            }

            // Keep the per-row amounts adding up to the refund.
            $diff = $refundTotal - array_sum($rowAmounts);
            if ($diff !== 0 && $rowAmounts) {
                $lastId = array_key_last($rowAmounts);
                $rowAmounts[$lastId] = max(0, $rowAmounts[$lastId] + $diff);
            }
            foreach ($rowAmounts as $id => $amount) {
                SaleReturnItem::whereKey($id)->update(['refund_amount' => Money::fromPaisa($amount)]);
            }

            $shares = $this->splitAcrossPayments($sale, $refundTotal);

            // Cash goes out of a drawer: the refunding user's own open shift, or else the shift the
            // sale was rung up in if it is still open. Card / bKash / Nagad refunds do not need one.
            $shift = CashShift::openFor($user)
                ?? ($sale->cash_shift_id ? CashShift::where('id', $sale->cash_shift_id)->where('status', 'open')->first() : null);
            $paysCash = collect($shares)->contains(fn ($s) => $s[0] === 'cash');
            if ($paysCash && ! $shift) {
                $this->fail('shift', 'Open a cash register shift to pay a cash refund.');
            }
            $return->update(['cash_shift_id' => $shift?->id]);

            foreach ($shares as $paymentId => [$method, $amount]) {
                // The part that was on account is not paid out: it is taken off what the customer owes.
                if ($method === 'due') {
                    app(CustomerDueService::class)->credit($sale, $amount, $user, "Return {$sale->invoice_no}");
                }

                SaleReturnRefund::create([
                    'sale_return_id' => $return->id,
                    'payment_id' => $paymentId,
                    'method' => $method,
                    'amount' => Money::fromPaisa($amount),
                ]);
            }

            $return->update(['refund_total' => Money::fromPaisa($refundTotal)]);
            $sale->update(['status' => $everythingReturned ? 'returned' : 'partially_returned']);

            app(AuditLogger::class)->record('sale.returned', $user, $sale, "Return on {$sale->invoice_no}", ['refund_total' => Money::fromPaisa($refundTotal), 'reason' => $return->reason]);

            return $return->load(['items.medicine', 'items.batch', 'refunds', 'user']);
        });
    }

    /**
     * Share the refund over the original payments in proportion to what each paid,
     * never giving back more than a payment still holds.
     *
     * @return array<int,array{0:string,1:int}> payment id => [method, paisa]
     */
    private function splitAcrossPayments(Sale $sale, int $refund): array
    {
        if ($refund <= 0) {
            return [];
        }

        $payments = Payment::where('sale_id', $sale->id)->orderBy('id')->get();
        $refunded = SaleReturnRefund::whereIn('payment_id', $payments->pluck('id'))
            ->selectRaw('payment_id, SUM(amount) AS paid_back')->groupBy('payment_id')->pluck('paid_back', 'payment_id');

        $paid = $payments->map(fn (Payment $p) => Money::toPaisa($p->amount));
        $room = $payments->map(fn (Payment $p, $i) => $paid[$i] - Money::toPaisa($refunded[$p->id] ?? 0));
        $sumPaid = max(1, $paid->sum());

        $share = [];
        foreach ($payments as $i => $p) {
            $share[$i] = min($room[$i], (int) round($refund * $paid[$i] / $sumPaid));
        }

        // Rounding can leave a few paisa over or under: settle it where there is room.
        $diff = $refund - array_sum($share);
        foreach ($payments as $i => $p) {
            if ($diff > 0) {
                $add = min($diff, $room[$i] - $share[$i]);
                $share[$i] += $add;
                $diff -= $add;
            } elseif ($diff < 0) {
                $cut = min(-$diff, $share[$i]);
                $share[$i] -= $cut;
                $diff += $cut;
            }
        }

        $out = [];
        foreach ($payments as $i => $p) {
            if ($share[$i] > 0) {
                $out[$p->id] = [$p->method, $share[$i]];
            }
        }

        return $out;
    }

    private function fail(string $field, string $message): never
    {
        throw ValidationException::withMessages([$field => $message]);
    }
}
