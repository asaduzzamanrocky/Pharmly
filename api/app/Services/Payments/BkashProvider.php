<?php

namespace App\Services\Payments;

use App\Models\Order;
use Illuminate\Support\Facades\Http;

/**
 * bKash tokenized checkout, SANDBOX only. Written from their public docs and covered by tests with
 * faked responses; not yet run against the live sandbox.
 */
class BkashProvider extends GatewayProvider
{
    public function key(): string
    {
        return 'bkash';
    }

    /** @return array{0:array<string,mixed>,1:string} config and a fresh id token */
    private function login(): array
    {
        $cfg = $this->config('bkash', 'bKash');

        $token = Http::withHeaders(['username' => $cfg['username'], 'password' => $cfg['password']])
            ->acceptJson()->asJson()->timeout(20)
            ->post($cfg['base_url'].'/tokenized/checkout/token/grant', ['app_key' => $cfg['app_key'], 'app_secret' => $cfg['app_secret']])
            ->json('id_token');

        if (! $token) {
            $this->fail('bKash refused the merchant login.');
        }

        return [$cfg, $token];
    }

    private function headers(array $cfg, string $token): array
    {
        return ['Authorization' => $token, 'X-APP-Key' => $cfg['app_key']];
    }

    public function initiate(Order $order): PaymentInitiation
    {
        [$cfg, $token] = $this->login();
        $order->loadMissing('customer');

        $res = Http::withHeaders($this->headers($cfg, $token))->acceptJson()->asJson()->timeout(20)
            ->post($cfg['base_url'].'/tokenized/checkout/create', [
                'mode' => '0011',
                'payerReference' => $order->customer->phone,
                'callbackURL' => PaymentManager::callbackUrl('bkash', $order->order_no),
                'amount' => $order->total,
                'currency' => 'BDT',
                'intent' => 'sale',
                'merchantInvoiceNumber' => $order->order_no,
            ]);

        if (! $res->json('bkashURL')) {
            $this->fail('bKash refused to start the payment: '.($res->json('statusMessage') ?? 'HTTP '.$res->status()));
        }

        return new PaymentInitiation($res->json('bkashURL'), $res->json('paymentID'));
    }

    public function verify(Order $order, array $payload): PaymentResult
    {
        $paymentId = $payload['paymentID'] ?? null;
        if (($payload['status'] ?? '') !== 'success' || ! $paymentId) {
            return new PaymentResult(false, null, 'The payment was not completed.');
        }

        [$cfg, $token] = $this->login();

        // Executing the payment is bKash's own confirmation that the money moved.
        $res = Http::withHeaders($this->headers($cfg, $token))->acceptJson()->asJson()->timeout(20)
            ->post($cfg['base_url'].'/tokenized/checkout/execute', ['paymentID' => $paymentId]);

        $ok = $res->json('transactionStatus') === 'Completed'
            && $res->json('merchantInvoiceNumber') === $order->order_no
            && abs((float) $res->json('amount') - (float) $order->total) < 0.005;

        return $ok
            ? new PaymentResult(true, (string) $res->json('trxID'))
            : new PaymentResult(false, null, 'bKash did not confirm this payment.');
    }
}
