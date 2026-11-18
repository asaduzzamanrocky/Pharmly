<?php

namespace App\Services\Reports;

use App\Models\Batch;
use App\Services\BusinessSettings;
use App\Services\CustomerDueService;
use App\Services\SupplierLedger;
use App\Support\Money;
use Carbon\Carbon;
use Illuminate\Support\Facades\DB;

/**
 * Every report as plain data: title, filters, columns, rows, an optional totals row. The same data feeds the
 * admin page (JSON), the Excel file and the PDF. Dates are the shop's calendar days (Asia/Dhaka); money is
 * summed in paisa. VAT figures come from the amounts stored on each sale / order (never recalculated), so they
 * stay right whatever the VAT setting is today.
 */
class ReportService
{
    /** id => title. Order is the order of the admin menu. */
    public const REPORTS = [
        'sales' => 'Sales',
        'purchases' => 'Purchases',
        'stock-value' => 'Stock value',
        'expiry' => 'Expiry',
        'profit-loss' => 'Profit and loss',
        'vat' => 'VAT',
        'controlled-register' => 'Controlled drug register',
        'customer-dues' => 'Customer dues',
        'supplier-dues' => 'Supplier dues',
    ];

    /** Reports a Pharmacist may open besides Admin and Manager (stock and compliance, no money results). */
    public const PHARMACIST = ['stock-value', 'expiry', 'controlled-register'];

    public function __construct(
        private BusinessSettings $settings,
        private CustomerDueService $customerDues,
        private SupplierLedger $supplierLedger,
    ) {}

    /** @param array<string,mixed> $p validated filters (from, to, group_by, days) */
    public function build(string $report, array $p): array
    {
        $tz = config('app.shop_timezone');
        $to = $p['to'] ?? now($tz)->toDateString();
        $from = $p['from'] ?? Carbon::parse($to, $tz)->startOfMonth()->toDateString();
        $p['from'] = $from;
        $p['to'] = $to;

        $data = match ($report) {
            'sales' => $this->sales($p),
            'purchases' => $this->purchases($p),
            'stock-value' => $this->stockValue(),
            'expiry' => $this->expiry($p),
            'profit-loss' => $this->profitLoss($p),
            'vat' => $this->vat($p),
            'controlled-register' => $this->controlled($p),
            'customer-dues' => $this->customerDuesReport(),
            'supplier-dues' => $this->supplierDuesReport(),
        };

        $dated = in_array($report, ['sales', 'purchases', 'profit-loss', 'vat', 'controlled-register'], true);

        return [
            'report' => $report,
            'title' => self::REPORTS[$report],
            'subtitle' => $data['subtitle'] ?? ($dated ? "$from to $to" : 'As of '.now($tz)->format('Y-m-d H:i')),
            'from' => $dated ? $from : null,
            'to' => $dated ? $to : null,
            'columns' => $data['columns'],
            'rows' => $data['rows'],
            'totals' => $data['totals'] ?? null,
            'notes' => $data['notes'] ?? [],
        ];
    }

    // ---------------------------------------------------------------- helpers

    /** UTC datetime bounds of two Dhaka calendar dates (inclusive). @return array{0:string,1:string} */
    private function bounds(array $p): array
    {
        $tz = config('app.shop_timezone');

        return [
            Carbon::parse($p['from'], $tz)->startOfDay()->utc()->toDateTimeString(),
            Carbon::parse($p['to'], $tz)->endOfDay()->utc()->toDateTimeString(),
        ];
    }

    private function p(mixed $amount): int
    {
        return (int) round(((float) $amount) * 100);
    }

    private function m(int $paisa): string
    {
        return Money::fromPaisa($paisa);
    }

    private function col(string $key, string $label, string $type = 'text'): array
    {
        return ['key' => $key, 'label' => $label, 'type' => $type];
    }

    private function localDay(string $utcDateTime): string
    {
        return Carbon::parse($utcDateTime, 'UTC')->setTimezone(config('app.shop_timezone'))->toDateString();
    }

