<?php

namespace App\Services;

use App\Models\GoodsReceipt;
use App\Models\Supplier;
use App\Models\SupplierPayment;
use App\Models\SupplierReturn;
use App\Models\User;
use App\Support\Money;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * What the shop owes each supplier. Never stored: it is always
 * goods received - credit for returned stock - payments made.
 */
class SupplierLedger
{
    /** @return array{purchased:int,credits:int,paid:int,balance:int} in paisa */
    public function totals(int $supplierId): array
    {
        $purchased = $this->paisa(GoodsReceipt::where('supplier_id', $supplierId)->sum('total'));
        $credits = $this->paisa(SupplierReturn::where('supplier_id', $supplierId)->sum('credit_amount'));
        $paid = $this->paisa(SupplierPayment::where('supplier_id', $supplierId)->sum('amount'));

        return ['purchased' => $purchased, 'credits' => $credits, 'paid' => $paid, 'balance' => $purchased - $credits - $paid];
    }

    /** One row per supplier that has any activity. @return array<int,array<string,mixed>> */
    public function dues(bool $onlyOwed = false): array
    {
        $sums = fn (string $table, string $col) => DB::table($table)->selectRaw("supplier_id, SUM($col) AS s")->groupBy('supplier_id')->pluck('s', 'supplier_id');
        $purchased = $sums('goods_receipts', 'total');
        $credits = $sums('supplier_returns', 'credit_amount');
        $paid = $sums('supplier_payments', 'amount');

        $ids = collect([$purchased, $credits, $paid])->flatMap(fn ($c) => $c->keys())->unique();
        $names = Supplier::whereIn('id', $ids)->pluck('name', 'id');

        return $ids->map(function ($id) use ($purchased, $credits, $paid, $names) {
            $p = $this->paisa($purchased[$id] ?? 0);
            $c = $this->paisa($credits[$id] ?? 0);
            $a = $this->paisa($paid[$id] ?? 0);

            return [
                'supplier_id' => $id, 'supplier' => $names[$id] ?? '?',
                'purchased' => Money::fromPaisa($p), 'credits' => Money::fromPaisa($c), 'paid' => Money::fromPaisa($a),
                'balance' => Money::fromPaisa($p - $c - $a), 'balance_paisa' => $p - $c - $a,
            ];
        })->filter(fn ($r) => ! $onlyOwed || $r['balance_paisa'] > 0)
            ->sortByDesc('balance_paisa')->values()->map(fn ($r) => array_diff_key($r, ['balance_paisa' => 1]))->all();
    }

    /** Everything that changed the balance, oldest first, with a running balance. @return array<int,array<string,mixed>> */
    public function ledger(int $supplierId): array
    {
        $rows = collect();
        foreach (GoodsReceipt::where('supplier_id', $supplierId)->get() as $r) {
            $rows->push(['date' => $r->received_date->toDateString(), 'at' => $r->created_at, 'type' => 'purchase', 'ref' => $r->grn_no, 'note' => $r->supplier_invoice_no ? "Invoice {$r->supplier_invoice_no}" : null, 'delta' => Money::toPaisa($r->total)]);
        }
        foreach (SupplierReturn::where('supplier_id', $supplierId)->get() as $r) {
            $rows->push(['date' => $r->returned_at->setTimezone(config('app.shop_timezone'))->toDateString(), 'at' => $r->created_at, 'type' => 'return', 'ref' => $r->return_no, 'note' => $r->reason, 'delta' => -Money::toPaisa($r->credit_amount)]);
        }
        foreach (SupplierPayment::where('supplier_id', $supplierId)->get() as $p) {
            $rows->push(['date' => $p->paid_date->toDateString(), 'at' => $p->created_at, 'type' => 'payment', 'ref' => strtoupper($p->method).($p->reference ? " {$p->reference}" : ''), 'note' => $p->note, 'delta' => -Money::toPaisa($p->amount)]);
        }

        $balance = 0;

        return $rows->sortBy(fn ($r) => $r['date'].'|'.$r['at'])->values()->map(function ($r) use (&$balance) {
            $balance += $r['delta'];

            return [
                'date' => $r['date'], 'type' => $r['type'], 'ref' => $r['ref'], 'note' => $r['note'],
                'amount' => Money::fromPaisa(abs($r['delta'])), 'balance' => Money::fromPaisa($balance),
            ];
        })->all();
    }

    /** Record a payment. Paying more than is owed is refused (it is nearly always a typing mistake). */
    public function pay(User $user, array $data): SupplierPayment
    {
        return DB::transaction(function () use ($user, $data) {
            Supplier::whereKey($data['supplier_id'])->lockForUpdate()->firstOrFail();   // payments to one supplier go one at a time

            $amount = Money::toPaisa($data['amount']);
            $owed = $this->totals((int) $data['supplier_id'])['balance'];
            if ($amount > $owed) {
                throw ValidationException::withMessages(['amount' => 'This is more than the '.Money::fromPaisa(max(0, $owed)).' owed to this supplier.']);
            }

            $reference = trim((string) ($data['reference'] ?? ''));
            if ($data['method'] !== 'cash' && $reference === '') {
                throw ValidationException::withMessages(['reference' => __('Enter the bank slip or transaction ID.')]);
            }

            $payment = SupplierPayment::create([
                'supplier_id' => $data['supplier_id'],
                'amount' => Money::fromPaisa($amount),
                'method' => $data['method'],
                'reference' => $reference !== '' ? $reference : null,
                'paid_date' => $data['paid_date'],
                'note' => $data['note'] ?? null,
                'user_id' => $user->id,
                'cash_shift_id' => app(ShiftService::class)->shiftForCashOut($user, $data['method']),
            ]);
            app(AuditLogger::class)->record('supplier.payment', $user, $payment, 'Payment to a supplier', ['supplier_id' => $payment->supplier_id, 'amount' => $payment->amount, 'method' => $payment->method]);

            return $payment;
        });
    }

    private function paisa(mixed $amount): int
    {
        return (int) round(((float) $amount) * 100);
    }
}
