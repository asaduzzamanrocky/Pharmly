<?php

namespace App\Services;

use App\Models\CashShift;
use App\Models\ControlledDrugRegister;
use App\Models\Doctor;
use App\Models\Medicine;
use App\Models\Payment;
use App\Models\Sale;
use App\Models\SaleItem;
use App\Models\User;
use App\Support\Money;
use App\Support\Vat;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class SaleService
{
    public function __construct(private StockService $stock, private BusinessSettings $settings, private CustomerDueService $dues) {}

    /**
     * Complete a POS sale. Each cart line is sold as unit / strip / box, converted
     * to the smallest unit, and taken from batches earliest-expiry-first.
     * Everything happens in one transaction: either the whole sale is saved or nothing.
     *
     * @param  array{items:array,payments:array,discount?:mixed,customer_id?:?int}  $data
     */
    public function create(User $user, array $data): Sale
    {
        // Selling on account needs to know whose account it is.
        if (collect($data['payments'])->contains(fn ($p) => $p['method'] === 'due') && empty($data['customer_id'])) {
            $this->fail('payments', 'Select a customer to sell on account (due).');
        }

        return DB::transaction(function () use ($user, $data) {
            // A sale on account is checked against the customer's credit limit (only when an Admin switched limits on).
            $dueAmount = (int) collect($data['payments'])->where('method', 'due')->sum(fn ($p) => Money::toPaisa($p['amount']));
            $creditOverride = $dueAmount > 0 && ! empty($data['customer_id'])
                ? app(CreditLimit::class)->check($user, (int) $data['customer_id'], $dueAmount, $data['credit_override_reason'] ?? null)
                : null;

            // Takings are counted per shift, so a sale needs the seller's open shift (locked while we sell).
            $shift = CashShift::where('user_id', $user->id)->where('status', 'open')->lockForUpdate()->first();
            if (! $shift) {
                $this->fail('shift', 'Open a cash register shift before selling.');
            }

            // VAT mode is remembered on the sale: prices include VAT (default) or VAT is added on top.
            $includeVat = $this->settings->pricesIncludeVat();

            $sale = Sale::create([
                'prices_include_vat' => $includeVat,
                'user_id' => $user->id,
                'cash_shift_id' => $shift->id,
                'customer_id' => $data['customer_id'] ?? null,
                'status' => 'completed',
            ]);

            $subtotal = 0;
            $taxTotal = 0;
            $controlled = null;
            $rows = [];   // every sale_items row with what the customer pays for it before any bill discount

            foreach ($data['items'] as $index => $line) {
                $medicine = Medicine::find($line['medicine_id']);
                $field = "items.$index";

                if (! $medicine->is_active) {
                    $this->fail("$field.medicine_id", "{$medicine->name} is not active.");
                }

                // Controlled = the medicine's own flag OR its generic on the controlled list (the same rule as the online store).
                $isControlled = app(ControlledList::class)->isControlledMedicine($medicine);
                $this->guardRestricted($user, $medicine, $line, $field, $isControlled);

                if ($isControlled) {
                    $controlled ??= $this->controlledDetails($data);
                }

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
                    // line_total is the amount before VAT, tax_amount the VAT; together they are what the customer pays.
                    ['net' => $lineTotal, 'tax' => $tax] = Vat::line($unitPrice, $allocation['qty'], $medicine->tax_rate, $includeVat);

                    $item = SaleItem::create([
                        'sale_id' => $sale->id,
                        'line_no' => $index + 1,
                        'medicine_id' => $medicine->id,
                        'batch_id' => $allocation['batch']->id,
                        'sale_unit' => $line['sale_unit'],
                        'unit_size' => $size,
                        'base_qty' => $allocation['qty'],
                        'unit_price' => Money::fromPaisa($unitPrice),
                        'tax_amount' => Money::fromPaisa($tax),
                        'tax_rate' => $medicine->tax_rate,
                        'line_total' => Money::fromPaisa($lineTotal),
                    ]);

                    $this->stock->issueForSale($allocation['batch'], $allocation['qty'], $sale, $user);

                    // One register row for every batch a controlled medicine was taken from.
                    if ($isControlled) {
                        ControlledDrugRegister::create([
                            'sale_id' => $sale->id,
                            'sale_item_id' => $item->id,
                            'medicine_id' => $medicine->id,
                            'batch_id' => $allocation['batch']->id,
                            'quantity' => $allocation['qty'],
                            'patient_name' => $controlled['patient_name'],
                            'patient_phone' => $controlled['patient_phone'],
                            'customer_id' => $sale->customer_id,
                            'doctor_id' => $controlled['doctor']->id,
                            'doctor_name' => $controlled['doctor']->name,
                            'doctor_registration_no' => $controlled['doctor']->registration_no,
                            'pharmacist_id' => $user->id,
                            'dispensed_at' => now(),
                        ]);
                    }

                    $subtotal += $lineTotal;
                    $taxTotal += $tax;
                    $rows[] = ['item' => $item, 'gross' => $lineTotal + $tax, 'rate' => (float) $medicine->tax_rate];
                }
            }

            $gross = $subtotal + $taxTotal;
            $percent = isset($data['discount_percent']) && $data['discount_percent'] !== '' ? (float) $data['discount_percent'] : null;
            $discount = $percent !== null ? (int) round($gross * $percent / 100) : Money::toPaisa($data['discount'] ?? 0);
            if ($discount > $gross) {
                $this->fail('discount', 'Discount cannot be more than the bill total.');
            }

            // Above the shop's maximum percentage only a Manager or Admin may give a discount.
            $overrideBy = null;
            $maxPercent = (float) $this->settings->all()['max_discount_percent'];
            if ($discount > (int) round($gross * $maxPercent / 100)) {
                if (! $user->hasAnyRole(['Admin', 'Manager'])) {
                    $this->fail('discount', "A discount of more than {$maxPercent}% needs a Manager or Admin.");
                }
                $overrideBy = $user->id;
            }

            // The discount lowers what is taxed: share it over the rows and work the VAT out again.
            if ($discount > 0) {
                [$subtotal, $taxTotal] = $this->applyDiscount($rows, $discount);
            }

            $total = $gross - $discount;
            [$rows, $tendered] = $this->settlePayments($data['payments'], $total);

            $sale->update([
                'invoice_no' => sprintf('INV-%s-%06d', now('Asia/Dhaka')->format('Ymd'), $sale->id),
                'subtotal' => Money::fromPaisa($subtotal),
                'tax_total' => Money::fromPaisa($taxTotal),
                'discount' => Money::fromPaisa($discount),
                'discount_percent' => $percent,
                'discount_override_by' => $overrideBy,
                'total' => Money::fromPaisa($total),
                'amount_paid' => Money::fromPaisa($tendered),
                'change_given' => Money::fromPaisa($tendered - $total),
            ]);

            if ($controlled !== null) {
                app(AuditLogger::class)->record('controlled.dispensed', $user, $sale, "Controlled medicine sold on {$sale->invoice_no}", ['patient' => $controlled['patient_name'], 'doctor_reg_no' => $controlled['doctor']->registration_no]);
            }
            if ($overrideBy !== null) {
                app(AuditLogger::class)->record('sale.discount_override', $user, $sale, "Discount above the shop limit on {$sale->invoice_no}", ['discount' => Money::fromPaisa($discount), 'max_percent' => $maxPercent]);
            }

            if ($creditOverride !== null) {
                app(AuditLogger::class)->record('sale.credit_override', $user, $sale, "Credit limit overridden on {$sale->invoice_no}", [
                    'customer_id' => $creditOverride['customer_id'], 'amount' => Money::fromPaisa($creditOverride['amount']),
                    'limit' => Money::fromPaisa($creditOverride['limit']), 'owed_before' => Money::fromPaisa($creditOverride['owed']), 'reason' => $creditOverride['reason'],
                ]);
            }

            foreach ($rows as $i => $row) {
                if ($row['method'] === 'due') {
                    $this->dues->charge($sale, $row['amount'], $user);
                }

                try {
                    Payment::create([
                        'sale_id' => $sale->id,
                        'method' => $row['method'],
                        'amount' => Money::fromPaisa($row['amount']),
                        'reference' => $row['reference'],
                        'reference_key' => ! in_array($row['method'], ['cash', 'due'], true) ? $this->referenceKey($row['reference']) : null,
                    ]);
                } catch (UniqueConstraintViolationException) {
                    // Two sales tried to use the same transaction ID at the same moment.
                    $this->fail('payments', $this->usedMessage($row['method']));
                }
            }

            return $sale->load(['items.medicine', 'items.batch', 'payments', 'customer', 'user:id,name']);
        });
    }

    /**
     * Spread a bill discount over the sale_items rows in proportion to what each costs (largest remainder,
     * so the shares add up to the discount to the paisa), then give each row its VAT again from the
     * discounted amount. net + VAT of all rows is then exactly the total the customer pays.
     *
     * @param  array<int,array{item:SaleItem,gross:int,rate:float}>  $rows
     * @return array{0:int,1:int} new subtotal (before VAT) and VAT total
     */
    private function applyDiscount(array $rows, int $discount): array
    {
        $gross = array_sum(array_column($rows, 'gross'));
        $shares = [];
        $remainders = [];
        foreach ($rows as $i => $r) {
            $exact = $discount * $r['gross'] / $gross;
            $shares[$i] = (int) floor($exact);
            $remainders[$i] = $exact - $shares[$i];
        }
        arsort($remainders);
        $left = $discount - array_sum($shares);
        foreach (array_keys($remainders) as $i) {
            if ($left-- <= 0) {
                break;
            }
            $shares[$i]++;
        }

        $subtotal = 0;
        $taxTotal = 0;
        foreach ($rows as $i => $r) {
            $after = $r['gross'] - $shares[$i];
            $tax = (int) round($after * $r['rate'] / (100 + $r['rate']));
            $r['item']->update(['line_total' => Money::fromPaisa($after - $tax), 'tax_amount' => Money::fromPaisa($tax)]);
            $subtotal += $after - $tax;
            $taxTotal += $tax;
        }

        return [$subtotal, $taxTotal];
    }

    /**
     * Check the (possibly split) payment and work out what each payment covers.
     *
     * - card, bKash and Nagad need a reference (transaction ID / approval code);
     * - they can never be more than the bill: only cash can be overpaid, because
     *   only cash can be handed back as change;
     * - together the payments must cover the total.
     *
     * Payment rows store what the sale actually received, so their sum equals the
     * sale total (cash tendered minus the change given back). `amount_paid` on the
     * sale keeps the full amount tendered.
     *
     * @return array{0:array<int,array{method:string,amount:int,reference:?string}>,1:int} rows and total tendered
     */
    private function settlePayments(array $payments, int $total): array
    {
        $tendered = 0;
        $nonCash = 0;
        $seen = [];

        foreach ($payments as $i => $payment) {
            $amount = Money::toPaisa($payment['amount']);
            $tendered += $amount;

            if ($payment['method'] === 'due') {
                $nonCash += $amount;      // on account: nothing is received now, and it cannot be more than the bill

                continue;
            }

            if ($payment['method'] !== 'cash') {
                $nonCash += $amount;

                if (trim((string) ($payment['reference'] ?? '')) === '') {
                    $this->fail("payments.$i.reference", 'A transaction reference is required for '.$payment['method'].'.');
                }

                // A bKash / Nagad transaction ID or card approval code belongs to one payment only.
                $key = $payment['method'].'|'.$this->referenceKey($payment['reference']);
                if (isset($seen[$key])) {
                    $this->fail("payments.$i.reference", 'The same reference is used twice in this sale.');
                }
                $seen[$key] = true;

                if (Payment::where('method', $payment['method'])->where('reference_key', $this->referenceKey($payment['reference']))->exists()) {
                    $this->fail("payments.$i.reference", $this->usedMessage($payment['method']));
                }
            }
        }

        if ($nonCash > $total) {
            $this->fail('payments', 'Card, bKash, Nagad and due amounts cannot be more than the bill. Only cash can give change.');
        }

        if ($tendered < $total) {
            $this->fail('payments', 'Payments do not cover the total.');
        }

        $cashToApply = $total - $nonCash;
        $rows = [];

        foreach ($payments as $payment) {
            $amount = Money::toPaisa($payment['amount']);

            if ($payment['method'] === 'cash') {
                $amount = min($amount, $cashToApply);
                $cashToApply -= $amount;
            }

            if ($amount > 0) {
                $reference = trim((string) ($payment['reference'] ?? ''));
                $rows[] = ['method' => $payment['method'], 'amount' => $amount, 'reference' => $reference !== '' ? $reference : null];
            }
        }

        return [$rows, $tendered];
    }

    /**
     * A controlled medicine needs the patient and the prescribing doctor on record.
     *
     * @return array{patient_name:string,patient_phone:string,doctor:Doctor}
     */
    private function controlledDetails(array $data): array
    {
        $details = $data['controlled'] ?? [];

        $missing = [];
        foreach (['patient_name' => 'Patient name', 'patient_phone' => 'Patient phone', 'doctor_id' => 'Doctor'] as $key => $label) {
            if (trim((string) ($details[$key] ?? '')) === '') {
                $missing["controlled.$key"] = "$label is required for a controlled medicine.";
            }
        }
        if ($missing) {
            throw ValidationException::withMessages($missing);
        }

        $doctor = Doctor::find($details['doctor_id']);
        if (! $doctor || trim($doctor->registration_no) === '') {
            $this->fail('controlled.doctor_id', 'The doctor must have a registration number.');
        }

        return [
            'patient_name' => trim($details['patient_name']),
            'patient_phone' => $details['patient_phone'],
            'doctor' => $doctor,
        ];
    }

    private function referenceKey(?string $reference): string
    {
        return mb_strtolower(trim((string) $reference));
    }

    private function usedMessage(string $method): string
    {
        $label = ['card' => 'card', 'bkash' => 'bKash', 'nagad' => 'Nagad'][$method] ?? $method;

        return "This {$label} reference has already been used on another sale. Check the transaction ID.";
    }

    /** Prescription-only and controlled medicines need a pharmacist's confirmation. */
    private function guardRestricted(User $user, Medicine $medicine, array $line, string $field, bool $controlled): void
    {
        if (! $medicine->requires_prescription && ! $controlled) {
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