    // ---------------------------------------------------------------- sales

    private function sales(array $p): array
    {
        [$a, $b] = $this->bounds($p);
        $group = $p['group_by'] ?? 'day';

        if ($group === 'medicine') {
            $rows = DB::table('sale_items')->join('sales', 'sales.id', '=', 'sale_items.sale_id')->join('medicines', 'medicines.id', '=', 'sale_items.medicine_id')
                ->whereBetween('sales.created_at', [$a, $b])
                ->groupBy('medicines.id', 'medicines.name', 'medicines.strength')
                ->selectRaw('medicines.name, medicines.strength, SUM(sale_items.base_qty) AS qty, SUM(sale_items.returned_qty) AS back, SUM(sale_items.line_total) AS net, SUM(sale_items.tax_amount) AS vat')
                ->orderByDesc('net')->get();

            $out = $rows->map(fn ($r) => [
                'group' => trim($r->name.' '.$r->strength), 'qty' => (int) $r->qty, 'returned' => (int) $r->back,
                'net' => $this->m($this->p($r->net)), 'vat' => $this->m($this->p($r->vat)), 'total' => $this->m($this->p($r->net) + $this->p($r->vat)),
            ])->all();

            return [
                'columns' => [$this->col('group', 'Medicine'), $this->col('qty', 'Sold (smallest unit)', 'int'), $this->col('returned', 'Returned', 'int'), $this->col('net', 'Sales excl. VAT', 'money'), $this->col('vat', 'VAT', 'money'), $this->col('total', 'Total incl. VAT', 'money')],
                'rows' => $out,
                'totals' => ['group' => 'Total', 'qty' => array_sum(array_column($out, 'qty')), 'returned' => array_sum(array_column($out, 'returned')), 'net' => $this->sumMoney($out, 'net'), 'vat' => $this->sumMoney($out, 'vat'), 'total' => $this->sumMoney($out, 'total')],
                'notes' => ['Amounts are after any bill discount. Returned quantities are shown but not deducted here: see the Sales by day report for net figures.'],
            ];
        }

        if ($group === 'method') {
            $in = DB::table('payments')->join('sales', 'sales.id', '=', 'payments.sale_id')->whereBetween('sales.created_at', [$a, $b])
                ->groupBy('payments.method')->selectRaw('payments.method, COUNT(DISTINCT sales.id) AS bills, SUM(payments.amount) AS total')->get()->keyBy('method');
            $out = DB::table('sale_return_refunds')->join('sale_returns', 'sale_returns.id', '=', 'sale_return_refunds.sale_return_id')->whereBetween('sale_returns.created_at', [$a, $b])
                ->groupBy('sale_return_refunds.method')->selectRaw('sale_return_refunds.method, SUM(sale_return_refunds.amount) AS total')->pluck('total', 'method');

            $labels = ['cash' => 'Cash', 'card' => 'Card', 'bkash' => 'bKash', 'nagad' => 'Nagad', 'due' => 'On account (due)'];
            $rows = [];
            foreach ($labels as $key => $label) {
                $rec = $this->p($in[$key]->total ?? 0);
                $ref = $this->p($out[$key] ?? 0);
                if ($rec === 0 && $ref === 0) {
                    continue;
                }
                $rows[] = ['group' => $label, 'bills' => (int) ($in[$key]->bills ?? 0), 'received' => $this->m($rec), 'refunded' => $this->m($ref), 'net' => $this->m($rec - $ref)];
            }

            return [
                'columns' => [$this->col('group', 'Payment method'), $this->col('bills', 'Bills', 'int'), $this->col('received', 'Received', 'money'), $this->col('refunded', 'Refunded (returns in the period)', 'money'), $this->col('net', 'Net', 'money')],
                'rows' => $rows,
                'totals' => ['group' => 'Total', 'bills' => null, 'received' => $this->sumMoney($rows, 'received'), 'refunded' => $this->sumMoney($rows, 'refunded'), 'net' => $this->sumMoney($rows, 'net')],
                'notes' => ['"On account" is sold on credit (baki khata): nothing was received at the counter.'],
            ];
        }

        // by day or by cashier
        $sales = DB::table('sales')->leftJoin('users', 'users.id', '=', 'sales.user_id')->whereBetween('sales.created_at', [$a, $b])
            ->get(['sales.id', 'sales.created_at', 'sales.user_id', 'users.name AS cashier', 'sales.total', 'sales.tax_total', 'sales.discount']);
        $returned = DB::table('sale_returns')->whereIn('sale_id', $sales->pluck('id'))->groupBy('sale_id')->selectRaw('sale_id, SUM(refund_total) AS r')->pluck('r', 'sale_id');

        $groups = [];
        foreach ($sales as $s) {
            $key = $group === 'cashier' ? ($s->cashier ?? '?') : $this->localDay($s->created_at);
            $g = &$groups[$key];
            $g = $g ?? ['group' => $key, 'bills' => 0, 'total' => 0, 'discount' => 0, 'vat' => 0, 'returned' => 0];
            $g['bills']++;
            $g['total'] += $this->p($s->total);
            $g['discount'] += $this->p($s->discount);
            $g['vat'] += $this->p($s->tax_total);
            $g['returned'] += $this->p($returned[$s->id] ?? 0);
            unset($g);
        }
        $group === 'cashier' ? uasort($groups, fn ($x, $y) => $y['total'] <=> $x['total']) : ksort($groups);

        $rows = array_values(array_map(fn ($g) => [
            'group' => $g['group'], 'bills' => $g['bills'], 'total' => $this->m($g['total']), 'discount' => $this->m($g['discount']),
            'vat' => $this->m($g['vat']), 'returned' => $this->m($g['returned']), 'net' => $this->m($g['total'] - $g['returned']),
        ], $groups));

        return [
            'columns' => [$this->col('group', $group === 'cashier' ? 'Cashier' : 'Day', $group === 'cashier' ? 'text' : 'date'), $this->col('bills', 'Bills', 'int'), $this->col('total', 'Sales incl. VAT', 'money'), $this->col('discount', 'Discounts given', 'money'), $this->col('vat', 'VAT in sales', 'money'), $this->col('returned', 'Returns', 'money'), $this->col('net', 'Net sales', 'money')],
            'rows' => $rows,
            'totals' => ['group' => 'Total', 'bills' => array_sum(array_column($rows, 'bills')), 'total' => $this->sumMoney($rows, 'total'), 'discount' => $this->sumMoney($rows, 'discount'), 'vat' => $this->sumMoney($rows, 'vat'), 'returned' => $this->sumMoney($rows, 'returned'), 'net' => $this->sumMoney($rows, 'net')],
            'notes' => ['Returns are counted against the sale they came from, whenever the return was made. Online orders are not included (see Profit and loss).'],
        ];
    }

