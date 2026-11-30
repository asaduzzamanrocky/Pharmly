<?php

namespace App\Services;

use App\Models\Batch;
use App\Models\MedicineRequest;
use App\Models\Order;
use App\Models\PurchaseOrder;
use App\Models\User;
use App\Services\Images\ImageCoverage;
use App\Services\Storefront\StorefrontContent;
use App\Support\Money;
use Carbon\Carbon;
use Illuminate\Support\Facades\DB;

/**
 * The numbers on the admin dashboard, all from real data. What a user sees depends on their role:
 * money figures (sales, dues, top sellers) only for Admin and Manager; stock and order counts for the pharmacy team.
 */
class DashboardService
{
    public function __construct(private CustomerDueService $customerDues, private SupplierLedger $supplierLedger) {}

    /** @return array<string,mixed> */
    public function build(User $user): array
    {
        $isManager = $user->hasAnyRole(['Admin', 'Manager']);
        $team = $user->hasAnyRole(['Admin', 'Manager', 'Pharmacist']);
        $tz = config('app.shop_timezone');

        $out = ['generated_at' => now($tz)->toIso8601String(), 'sales' => null, 'chart' => null, 'top_sellers' => null, 'dues' => null, 'stock' => null, 'orders' => null, 'purchases' => null, 'recent_sales' => null, 'requests' => null, 'controlled_list' => null, 'catalogue_review' => null, 'setup_warnings' => null, 'photo_coverage' => null];

        if ($user->hasRole('Admin')) {
            // The warning stays until an Admin has imported a controlled list marked as official.
            $out['controlled_list'] = app(ControlledList::class)->status();
            $out['catalogue_review'] = app(ControlledList::class)->reviewStatus();
        }

        if ($isManager) {
            // The shop's public details that are still empty (name, phone, address, licence, opening hours): shown until they are filled in.
            $missing = app(ShopIdentity::class)->missing();
            $pages = count(app(ContentPages::class)->unreviewed());
            $sample = app(StorefrontContent::class)->isSample();
            $out['setup_warnings'] = $missing || $pages || $sample ? ['missing' => $missing, 'pages_to_review' => $pages, 'storefront_sample' => $sample] : null;
            $out['sales'] = $this->salesFigures();
            $out['chart'] = $this->chart(14);
            $out['top_sellers'] = $this->topSellers(30);
            $out['dues'] = [
                'customers_owe' => Money::fromPaisa((int) array_sum(array_map(fn ($r) => max(0, Money::toPaisa($r['balance'])), $this->customerDues->dues(null, true)))),
                'suppliers_owed' => Money::fromPaisa((int) array_sum(array_map(fn ($r) => max(0, Money::toPaisa($r['balance'])), $this->supplierLedger->dues(true)))),
            ];
        }

        if ($user->hasAnyRole(['Admin', 'Manager', 'Pharmacist', 'Cashier'])) {
            $out['recent_sales'] = $this->recentSales();
        }

        if ($team) {
            $out['stock'] = $this->stock();
            $out['photo_coverage'] = app(ImageCoverage::class)->figures();
            // Customers asking for medicines the shop does not have (the most requested still-missing ones).
            $out['requests'] = [
                'new' => MedicineRequest::where('status', 'new')->count(),
                'available' => MedicineRequest::where('status', 'available')->count(),
                'top_missing' => app(MedicineRequestService::class)->demand(5),
            ];
            $out['purchases'] = ['open_orders' => PurchaseOrder::whereIn('status', [PurchaseOrder::SENT, PurchaseOrder::PARTIAL])->count()];
        }

        if ($user->hasAnyRole(['Admin', 'Manager', 'Pharmacist', 'Delivery'])) {
            $counts = Order::query()->selectRaw('status, COUNT(*) AS n')->groupBy('status')->pluck('n', 'status');
            $out['orders'] = [
                'pending' => (int) ($counts[Order::PENDING] ?? 0),
                'on_hold' => (int) ($counts[Order::ON_HOLD] ?? 0),
                'to_pack' => (int) ($counts[Order::CONFIRMED] ?? 0),
                'to_ship' => (int) ($counts[Order::PACKED] ?? 0),
                'on_the_way' => (int) ($counts[Order::SHIPPED] ?? 0),
            ];
        }

        return $out;
    }

    /** Counter sales today and this month (Dhaka days), net of what was refunded on returns in that time. */
    private function salesFigures(): array
    {
        $tz = config('app.shop_timezone');
        $now = now($tz);

        $period = function (Carbon $from) use ($now) {
            $a = $from->copy()->utc()->toDateTimeString();
            $b = $now->copy()->utc()->toDateTimeString();
            $sales = DB::table('sales')->whereBetween('created_at', [$a, $b]);
            $total = (int) round((float) (clone $sales)->sum('total') * 100);
            $refunds = (int) round((float) DB::table('sale_returns')->whereBetween('created_at', [$a, $b])->sum('refund_total') * 100);

            return ['total' => Money::fromPaisa($total - $refunds), 'bills' => (clone $sales)->count()];
        };

        $yesterdayStart = $now->copy()->subDay()->startOfDay();
        $yA = $yesterdayStart->copy()->utc()->toDateTimeString();
        $yB = $now->copy()->startOfDay()->utc()->toDateTimeString();
        $yesterday = (int) round((float) DB::table('sales')->where('created_at', '>=', $yA)->where('created_at', '<', $yB)->sum('total') * 100);

        return [
            'today' => $period($now->copy()->startOfDay()),
            'month' => $period($now->copy()->startOfMonth()),
            'yesterday_total' => Money::fromPaisa($yesterday),
            'online_today' => Order::where('created_at', '>=', $now->copy()->startOfDay()->utc())->count(),
        ];
    }

