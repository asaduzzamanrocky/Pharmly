<?php

namespace App\Services\Payments;

use App\Models\Order;
use Illuminate\Support\Facades\Http;

/**
 * SSLCommerz, SANDBOX only (sandbox.sslcommerz.com). Written from their public docs and covered
 * by tests with faked responses; not yet run against the live sandbox.
 */
class SslCommerzProvider extends GatewayProvider
{
    public function key(): string
    {
        return 'sslcommerz';
    }

    public function initiate(Order $order): PaymentInitiation
    {
        $cfg = $this->config('sslcommerz', 'SSLCommerz');
        $order->loadMissing('customer');
        $back = PaymentManager::callbackUrl('sslcommerz', $order->order_no);

        $res = Http::asForm()->timeout(20)->post($cfg['base_url'].'/gwprocess/v4/api.php', [
            'store_id' => $cfg['store_id'],
            'store_passwd' => $cfg['store_password'],
            'total_amount' => $order->total,
            'currency' => 'BDT',
            'tran_id' => $order->order_no,
            'success_url' => $back,
            'fail_url' => $back,
            'cancel_url' => $back,
            'cus_name' => $order->customer->name,
            'cus_email' => 'customer@pharmaflow.invalid',
            'cus_add1' => $order->ship_address ?: 'Pickup',
            'cus_city' => $order->ship_city ?: 'Dhaka',
            'cus_country' => 'Bangladesh',
            'cus_phone' => $order->customer->phone,
            'shipping_method' => $order->delivery_option === 'delivery' ? 'Courier' : 'NO',
            'num_of_item' => max(1, $order->items()->count()),
            'product_name' => 'Medicines',
            'product_category' => 'Medicine',
            'product_profile' => 'general',
        ]);

        $url = $res->json('GatewayPageURL');
        if ($res->json('status') !== 'SUCCESS' || ! $url) {
            $this->fail('SSLCommerz refused to start the payment: '.($res->json('failedreason') ?? 'HTTP '.$res->status()));
        }

        return new PaymentInitiation($url, $order->order_no);
    }

    public function verify(Order $order, array $payload): PaymentResult
    {
        $cfg = $this->config('sslcommerz', 'SSLCommerz');
        $valId = $payload['val_id'] ?? null;

        if (($payload['status'] ?? '') !== 'VALID' || ! $valId) {
            return new PaymentResult(false, null, 'The payment was not completed.');
        }

        $res = Http::timeout(20)->get($cfg['base_url'].'/validator/api/validationserverAPI.php', [
            'val_id' => $valId,
            'store_id' => $cfg['store_id'],
            'store_passwd' => $cfg['store_password'],
            'format' => 'json',
        ]);

        $ok = in_array($res->json('status'), ['VALID', 'VALIDATED'], true)
            && $res->json('tran_id') === $order->order_no
            && abs((float) $res->json('amount') - (float) $order->total) < 0.005
            && $res->json('currency_type', 'BDT') === 'BDT';

        return $ok
            ? new PaymentResult(true, (string) ($res->json('bank_tran_id') ?: $valId))
            : new PaymentResult(false, null, 'The gateway did not confirm this payment.');
    }
}
