<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Services\PackReview;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\StreamedResponse;

/** The pack-size review tool for imported medicines (Admin only): export, correct, preview, apply. */
class PackReviewController extends Controller
{
    public function __construct(private PackReview $review)
    {
        $this->middleware('auth:sanctum');
    }

    private function admin(Request $request): void
    {
        abort_unless($request->user()->hasRole('Admin'), 403, 'Only an Admin corrects pack sizes.');
    }

    /** GET /api/pack-review - how many medicines wait, per kind. */
    public function status(Request $request): JsonResponse
    {
        $this->admin($request);

        return response()->json(['counts' => $this->review->counts(), 'kinds' => PackReview::KINDS, 'columns' => PackReview::COLUMNS]);
    }

    /** GET /api/pack-review/export?kind=maybe_box|pack_gap - CSV: correct units_per_strip and strips_per_box, then import it back. */
    public function export(Request $request): StreamedResponse
    {
        $this->admin($request);
        $data = $request->validate(['kind' => ['nullable', 'in:maybe_box,pack_gap']]);

        return response()->streamDownload(function () use ($data) {
            $out = fopen('php://output', 'w');
            foreach ($this->review->exportRows($data['kind'] ?? null) as $row) {
                fputcsv($out, $row, ',', '"', '');
            }
            fclose($out);
        }, 'pack-size-review-'.now(config('app.shop_timezone'))->format('Y-m-d').'.csv', ['Content-Type' => 'text/csv', 'Cache-Control' => 'private, no-store']);
    }

    /** POST /api/pack-review/import (multipart) file, preview (0/1), confirm_stock_changes (0/1) */
    public function import(Request $request): JsonResponse
    {
        $this->admin($request);
        $request->validate(['file' => ['required', 'file', 'max:10240', 'mimes:csv,txt'], 'preview' => ['nullable', 'boolean'], 'confirm_stock_changes' => ['nullable', 'boolean']]);
        @set_time_limit(0);

        return response()->json($this->review->import($request->file('file')->getRealPath(), $request->boolean('preview'), $request->boolean('confirm_stock_changes'), $request->user()));
    }
}
