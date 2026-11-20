<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Services\BusinessSettings;
use App\Services\Reports\ReportExporter;
use App\Services\Reports\ReportService;
use App\Services\ShopIdentity;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\Gate;
use Symfony\Component\HttpFoundation\BinaryFileResponse;

/** Reports as JSON for the admin pages, or as an Excel / PDF download (?format=xlsx|pdf). */
class ReportController extends Controller
{
    public function __construct(private ReportService $reports, private ReportExporter $exporter, private BusinessSettings $settings)
    {
        $this->middleware('auth:sanctum');
    }

    /** GET /api/reports - the reports the signed-in user may open. */
    public function index(Request $request): JsonResponse
    {
        $list = [];
        foreach (ReportService::REPORTS as $id => $title) {
            if (Gate::forUser($request->user())->allows('view-report', $id)) {
                $list[] = ['id' => $id, 'title' => $title];
            }
        }

        return response()->json($list);
    }

    /** GET /api/reports/{report}?from=&to=&group_by=&days=&format= */
    public function show(Request $request, string $report): JsonResponse|Response|BinaryFileResponse
    {
        abort_unless(isset(ReportService::REPORTS[$report]), 404, 'Unknown report.');
        abort_unless(Gate::forUser($request->user())->allows('view-report', $report), 403, 'You cannot open this report.');

        $p = $request->validate([
            'from' => ['nullable', 'date_format:Y-m-d'],
            'to' => ['nullable', 'date_format:Y-m-d', 'after_or_equal:from'],
            'group_by' => ['nullable', 'in:day,cashier,method,medicine'],
            'days' => ['nullable', 'integer', 'in:0,7,30,60,90,180,365'],
            'format' => ['nullable', 'in:json,xlsx,pdf'],
        ]);

        $data = $this->reports->build($report, $p);
        $shop = app(ShopIdentity::class)->core()['name'];
        $name = $report.'-'.now(config('app.shop_timezone'))->format('Ymd-His');

        return match ($p['format'] ?? 'json') {
            'xlsx' => response()->download($this->exporter->xlsx($data, $shop), "$name.xlsx", ['Cache-Control' => 'private, no-store'])->deleteFileAfterSend(true),
            'pdf' => response($this->exporter->pdf($data, $shop), 200, [
                'Content-Type' => 'application/pdf',
                'Content-Disposition' => "attachment; filename=\"$name.pdf\"",
                'Cache-Control' => 'private, no-store',
            ]),
            default => response()->json($data),
        };
    }
}
