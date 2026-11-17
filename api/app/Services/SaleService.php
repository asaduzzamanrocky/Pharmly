<?php

namespace App\Services;

use App\Models\Medicine;
use App\Models\Payment;
use App\Models\Sale;
use App\Models\SaleItem;
use App\Models\User;
use App\Support\Money;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class SaleService
{
    public function __construct(private StockService $stock) {}

    /**
     * Complete a POS sale. Each cart line is sold as unit / strip / box, converted
     * to the smallest unit, and taken from batches earliest-expiry-first.
     * Everything happens in one transaction: either the whole sale is saved or nothing.
     *
     * @param  array{items:array,payment_method:string,amount_paid:mixed,discount?:mixed}  $data
     */
    public function create(User $user, array $data): Sale
    {
        return DB::transaction(function () use ($user, $data) {
            $sale = Sale::create(['user_id' => $user->id, 'status' => 'completed']);

            $subtotal = 0;
            $taxTotal = 0;

            foreach ($data['items'] as $index => $line) {
                $medicine = Medicine::find($line['medicine_id']);
                $field = "items.$index";

                if (! $medicine->is_active) {
                    $this->fail("$field.medicine_id", "{$medicine->name} is not active.");
                }

                $this->guardRestricted($user, $medicine, $line, $field);

                $size = $medicine->saleUnitSizes()[$line['sale_unit']] ?? null;
                if ($size === null) {
                    $this->fail("$field.sale_unit", "{$medicine->name} cannot be sold by {$line['sale_unit']}.");
                }

                $baseQty = $size * (int) $line['quantity'];
                $allocations = $this->stock->allocateFefo($medicine->id, $baseQty);
                if (! $allocations) {
                    $this->fail("$field.quantity", "Not enough unexpired stock for {$medicine->name}.");
                }

                $unitPrice = Money::toPaisa($medicine->selling_price);

                foreach ($allocations as $allocation) {
                    $lineTotal = $unitPrice * $allocation['qty'];
                    $tax = (int) round($lineTotal * (float) $medicine->tax_rate / 100);

                    SaleItem::create([
                        'sale_id' => $sale->id,
                        'line_no' => $index + 1,
                        'medicine_id' => $medicine->id,
                        'batch_id' => $allocation['batch']->id,
                        'sale_unit' => $line['sale_unit'],
                        'unit_size' => $size,
                        'base_qty' => $allocation['qty'],
                        'unit_price' => Money::fromPaisa($unitPrice),
                        'tax_amount' => Money::fromPaisa($tax),
                        'line_total' => Money::fromPaisa($lineTotal),
                    ]);

                    $this->stock->issueForSale($allocation['batch'], $allocation['qty'], $sale, $user);

                    $subtotal += $lineTotal;
                    $taxTotal += $tax;
                }
            }

            $discount = Money::toPaisa($data['discount'] ?? 0);
            $gross = $subtotal + $taxTotal;
            if ($discount > $gross) {
                $this->fail('discount', 'Discount cannot be more than the bill total.');
            }

            $total = $gross - $discount;
            $paid = Money::toPaisa($data['amount_paid']);
            if ($paid < $total) {
                $this->fail('amount_paid', 'Amount paid is less than the total.');
            }

            $sale->update([
                'invoice_no' => sprintf('INV-%s-%06d', now('Asia/Dhaka')->format('Ymd'), $sale->id),
                'subtotal' => Money::fromPaisa($subtotal),
                'tax_total' => Money::fromPaisa($taxTotal),
                'discount' => Money::fromPaisa($discount),
                'total' => Money::fromPaisa($total),
                'amount_paid' => Money::fromPaisa($paid),
                'change_given' => Money::fromPaisa($paid - $total),
            ]);

            Payment::create([
                'sale_id' => $sale->id,
                'method' => $data['payment_method'],
                'amount' => Money::fromPaisa($total),
            ]);

            return $sale->load(['items.medicine', 'items.batch', 'payments']);
        });
    }

    /** Prescription-only and controlled medicines need a pharmacist's confirmation. */
    private function guardRestricted(User $user, Medicine $medicine, array $line, string $field): void
    {
        if (! $medicine->requires_prescription && ! $medicine->is_controlled) {
            return;
        }

        if (! $user->hasAnyRole(['Admin', 'Manager', 'Pharmacist'])) {
            $this->fail("$field.medicine_id", "{$medicine->name} needs a pharmacist to sell it.");
        }

        if (empty($line['pharmacist_confirmed'])) {
            $this->fail("$field.pharmacist_confirmed", "Pharmacist must confirm the prescription for {$medicine->name}.");
        }
    }

    private function fail(string $field, string $message): never
    {
        throw ValidationException::withMessages([$field => $message]);
    }
}