    /** @param array<int,array<string,mixed>> $rows */
    private function sumMoney(array $rows, string $key): string
    {
        return $this->m((int) array_sum(array_map(fn ($r) => $this->p($r[$key]), $rows)));
    }

    // ---------------------------------------------------------------- purchases

    private function purchases(array $p): array
    {
        [$a, $b] = $this->bounds($p);

        $bought = DB::table('goods_receipts')->whereBetween('received_date', [$p['from'], $p['to']])
            ->groupBy('supplier_id')->selectRaw('supplier_id, COUNT(*) AS n, SUM(total) AS total')->get()->keyBy('supplier_id');
        $credits = DB::table('supplier_returns')->whereBetween('returned_at', [$a, $b])
            ->groupBy('supplier_id')->selectRaw('supplier_id, SUM(credit_amount) AS c')->pluck('c', 'supplier_id');

        $ids = $bought->keys()->merge($credits->keys())->unique();
        $names = DB::table('suppliers')->whereIn('id', $ids)->pluck('name', 'id');

        $rows = $ids->map(function ($id) use ($bought, $credits, $names) {
            $t = $this->p($bought[$id]->total ?? 0);
            $c = $this->p($credits[$id] ?? 0);

            return ['group' => $names[$id] ?? '?', 'deliveries' => (int) ($bought[$id]->n ?? 0), 'purchased' => $this->m($t), 'credits' => $this->m($c), 'net' => $this->m($t - $c), '_n' => $t - $c];
        })->sortByDesc('_n')->values()->map(fn ($r) => array_diff_key($r, ['_n' => 1]))->all();

        return [
            'columns' => [$this->col('group', 'Supplier'), $this->col('deliveries', 'Deliveries', 'int'), $this->col('purchased', 'Purchased', 'money'), $this->col('credits', 'Return credits', 'money'), $this->col('net', 'Net purchases', 'money')],
            'rows' => $rows,
            'totals' => ['group' => 'Total', 'deliveries' => array_sum(array_column($rows, 'deliveries')), 'purchased' => $this->sumMoney($rows, 'purchased'), 'credits' => $this->sumMoney($rows, 'credits'), 'net' => $this->sumMoney($rows, 'net')],
        ];
    }

