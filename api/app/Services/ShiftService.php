<?php

namespace App\Services;

use App\Models\CashShift;
use App\Models\User;
use App\Support\Money;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/** Cash register shifts: a cashier opens one with opening cash, sells, then closes and counts the drawer. */
class ShiftService
{
    public function open(User $user, string|int|float $openingCash): CashShift
    {
        if (CashShift::openFor($user)) {
            $this->fail('shift', 'You already have an open shift. Close it before opening another.');
        }

        try {
            return CashShift::create([
                'user_id' => $user->id,
                'open_user_id' => $user->id,
                'status' => 'open',
                'opened_at' => now(),
                'opening_cash' => Money::fromPaisa(Money::toPaisa($openingCash)),
            ]);
        } catch (UniqueConstraintViolationException) {
            $this->fail('shift', 'You already have an open shift. Close it before opening another.');
        }
    }

    /**
     * The shift a cash payment (to a supplier, or an expense) should be counted in: the payer's open shift, but only when the owner
     * switched cash_paid_affects_shift on and the payment is in CASH. Card, bKash, Nagad and bank payments never touch the drawer.
     */
    public function shiftForCashOut(User $user, string $method): ?int
    {
        if ($method !== 'cash' || app(BusinessSettings::class)->all()['cash_paid_affects_shift'] !== '1') {
            return null;
        }

        return CashShift::openFor($user)?->id;
    }

    /**
     * Close the shift: save what the system expected in the drawer and what was counted.
     * difference = counted - expected, so a negative number means the drawer is short.
     */
    public function close(CashShift $shift, string|int|float $countedCash, ?string $notes = null): CashShift
    {
        return DB::transaction(function () use ($shift, $countedCash, $notes) {
            // Locked, so a sale being rung up at this moment either lands in this shift or is refused.
            $shift = CashShift::whereKey($shift->id)->lockForUpdate()->firstOrFail();

            if (! $shift->isOpen()) {
                $this->fail('shift', 'This shift is already closed.');
            }

            $totals = $shift->totals();
            $counted = Money::toPaisa($countedCash);

            $shift->update([
                'status' => 'closed',
                'open_user_id' => null,
                'closed_at' => now(),
                'expected_cash' => Money::fromPaisa($totals['expected_cash']),
                'expected_card' => Money::fromPaisa($totals['methods']['card']['net']),
                'expected_bkash' => Money::fromPaisa($totals['methods']['bkash']['net']),
                'expected_nagad' => Money::fromPaisa($totals['methods']['nagad']['net']),
                'cash_refunds' => Money::fromPaisa($totals['methods']['cash']['refunds']),
                'cash_supplier_payments' => Money::fromPaisa($totals['supplier_cash']),
                'cash_expenses' => Money::fromPaisa($totals['expense_cash']),
                'counted_cash' => Money::fromPaisa($counted),
                'difference' => Money::fromPaisa($counted - $totals['expected_cash']),
                'notes' => $notes,
            ]);

            return $shift;
        });
    }

    /** The shift with its live (open) or final (closed) figures, ready for the API. */
    public function present(CashShift $shift): array
    {
        $shift->loadMissing('user:id,name');
        $t = $shift->totals();

        $methods = [];
        foreach ($t['methods'] as $method => $m) {
            $methods[$method] = [
                'sales' => Money::fromPaisa($m['sales']),
                'refunds' => Money::fromPaisa($m['refunds']),
                'net' => Money::fromPaisa($m['net']),
            ];
        }

        return [
            'id' => $shift->id,
            'user' => $shift->user ? ['id' => $shift->user->id, 'name' => $shift->user->name] : null,
            'status' => $shift->status,
            'opened_at' => $shift->opened_at->toIso8601String(),
            'closed_at' => $shift->closed_at?->toIso8601String(),
            'opening_cash' => $shift->opening_cash,
            'sales_count' => $t['sales_count'],
            'sales_total' => Money::fromPaisa($t['sales_total']),
            'methods' => $methods,
            // Open: worked out now. Closed: the figure saved at closing.
            'expected_cash' => $shift->isOpen() ? Money::fromPaisa($t['expected_cash']) : $shift->expected_cash,
            // Cash paid out of the drawer (only when the setting cash_paid_affects_shift is on): shown as their own lines.
            'cash_supplier_payments' => $shift->isOpen() ? Money::fromPaisa($t['supplier_cash']) : $shift->cash_supplier_payments,
            'cash_expenses' => $shift->isOpen() ? Money::fromPaisa($t['expense_cash']) : $shift->cash_expenses,
            'cash_paid_affects_shift' => app(BusinessSettings::class)->all()['cash_paid_affects_shift'] === '1',
            'counted_cash' => $shift->counted_cash,
            'difference' => $shift->difference,
            'notes' => $shift->notes,
        ];
    }

    private function fail(string $field, string $message): never
    {
        throw ValidationException::withMessages([$field => $message]);
    }
}
