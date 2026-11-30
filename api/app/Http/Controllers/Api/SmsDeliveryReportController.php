<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Services\Messaging\Sms\GatewayManager;
use App\Services\Messaging\Sms\ReportsDelivery;
use App\Services\Messaging\Sms\SmsDeliveryReports;
use App\Services\Messaging\Sms\SmsNotConfigured;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/** Delivery reports from the SMS provider. Only exists for a configured gateway that implements ReportsDelivery; otherwise 404. */
class SmsDeliveryReportController extends Controller
{
    public function __invoke(Request $request, GatewayManager $gateways, SmsDeliveryReports $reports): JsonResponse
    {
        abort_unless(config('store.message_driver') === 'sms', 404);
        try {
            $gateway = $gateways->gateway();
        } catch (SmsNotConfigured) {
            abort(404);
        }
        abort_unless($gateway instanceof ReportsDelivery, 404);
        abort_unless($gateway->reportsAreAuthentic($request), 403);
        $applied = 0;
        foreach ($gateway->parseReports($request) as $r) {
            $applied += $reports->apply($r['id'], $r['status']) ? 1 : 0;       // repeats and late reports change nothing
        }

        return response()->json(['applied' => $applied]);
    }
}