    // ---------------------------------------------------------------- stock value / expiry

    private function stockValue(): array
    {
        $batches = DB::table('batches')->join('medicines', 'medicines.id', '=', 'batches.medicine_id')->where('batches.qty_available', '>', 0)
            ->get(['medicines.id', 'medicines.name', 'medicines.strength', 'medicines.selling_price', 'batches.qty_available', 'batches.purchase_price', 'batches.expiry_date']);
        $today = Batch::today();

        $groups = [];
        foreach ($batches as $r) {
            $g = &$groups[$r->id];
            $g = $g ?? ['group' => trim($r->name.' '.$r->strength), 'qty' => 0, 'expired' => 0, 'cost' => 0.0, 'retail' => 0.0];
            $g['qty'] += $r->qty_available;
            $g['expired'] += substr((string) $r->expiry_date, 0, 10) < $today ? $r->qty_available : 0;
            $g['cost'] += $r->qty_available * (float) $r->purchase_price;
            $g['retail'] += $r->qty_available * (float) $r->selling_price;
            unset($g);
        }
        usort($groups, fn ($x, $y) => $y['cost'] <=> $x['cost']);

        $rows = array_map(fn ($g) => [
            'group' => $g['group'], 'qty' => $g['qty'], 'expired' => $g['expired'],
            'cost' => $this->m((int) round($g['cost'] * 100)), 'retail' => $this->m((int) round($g['retail'] * 100)),
            'margin' => $this->m((int) round(($g['retail'] - $g['cost']) * 100)),
        ], $groups);

        return [
            'columns' => [$this->col('group', 'Medicine'), $this->col('qty', 'In stock (smallest unit)', 'int'), $this->col('expired', 'Of which expired', 'int'), $this->col('cost', 'Value at cost', 'money'), $this->col('retail', 'Value at selling price', 'money'), $this->col('margin', 'Potential margin', 'money')],
            'rows' => $rows,
            'totals' => ['group' => 'Total', 'qty' => array_sum(array_column($rows, 'qty')), 'expired' => array_sum(array_column($rows, 'expired')), 'cost' => $this->sumMoney($rows, 'cost'), 'retail' => $this->sumMoney($rows, 'retail'), 'margin' => $this->sumMoney($rows, 'margin')],
            'notes' => ['Cost is the purchase price of each batch (per smallest unit). Selling value uses the medicine\'s current selling price, VAT included when prices include VAT.'],
        ];
    }

