<?php

namespace App\Agents;

use App\Models\Batch;
use App\Services\Reports\ReportService;
use Carbon\Carbon;
use Illuminate\Support\Facades\DB;

/**
 * Weekly: a plain-language summary of sales, margins and slow movers. Read-only, so nothing needs approval:
 * the result is stored as a finished task in the Agent Inbox.
 */
class WeeklyReportAgent extends Agent
{
    public function key(): string
    {
        return 'weekly_report';
    }

    public function label(): string
    {
        return 'Weekly report agent';
    }

    public function description(): string
    {
        return 'Writes a plain summary of last week: sales, margins, top sellers and slow movers. Read-only.';
    }

    public function systemPrompt(): string
    {
        return 'You write a short weekly summary for a pharmacy owner in plain language, using only the numbers you are given. '
            .'Do not invent figures. Never give medical or dosing advice.';
    }

    public function schedule(): ?string
    {
        return '0 9 * * 0';        // Sunday 09:00
    }

    public function approverRoles(): array
    {
        return [];
    }

    public function run(): int
    {
        $tz = config('app.shop_timezone');
        $to = now($tz)->subDay()->toDateString();                           // up to yesterday
        $from = Carbon::parse($to, $tz)->subDays(6)->toDateString();
        $prevTo = Carbon::parse($from, $tz)->subDay()->toDateString();
        $prevFrom = Carbon::parse($prevTo, $tz)->subDays(6)->toDateString();

        $reports = app(ReportService::class);
        $net = fn (array $r) => (float) ($r['totals']['net'] ?? 0);
        $thisWeek = $reports->build('sales', ['from' => $from, 'to' => $to, 'group_by' => 'day']);
        $lastWeek = $reports->build('sales', ['from' => $prevFrom, 'to' => $prevTo, 'group_by' => 'day']);
        $pl = collect($reports->build('profit-loss', ['from' => $from, 'to' => $to])['rows'])->keyBy('label');

        $since = Carbon::parse($from, $tz)->startOfDay()->utc()->toDateTimeString();
        $top = DB::table('sale_items')->join('sales', 'sales.id', '=', 'sale_items.sale_id')->join('medicines', 'medicines.id', '=', 'sale_items.medicine_id')
            ->where('sales.created_at', '>=', $since)->groupBy('medicines.id', 'medicines.name', 'medicines.strength')
            ->selectRaw('medicines.name, medicines.strength, SUM(sale_items.line_total + sale_items.tax_amount) AS revenue')->orderByDesc('revenue')->limit(5)->get()
            ->map(fn ($r) => trim($r->name.' '.$r->strength).' ('.number_format((float) $r->revenue, 2).' BDT)')->all();

        // Slow movers: in stock, nothing sold in the last 30 days.
        $month = now($tz)->subDays(30)->utc()->toDateTimeString();
        $slow = DB::table('batches')->join('medicines', 'medicines.id', '=', 'batches.medicine_id')
            ->where('batches.qty_available', '>', 0)->whereDate('batches.expiry_date', '>=', Batch::today())
            ->whereNotIn('medicines.id', DB::table('sale_items')->join('sales', 'sales.id', '=', 'sale_items.sale_id')->where('sales.created_at', '>=', $month)->select('sale_items.medicine_id'))
            ->groupBy('medicines.id', 'medicines.name', 'medicines.strength')
            ->selectRaw('medicines.name, medicines.strength, SUM(batches.qty_available * batches.purchase_price) AS cost')->orderByDesc('cost')->limit(5)->get()
            ->map(fn ($r) => trim($r->name.' '.$r->strength).' (stock worth '.number_format((float) $r->cost, 2).' BDT at cost)')->all();

        $facts = [
            "Week $from to $to: net sales ".number_format($net($thisWeek), 2)." BDT in {$thisWeek['totals']['bills']} bills; the week before ($prevFrom to $prevTo) it was ".number_format($net($lastWeek), 2).' BDT.',
            'Gross profit '.($pl['Gross profit']['amount'] ?? '0.00').' BDT, net profit '.($pl['Net profit']['amount'] ?? '0.00').' BDT (revenue '.($pl['Revenue']['amount'] ?? '0.00').' BDT excluding VAT).',
            'Top sellers by revenue: '.($top ? implode('; ', $top) : 'none').'.',
            'Slow movers (in stock, nothing sold in 30 days): '.($slow ? implode('; ', $slow) : 'none').'.',
        ];

        $summary = $this->runner->ask($this, "Write the weekly summary for the owner in a few short paragraphs. Facts:\n".implode("\n", $facts));
        $this->tasks->complete($this->key(), 'weekly_report', "Weekly summary $from to $to", $summary, ['facts' => $facts, 'from' => $from, 'to' => $to]);

        return 1;
    }
}