    /** Total sales per Dhaka day for the last $days days (days without sales are 0). */
    private function chart(int $days): array
    {
        $tz = config('app.shop_timezone');
        $start = now($tz)->subDays($days - 1)->startOfDay();
        $byDay = [];
        for ($i = 0; $i < $days; $i++) {
            $byDay[$start->copy()->addDays($i)->toDateString()] = 0;
        }

        foreach (DB::table('sales')->where('created_at', '>=', $start->copy()->utc()->toDateTimeString())->get(['created_at', 'total']) as $s) {
            $day = Carbon::parse($s->created_at, 'UTC')->setTimezone($tz)->toDateString();
            if (isset($byDay[$day])) {
                $byDay[$day] += (int) round((float) $s->total * 100);
            }
        }

        return collect($byDay)->map(fn ($paisa, $date) => ['date' => $date, 'total' => Money::fromPaisa($paisa)])->values()->all();
    }

    private function topSellers(int $days): array
    {
        $from = now(config('app.shop_timezone'))->subDays($days)->startOfDay()->utc()->toDateTimeString();

        return DB::table('sale_items')->join('sales', 'sales.id', '=', 'sale_items.sale_id')->join('medicines', 'medicines.id', '=', 'sale_items.medicine_id')
            ->where('sales.created_at', '>=', $from)
            ->groupBy('medicines.id', 'medicines.name', 'medicines.strength', 'medicines.units_per_strip', 'medicines.strips_per_box')
            ->selectRaw('medicines.name, medicines.strength, medicines.units_per_strip, medicines.strips_per_box, SUM(sale_items.base_qty - sale_items.returned_qty) AS qty, SUM(sale_items.line_total + sale_items.tax_amount) AS revenue')
            ->orderByDesc('qty')->limit(6)->get()
            ->map(fn ($r) => [
                'name' => trim($r->name.' '.$r->strength), 'qty' => (int) $r->qty, 'revenue' => Money::fromPaisa((int) round((float) $r->revenue * 100)),
                'units_per_strip' => (int) $r->units_per_strip, 'strips_per_box' => (int) $r->strips_per_box,
            ])->all();
    }

    private function recentSales(): array
    {
        return DB::table('sales')->leftJoin('customers', 'customers.id', '=', 'sales.customer_id')->orderByDesc('sales.id')->limit(6)
            ->get(['sales.invoice_no', 'sales.total', 'sales.created_at', 'sales.status', 'customers.name AS customer'])
            ->map(fn ($s) => ['invoice_no' => $s->invoice_no, 'customer' => $s->customer, 'total' => number_format((float) $s->total, 2, '.', ''), 'at' => Carbon::parse($s->created_at, 'UTC')->toIso8601String(), 'status' => $s->status])->all();
    }

    /** Stock health of the medicines in the catalogue, plus batches that are about to expire. */
    private function stock(): array
    {
        $today = Batch::today();
        $soon = Carbon::parse($today)->addDays(30)->toDateString();

        $perMedicine = DB::table('batches')
            ->selectRaw('medicine_id, SUM(CASE WHEN qty_available > 0 AND expiry_date >= ? THEN qty_available ELSE 0 END) AS sellable', [$today])
            ->groupBy('medicine_id');

        $row = DB::query()->fromSub($perMedicine, 's')->join('medicines', 'medicines.id', '=', 's.medicine_id')->where('medicines.is_active', true)
            ->selectRaw('COUNT(*) AS stocked,
                SUM(CASE WHEN s.sellable = 0 THEN 1 ELSE 0 END) AS out_count,
                SUM(CASE WHEN s.sellable > 0 AND s.sellable <= medicines.reorder_level THEN 1 ELSE 0 END) AS low_count')->first();

        return [
            'medicines' => DB::table('medicines')->where('is_active', true)->count(),
            'stocked' => (int) ($row->stocked ?? 0),
            'low' => (int) ($row->low_count ?? 0),
            'out' => (int) ($row->out_count ?? 0),
            'expiring_30' => DB::table('batches')->where('qty_available', '>', 0)->whereDate('expiry_date', '>=', $today)->whereDate('expiry_date', '<=', $soon)->count(),
            'expired' => DB::table('batches')->where('qty_available', '>', 0)->whereDate('expiry_date', '<', $today)->count(),
        ];
    }
}