    private function expiry(array $p): array
    {
        $days = (int) ($p['days'] ?? 90);
        $today = Batch::today();
        $limit = Carbon::parse($today)->addDays($days)->toDateString();

        $rows = DB::table('batches')->join('medicines', 'medicines.id', '=', 'batches.medicine_id')
            ->where('batches.qty_available', '>', 0)->whereDate('batches.expiry_date', '<=', $limit)->orderBy('batches.expiry_date')
            ->get(['medicines.name', 'medicines.strength', 'medicines.selling_price', 'batches.batch_no', 'batches.qty_available', 'batches.purchase_price', 'batches.expiry_date'])
            ->map(function ($r) use ($today) {
                $exp = substr((string) $r->expiry_date, 0, 10);

                return [
                    'group' => trim($r->name.' '.$r->strength), 'batch' => $r->batch_no, 'expiry' => $exp,
                    'days' => (int) Carbon::parse($today)->diffInDays(Carbon::parse($exp), false), 'qty' => $r->qty_available,
                    'cost' => $this->m((int) round($r->qty_available * (float) $r->purchase_price * 100)),
                    'retail' => $this->m((int) round($r->qty_available * (float) $r->selling_price * 100)),
                ];
            })->all();

        return [
            'subtitle' => "Expired and expiring within $days days, as of $today",
            'columns' => [$this->col('group', 'Medicine'), $this->col('batch', 'Batch'), $this->col('expiry', 'Expiry date', 'date'), $this->col('days', 'Days left (negative = expired)', 'int'), $this->col('qty', 'Quantity', 'int'), $this->col('cost', 'Value at cost', 'money'), $this->col('retail', 'Value at selling price', 'money')],
            'rows' => $rows,
            'totals' => ['group' => 'Total', 'batch' => null, 'expiry' => null, 'days' => null, 'qty' => array_sum(array_column($rows, 'qty')), 'cost' => $this->sumMoney($rows, 'cost'), 'retail' => $this->sumMoney($rows, 'retail')],
        ];
    }

    // ---------------------------------------------------------------- profit and loss

