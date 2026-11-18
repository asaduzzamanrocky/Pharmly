<?php

namespace App\Services;

use App\Models\CashShift;
use App\Models\Customer;
use App\Models\CustomerDue;
use App\Models\Payment;
use App\Models\Sale;
use App\Models\User;
use App\Support\Money;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Customer credit (baki khata). A sale can leave part of the bill "on account" (payment method `due`);
 * the customer then pays it off in parts. The balance is always calculated from the ledger, never stored.
 * A negative balance means the shop owes the customer (goods were returned after they had paid part).
 */
class CustomerDueService
{
    /** Called by the POS inside the sale's transaction. */
    public function charge(Sale $sale, int $paisa, User $user): void
    {
        CustomerDue::create([
            'customer_id' => $sale->customer_id, 'sale_id' => $sale->id, 'type' => CustomerDue::CHARGE,
            'amount' => Money::fromPaisa($paisa), 'note' => $sale->invoice_no, 'user_id' => $user->id,
        ]);
    }

    /** Called by a sales return for the part of the refund that was on account: it lowers the balance. */
    public function credit(Sale $sale, int $paisa, User $user, string $note): void
    {
        CustomerDue::create([
            'customer_id' => $sale->customer_id, 'sale_id' => $sale->id, 'type' => CustomerDue::CREDIT,
            'amount' => Money::fromPaisa($paisa), 'note' => $note, 'user_id' => $user->id,
        ]);
    }

    public function balance(int $customerId): int
    {
        $sums = CustomerDue::where('customer_id', $customerId)->selectRaw('type, SUM(amount) AS s')->groupBy('type')->pluck('s', 'type');

        return $this->paisa($sums[CustomerDue::CHARGE] ?? 0) - $this->paisa($sums[CustomerDue::PAYMENT] ?? 0) - $this->paisa($sums[CustomerDue::CREDIT] ?? 0);
    }

    /**
     * One row per customer with a balance or any activity. @return array<int,array<string,mixed>>
     */
    public function dues(?string $search = null, bool $onlyOwed = true): array
    {
        $rows = DB::table('customer_dues')->join('customers', 'customers.id', '=', 'customer_dues.customer_id')
            ->when($search, function ($q, $s) {
                $like = '%'.str_replace(['%', '_', '\\'], '', $s).'%';
                $phone = '%'.str_replace(['%', '_', '\\'], '', Customer::phoneSearchTerm($s)).'%';
                $q->where(fn ($w) => $w->where('customers.name', 'like', $like)->orWhere('customers.phone', 'like', $phone));
            })
            ->selectRaw("customers.id, customers.name, customers.phone,
                SUM(CASE WHEN customer_dues.type = 'charge' THEN customer_dues.amount ELSE 0 END) AS charged,
                SUM(CASE WHEN customer_dues.type = 'payment' THEN customer_dues.amount ELSE 0 END) AS paid,
                SUM(CASE WHEN customer_dues.type = 'credit' THEN customer_dues.amount ELSE 0 END) AS credits,
                MAX(customer_dues.created_at) AS last_activity")
            ->groupBy('customers.id', 'customers.name', 'customers.phone')->get();

        return $rows->map(function ($r) {
            $balance = $this->paisa($r->charged) - $this->paisa($r->paid) - $this->paisa($r->credits);

            return [
                'customer_id' => $r->id, 'name' => $r->name, 'phone' => $r->phone,
                'charged' => Money::fromPaisa($this->paisa($r->charged)), 'paid' => Money::fromPaisa($this->paisa($r->paid)),
                'credits' => Money::fromPaisa($this->paisa($r->credits)), 'balance' => Money::fromPaisa($balance),
                'last_activity' => $r->last_activity, '_b' => $balance,
            ];
        })->filter(fn ($r) => ! $onlyOwed || $r['_b'] > 0)->sortByDesc('_b')->values()
            ->map(fn ($r) => array_diff_key($r, ['_b' => 1]))->all();
    }

    /** @return array<int,array<string,mixed>> oldest first, with a running balance */
    public function ledger(int $customerId): array
    {
        $balance = 0;

        return CustomerDue::where('customer_id', $customerId)->with(['sale:id,invoice_no', 'user:id,name'])->orderBy('id')->get()
            ->map(function (CustomerDue $d) use (&$balance) {
                $cents = Money::toPaisa($d->amount);
                $balance += $d->type === CustomerDue::CHARGE ? $cents : -$cents;

                return [
                    'id' => $d->id, 'at' => $d->created_at->toIso8601String(), 'type' => $d->type,
                    'amount' => $d->amount, 'method' => $d->method, 'reference' => $d->reference, 'note' => $d->note,
                    'invoice_no' => $d->sale?->invoice_no, 'by' => $d->user?->name, 'balance' => Money::fromPaisa($balance),
                ];
            })->all();
    }

    /**
     * The customer pays part (or all) of what they owe. Cash goes into the receiving user's open shift
     * (so the drawer count matches); other methods need a transaction reference that has not been used before.
     */
    public function collect(User $user, Customer $customer, array $data): CustomerDue
    {
        return DB::transaction(function () use ($user, $customer, $data) {
            Customer::whereKey($customer->id)->lockForUpdate()->firstOrFail();   // payments for one customer go one at a time

            $amount = Money::toPaisa($data['amount']);
            $owed = $this->balance($customer->id);
            if ($amount > $owed) {
                $this->fail('amount', 'This is more than the '.Money::fromPaisa(max(0, $owed)).' the customer owes.');
            }

            $method = $data['method'];
            $shift = CashShift::openFor($user);
            if ($method === 'cash' && ! $shift) {
                $this->fail('shift', 'Open a cash register shift to take a cash payment.');
            }

            $reference = trim((string) ($data['reference'] ?? ''));
            $key = null;
            if ($method !== 'cash') {
                if ($reference === '') {
                    $this->fail('reference', "A transaction reference is required for $method.");
                }
                $key = mb_strtolower($reference);      // same normalisation as payments.reference_key
                $used = Payment::where('method', $method)->where('reference_key', $key)->exists()
                    || CustomerDue::where('method', $method)->where('reference_key', $key)->exists();
                if ($used) {
                    $this->fail('reference', 'This transaction reference has already been used.');
                }
            }

            $due = CustomerDue::create([
                'customer_id' => $customer->id, 'type' => CustomerDue::PAYMENT, 'amount' => Money::fromPaisa($amount),
                'method' => $method, 'reference' => $reference !== '' ? $reference : null, 'reference_key' => $key,
                'note' => $data['note'] ?? null, 'user_id' => $user->id, 'cash_shift_id' => $shift?->id,
            ]);
            app(AuditLogger::class)->record('customer.payment', $user, $due, 'Customer paid part of their dues', ['customer_id' => $customer->id, 'amount' => $due->amount, 'method' => $method]);

            return $due;
        });
    }

    private function paisa(mixed $amount): int
    {
        return (int) round(((float) $amount) * 100);
    }

    private function fail(string $field, string $message): never
    {
        throw ValidationException::withMessages([$field => $message]);
    }
}
