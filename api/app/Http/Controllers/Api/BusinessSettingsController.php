<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\Setting;
use App\Services\AuditLogger;
use App\Services\BusinessSettings;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

class BusinessSettingsController extends Controller
{
    public function __construct(private BusinessSettings $settings)
    {
        $this->middleware('auth:sanctum');
    }

    /** GET /api/settings/business - everyone who sells reads this to print receipts. */
    public function show(): JsonResponse
    {
        $this->authorize('view', Setting::class);

        return response()->json($this->settings->all());
    }

    /** PUT /api/settings/business - Admin and Manager. */
    public function update(Request $request): JsonResponse
    {
        $this->authorize('update', Setting::class);

        $data = $request->validate([
            'shop_name' => ['required', 'string', 'max:120'],
            'shop_address' => ['nullable', 'string', 'max:255'],
            'shop_phone' => ['nullable', 'string', 'max:40'],
            // NBR Business Identification Number, e.g. 000123456-0101: digits and a dash.
            'bin' => ['nullable', 'string', 'max:20', 'regex:/^[0-9][0-9\-]{7,19}$/'],
            'licence_no' => ['nullable', 'string', 'max:60'],
            'vat_rate' => ['required', 'numeric', 'min:0', 'max:100'],
            'receipt_footer' => ['nullable', 'string', 'max:200'],
            'online_rx_enabled' => ['sometimes', 'boolean'],
            'prices_include_vat' => ['sometimes', 'boolean'],
            'session_timeout_minutes' => ['sometimes', 'integer', 'min:5', 'max:1440'],
            'max_discount_percent' => ['sometimes', 'numeric', 'min:0', 'max:100'],
            'default_reorder_level' => ['sometimes', 'integer', 'min:0', 'max:1000000'],
            'tax_invoice_enabled' => ['sometimes', 'boolean'],
            'delivery_fee' => ['sometimes', 'numeric', 'min:0', 'max:100000'],
        ], ['bin.regex' => 'The BIN must be digits (and a dash), for example 000123456-0101.']);

        $data['vat_rate'] = number_format((float) $data['vat_rate'], 2, '.', '');
        foreach (['online_rx_enabled', 'prices_include_vat', 'tax_invoice_enabled'] as $flag) {
            if (array_key_exists($flag, $data)) {
                $data[$flag] = $data[$flag] ? '1' : '0';
            }
        }
        if (array_key_exists('max_discount_percent', $data)) {
            $data['max_discount_percent'] = number_format((float) $data['max_discount_percent'], 2, '.', '');
        }
        if (array_key_exists('delivery_fee', $data)) {
            $data['delivery_fee'] = number_format((float) $data['delivery_fee'], 2, '.', '');
        }

        // The change and its audit entry are saved together: if the entry cannot be written, the change is undone.
        $after = DB::transaction(function () use ($data, $request) {
            $before = $this->settings->all();
            $after = $this->settings->update($data);
            $changes = AuditLogger::changes($before, array_intersect_key($after, $data));
            if ($changes) {
                // Who (the acting user is stored on the row) and, for every setting, the old and the new value.
                $row = app(AuditLogger::class)->record('settings.changed', $request->user(), null, 'Business settings changed: '.implode(', ', array_keys($changes)), ['changes' => $changes]);
                if ($row === null) {
                    throw new \RuntimeException('The audit log could not be written, so the settings were not changed.');
                }
            }

            return $after;
        });

        return response()->json($after);
    }
}