    private function profitLoss(array $p): array
    {
        [$a, $b] = $this->bounds($p);

        // POS sales: revenue is the amount before VAT, after discount.
        $posRevenue = $this->p(DB::table('sale_items')->join('sales', 'sales.id', '=', 'sale_items.sale_id')->whereBetween('sales.created_at', [$a, $b])->sum('sale_items.line_total'));
        $posCost = $this->p(DB::table('sale_items')->join('sales', 'sales.id', '=', 'sale_items.sale_id')->join('batches', 'batches.id', '=', 'sale_items.batch_id')
            ->whereBetween('sales.created_at', [$a, $b])->selectRaw('SUM(sale_items.base_qty * batches.purchase_price) AS c')->value('c') ?? 0);

        // Returns taken back in the period: the part of the row's net amount and its cost that came back.
        $retRows = DB::table('sale_return_items AS ri')->join('sale_returns AS r', 'r.id', '=', 'ri.sale_return_id')->join('sale_items AS si', 'si.id', '=', 'ri.sale_item_id')->join('batches', 'batches.id', '=', 'ri.batch_id')
            ->whereBetween('r.created_at', [$a, $b])
            ->selectRaw('SUM(si.line_total * ri.base_qty / si.base_qty) AS net, SUM(ri.base_qty * batches.purchase_price) AS cost')->first();
        $retRevenue = $this->p($retRows->net ?? 0);
        $retCost = $this->p($retRows->cost ?? 0);

        // Online orders count when they are delivered.
        $onRevenue = $this->p(DB::table('order_items')->join('orders', 'orders.id', '=', 'order_items.order_id')->where('orders.status', 'delivered')->whereBetween('orders.delivered_at', [$a, $b])->sum('order_items.line_total'));
        $onFees = $this->p(DB::table('orders')->where('status', 'delivered')->whereBetween('delivered_at', [$a, $b])->sum('delivery_fee'));
        $onCost = $this->p(DB::table('order_item_allocations AS al')->join('order_items AS oi', 'oi.id', '=', 'al.order_item_id')->join('orders', 'orders.id', '=', 'oi.order_id')->join('batches', 'batches.id', '=', 'al.batch_id')
            ->where('orders.status', 'delivered')->whereBetween('orders.delivered_at', [$a, $b])->selectRaw('SUM(al.base_qty * batches.purchase_price) AS c')->value('c') ?? 0);

        $revenue = $posRevenue - $retRevenue + $onRevenue;
        $cost = $posCost - $retCost + $onCost;
        $gross = $revenue - $cost;

        $expenses = DB::table('expenses')->join('expense_categories', 'expense_categories.id', '=', 'expenses.expense_category_id')
            ->whereBetween('expenses.expense_date', [$p['from'], $p['to']])->groupBy('expense_categories.name')
            ->selectRaw('expense_categories.name, SUM(expenses.amount) AS total')->orderByDesc('total')->get();
        $expenseTotal = $expenses->sum(fn ($e) => $this->p($e->total));

        $refunds = $this->p(DB::table('order_refunds')->whereBetween('refunded_at', [$a, $b])->sum('amount'));
        $net = $gross + $onFees - $expenseTotal;

        $rows = [
            ['label' => 'Sales at the counter (excl. VAT)', 'amount' => $this->m($posRevenue), 'kind' => 'line'],
            ['label' => 'Less: goods returned (excl. VAT)', 'amount' => $this->m(-$retRevenue), 'kind' => 'line'],
            ['label' => 'Online orders delivered (excl. VAT)', 'amount' => $this->m($onRevenue), 'kind' => 'line'],
            ['label' => 'Revenue', 'amount' => $this->m($revenue), 'kind' => 'subtotal'],
            ['label' => 'Cost of goods sold (batch purchase prices)', 'amount' => $this->m(-($posCost - $retCost + $onCost)), 'kind' => 'line'],
            ['label' => 'Gross profit', 'amount' => $this->m($gross), 'kind' => 'subtotal'],
            ['label' => 'Delivery fees charged', 'amount' => $this->m($onFees), 'kind' => 'line'],
        ];
        foreach ($expenses as $e) {
            $rows[] = ['label' => 'Expense: '.$e->name, 'amount' => $this->m(-$this->p($e->total)), 'kind' => 'line'];
        }
        $rows[] = ['label' => 'Net profit', 'amount' => $this->m($net), 'kind' => 'total'];
        $rows[] = ['label' => 'Online refunds paid in the period (information: those orders were never counted as revenue)', 'amount' => $this->m($refunds), 'kind' => 'info'];

        return [
            'columns' => [$this->col('label', 'Item'), $this->col('amount', 'Amount (BDT)', 'money')],
            'rows' => $rows,
            'notes' => [
                'Revenue excludes VAT (VAT belongs to the government). Cost comes from the purchase price of the batch each item was taken from.',
                'Online orders are counted on the day they are delivered. A paid online order that was cancelled and refunded was never revenue, so the refund is shown for information and is not subtracted again.',
                'Expenses are counted on their expense date. Supplier payments are not an expense: the cost of goods already covers what was bought.',
            ],
        ];
    }

    // ---------------------------------------------------------------- VAT

