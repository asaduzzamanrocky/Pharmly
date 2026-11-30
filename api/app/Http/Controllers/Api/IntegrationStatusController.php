<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Services\Messaging\Sms\GatewayManager;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/**
 * GET /api/settings/integrations (Admin): the payment, courier and SMS drivers, whether their keys are filled in (never the keys), whether they
 * have been run against the provider's sandbox, and the webhooks. Nothing here calls a provider.
 */
class IntegrationStatusController extends Controller
{
    private const NAMES = ['sslcommerz' => 'SSLCommerz', 'bkash' => 'bKash', 'nagad' => 'Nagad', 'pathao' => 'Pathao', 'steadfast' => 'Steadfast', 'redx' => 'RedX'];

    public function __construct()
    {
        $this->middleware('auth:sanctum');
    }

    public function __invoke(Request $request, GatewayManager $sms): JsonResponse
    {
        abort_unless($request->user()->hasRole('Admin'), 403, __('You do not have permission to do that.'));
        $verified = (array) config('store.verified_drivers');
        $drivers = function (string $group) use ($verified) {
            $out = [];
            foreach ((array) config("store.$group") as $key => $cfg) {
                if (! is_array($cfg)) {
                    continue;
                }
                $keys = array_diff_key($cfg, ['base_url' => 1]);
                $out[] = [
                    'key' => $key, 'name' => self::NAMES[$key] ?? $key,
                    'configured' => $keys !== [] && ! in_array(true, array_map(fn ($v) => $v === null || $v === '', $keys), true),
                    'mode' => 'sandbox',
                    'verified' => in_array($key, $verified, true),
                ];
            }

            return $out;
        };

        return response()->json([
            'payments' => $drivers('payments'),
            'couriers' => $drivers('couriers'),
            'webhooks' => [
                ['key' => 'sslcommerz', 'name' => 'SSLCommerz IPN', 'enabled' => (bool) config('store.webhooks.sslcommerz.enabled'), 'url' => url('/api/webhooks/payments/sslcommerz'), 'check' => 'confirmed with the SSLCommerz validation API'],
                ['key' => 'bkash', 'name' => 'bKash payment notification', 'enabled' => (bool) config('store.webhooks.bkash.enabled') && config('store.webhooks.bkash.topic_arn'), 'url' => url('/api/webhooks/payments/bkash'), 'check' => 'signature (SNS) and topic; recorded only, a person confirms'],
            ],
            'no_webhook_docs' => ['Pathao', 'Steadfast', 'RedX', 'Nagad'],
            'sms' => ['driver' => config('store.message_driver'), 'missing' => config('store.message_driver') === 'sms' ? $sms->missing() : []],
        ]);
    }
}
