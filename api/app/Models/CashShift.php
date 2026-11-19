<?php

namespace App\Models;

use App\Models\Concerns\BelongsToBranch;
use App\Support\Money;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\DB;

class CashShift extends Model
{
    use BelongsToBranch;

    public const METHODS = ['cash', 'card', 'bkash', 'nagad'];

    protected $fillable = [
        'user_id',
        'open_user_id',
        'status',
        'opened_at',
        'closed_at',
        'opening_cash',
        'expected_cash',
        'expected_card',
        'expected_bkash',
        'expected_nagad',
        'cash_refunds',
        'cash_supplier_payments',
        'cash_expenses',
        'counted_cash',
        'difference',
        'notes',
    ];

    protected $casts = [
        'opened_at' => 'datetime',
        'closed_at' => 'datetime',
        'opening_cash' => 'decimal:2',
        'expected_cash' => 'decimal:2',
        'expected_card' => 'decimal:2',
        'expected_bkash' => 'decimal:2',
        'expected_nagad' => 'decimal:2',
        'cash_refunds' => 'decimal:2',
        'cash_supplier_payments' => 'decimal:2',
        'cash_expenses' => 'decimal:2',
        'counted_cash' => 'decimal:2',
        'difference' => 'decimal:2',
    ];

    public function user()
    {
        return $this->belongsTo(User::class);
    }

    public function sales()
    {
        return $this->hasMany(Sale::class);
    }

    public function isOpen(): bool
    {
        return $this->status === 'open';
    }

    /** The user's open shift, if any. */
    public static function openFor(User $user): ?self
    {
        return static::where('user_id', $user->id)->where('status', 'open')->first();
    }

    /**
     * Takings and refunds of this shift, by payment method, in paisa.
     * Payment rows hold what the till actually received (cash tendered minus change), so
     * cash sales add up to what should be in the drawer.
     *
     * @return array{sales_count:int,sales_total:int,methods:array<string,array{sales:int,refunds:int,net:int}>,expected_cash:int}
     */
    public function totals(): array
    {
        $sales = DB::table('payments')->join('sales', 'sales.id', '=', 'payments.sale_id')
            ->where('sales.cash_shift_id', $this->id)
            ->selectRaw('payments.method, SUM(payments.amount) AS total')->groupBy('payments.method')->pluck('total', 'method');

        // Part payments of customers' dues taken during this shift count like sales of the same method.
        $duePayments = DB::table('customer_dues')->where('cash_shift_id', $this->id)->where('type', 'payment')
            ->selectRaw('method, SUM(amount) AS total')->groupBy('method')->pluck('total', 'method');

        $refunds = DB::table('sale_return_refunds')->join('sale_returns', 'sale_returns.id', '=', 'sale_return_refunds.sale_return_id')
            ->where('sale_returns.cash_shift_id', $this->id)
            ->selectRaw('sale_return_refunds.method, SUM(sale_return_refunds.amount) AS total')->groupBy('sale_return_refunds.method')->pluck('total', 'method');

        $methods = [];
        foreach (self::METHODS as $method) {
            $in = Money::toPaisa($sales[$method] ?? 0) + Money::toPaisa($duePayments[$method] ?? 0);
            $out = Money::toPaisa($refunds[$method] ?? 0);
            $methods[$method] = ['sales' => $in, 'refunds' => $out, 'net' => $in - $out];
        }

        // Cash paid out of the drawer to suppliers / for expenses during this shift. Only payments made while the setting
        // cash_paid_affects_shift was on carry this shift's id, so with the setting off these are always 0.
        $supplierCash = Money::toPaisa(DB::table('supplier_payments')->where('cash_shift_id', $this->id)->where('method', 'cash')->sum('amount'));
        $expenseCash = Money::toPaisa(DB::table('expenses')->where('cash_shift_id', $this->id)->where('method', 'cash')->sum('amount'));

        return [
            'sales_count' => $this->sales()->count(),
            'sales_total' => (int) array_sum(array_column($methods, 'sales')),
            'methods' => $methods,
            'supplier_cash' => $supplierCash,
            'expense_cash' => $expenseCash,
            'expected_cash' => Money::toPaisa($this->opening_cash) + $methods['cash']['net'] - $supplierCash - $expenseCash,
        ];
    }
}