    private function vat(array $p): array
    {
        [$a, $b] = $this->bounds($p);
        $rates = [];
        $add = function (string $rate, string $field, float $net, float $tax) use (&$rates) {
            $r = &$rates[$rate];
            $r = $r ?? ['pos_net' => 0, 'pos_vat' => 0, 'online_net' => 0, 'online_vat' => 0, 'ret_net' => 0, 'ret_vat' => 0];
            $r[$field.'_net'] += (int) round($net * 100);
            $r[$field.'_vat'] += (int) round($tax * 100);
            unset($r);
        };

        foreach (DB::table('sale_items')->join('sales', 'sales.id', '=', 'sale_items.sale_id')->whereBetween('sales.created_at', [$a, $b])
            ->groupBy('sale_items.tax_rate')->selectRaw('sale_items.tax_rate AS rate, SUM(sale_items.line_total) AS net, SUM(sale_items.tax_amount) AS tax')->get() as $r) {
            $add((string) (float) $r->rate, 'pos', (float) $r->net, (float) $r->tax);
        }
        foreach (DB::table('order_items')->join('orders', 'orders.id', '=', 'order_items.order_id')->where('orders.status', 'delivered')->whereBetween('orders.delivered_at', [$a, $b])
            ->groupBy('order_items.tax_rate')->selectRaw('order_items.tax_rate AS rate, SUM(order_items.line_total) AS net, SUM(order_items.tax_amount) AS tax')->get() as $r) {
            $add((string) (float) $r->rate, 'online', (float) $r->net, (float) $r->tax);
        }
        foreach (DB::table('sale_return_items AS ri')->join('sale_returns AS r', 'r.id', '=', 'ri.sale_return_id')->join('sale_items AS si', 'si.id', '=', 'ri.sale_item_id')->whereBetween('r.created_at', [$a, $b])
            ->groupBy('si.tax_rate')->selectRaw('si.tax_rate AS rate, SUM(si.line_total * ri.base_qty / si.base_qty) AS net, SUM(si.tax_amount * ri.base_qty / si.base_qty) AS tax')->get() as $r) {
            $add((string) (float) $r->rate, 'ret', (float) $r->net, (float) $r->tax);
        }
        ksort($rates, SORT_NUMERIC);

        $rows = [];
        foreach ($rates as $rate => $r) {
            $net = $r['pos_net'] + $r['online_net'] - $r['ret_net'];
            $vat = $r['pos_vat'] + $r['online_vat'] - $r['ret_vat'];
            $rows[] = [
                'rate' => rtrim(rtrim(number_format((float) $rate, 2, '.', ''), '0'), '.').'%',
                'pos_net' => $this->m($r['pos_net']), 'pos_vat' => $this->m($r['pos_vat']),
                'online_net' => $this->m($r['online_net']), 'online_vat' => $this->m($r['online_vat']),
                'ret_vat' => $this->m($r['ret_vat']), 'net' => $this->m($net), 'vat' => $this->m($vat),
            ];
        }

        return [
            'columns' => [$this->col('rate', 'VAT rate'), $this->col('pos_net', 'Counter sales excl. VAT', 'money'), $this->col('pos_vat', 'Counter VAT', 'money'), $this->col('online_net', 'Online excl. VAT', 'money'), $this->col('online_vat', 'Online VAT', 'money'), $this->col('ret_vat', 'VAT returned', 'money'), $this->col('net', 'Taxable total', 'money'), $this->col('vat', 'VAT to pay', 'money')],
            'rows' => $rows,
            'totals' => ['rate' => 'Total', 'pos_net' => $this->sumMoney($rows, 'pos_net'), 'pos_vat' => $this->sumMoney($rows, 'pos_vat'), 'online_net' => $this->sumMoney($rows, 'online_net'), 'online_vat' => $this->sumMoney($rows, 'online_vat'), 'ret_vat' => $this->sumMoney($rows, 'ret_vat'), 'net' => $this->sumMoney($rows, 'net'), 'vat' => $this->sumMoney($rows, 'vat')],
            'notes' => [
                'Output VAT only, taken from the amounts stored on each sale and order (after discounts, in whichever VAT mode was in force). Online orders count when delivered. Input VAT on purchases is not recorded.',
                'Confirm the filing layout with your accountant before using this for the NBR return.',
            ],
        ];
    }

    // ---------------------------------------------------------------- controlled drug register (DGDA)

    private function controlled(array $p): array
    {
        [$a, $b] = $this->bounds($p);

        $rows = DB::table('controlled_drug_register AS c')->join('medicines', 'medicines.id', '=', 'c.medicine_id')->join('batches', 'batches.id', '=', 'c.batch_id')
            ->leftJoin('sales', 'sales.id', '=', 'c.sale_id')->leftJoin('users', 'users.id', '=', 'c.pharmacist_id')
            ->whereBetween('c.dispensed_at', [$a, $b])->orderBy('c.dispensed_at')->orderBy('c.id')
            ->get(['c.dispensed_at', 'sales.invoice_no', 'medicines.name', 'medicines.strength', 'batches.batch_no', 'batches.expiry_date', 'c.quantity', 'c.patient_name', 'c.patient_phone', 'c.doctor_name', 'c.doctor_registration_no', 'users.name AS pharmacist'])
            ->map(fn ($r) => [
                'date' => Carbon::parse($r->dispensed_at, 'UTC')->setTimezone(config('app.shop_timezone'))->format('Y-m-d H:i'),
                'invoice' => $r->invoice_no, 'medicine' => trim($r->name.' '.$r->strength), 'batch' => $r->batch_no,
                'expiry' => substr((string) $r->expiry_date, 0, 10), 'qty' => $r->quantity, 'patient' => $r->patient_name, 'phone' => $r->patient_phone,
                'doctor' => $r->doctor_name, 'reg_no' => $r->doctor_registration_no, 'pharmacist' => $r->pharmacist,
            ])->all();

        return [
            'columns' => [$this->col('date', 'Date and time'), $this->col('invoice', 'Invoice'), $this->col('medicine', 'Medicine'), $this->col('batch', 'Batch'), $this->col('expiry', 'Expiry', 'date'), $this->col('qty', 'Quantity (smallest unit)', 'int'), $this->col('patient', 'Patient'), $this->col('phone', 'Patient phone'), $this->col('doctor', 'Doctor'), $this->col('reg_no', 'Doctor reg. no'), $this->col('pharmacist', 'Pharmacist')],
            'rows' => $rows,
            'totals' => null,
            'notes' => ['Every entry is added automatically when a controlled medicine is sold and can never be changed or deleted.'],
        ];
    }

    // ---------------------------------------------------------------- dues

    private function customerDuesReport(): array
    {
        $rows = array_map(fn ($r) => ['group' => $r['name'], 'phone' => $r['phone'], 'charged' => $r['charged'], 'paid' => $r['paid'], 'credits' => $r['credits'], 'balance' => $r['balance']], $this->customerDues->dues(null, true));

        return [
            'columns' => [$this->col('group', 'Customer'), $this->col('phone', 'Phone'), $this->col('charged', 'Sold on account', 'money'), $this->col('paid', 'Paid', 'money'), $this->col('credits', 'Returned goods', 'money'), $this->col('balance', 'Owes', 'money')],
            'rows' => $rows,
            'totals' => ['group' => 'Total', 'phone' => null, 'charged' => $this->sumMoney($rows, 'charged'), 'paid' => $this->sumMoney($rows, 'paid'), 'credits' => $this->sumMoney($rows, 'credits'), 'balance' => $this->sumMoney($rows, 'balance')],
        ];
    }

    private function supplierDuesReport(): array
    {
        $rows = array_map(fn ($r) => ['group' => $r['supplier'], 'purchased' => $r['purchased'], 'credits' => $r['credits'], 'paid' => $r['paid'], 'balance' => $r['balance']], $this->supplierLedger->dues(true));

        return [
            'columns' => [$this->col('group', 'Supplier'), $this->col('purchased', 'Delivered', 'money'), $this->col('credits', 'Return credits', 'money'), $this->col('paid', 'Paid', 'money'), $this->col('balance', 'Owed', 'money')],
            'rows' => $rows,
            'totals' => ['group' => 'Total', 'purchased' => $this->sumMoney($rows, 'purchased'), 'credits' => $this->sumMoney($rows, 'credits'), 'paid' => $this->sumMoney($rows, 'paid'), 'balance' => $this->sumMoney($rows, 'balance')],
        ];
    }
}
