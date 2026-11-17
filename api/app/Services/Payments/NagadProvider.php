<?php

namespace App\Services\Payments;

use App\Models\Order;
use Illuminate\Http\Client\PendingRequest;
use Illuminate\Support\Facades\Http;

/**
 * Nagad payment gateway, SANDBOX only. UNVERIFIED: written from memory of their public docs (RSA
 * encrypted "sensitive data" + signature, initialize then complete) and never run against Nagad.
 * It needs the merchant id, Nagad's public key and the merchant's private key in .env; until
 * those exist it refuses to start. Check every field with Nagad's integration guide before use.
 */
class NagadProvider extends GatewayProvider
{
    public function key(): string
    {
        return 'nagad';
    }

    private function pem(string $body, string $type): string
    {
        return "-----BEGIN $type-----\n".chunk_split(preg_replace('/\s+/', '', $body), 64, "\n")."-----END $type-----\n";
    }

    private function encrypt(array $data, array $cfg): string
    {
        openssl_public_encrypt(json_encode($data), $out, $this->pem($cfg['public_key'], 'PUBLIC KEY'), OPENSSL_PKCS1_PADDING);

        return base64_encode((string) $out);
    }

    private function sign(array $data, array $cfg): string
    {
        openssl_sign(json_encode($data), $sig, $this->pem($cfg['private_key'], 'RSA PRIVATE KEY'), OPENSSL_ALGO_SHA256);

        return base64_encode((string) $sig);
    }

    private function http(): PendingRequest
    {
        return Http::withHeaders(['X-KM-Api-Version' => 'v-0.2.0', 'X-KM-IP-V4' => request()->ip() ?: '127.0.0.1', 'X-KM-Client-Type' => 'PC_WEB'])
            ->acceptJson()->asJson()->timeout(20);
    }

    public function initiate(Order $order): PaymentInitiation
    {
        $cfg = $this->config('nagad', 'Nagad');
        $time = now('Asia/Dhaka')->format('YmdHis');

        $sensitive = ['merchantId' => $cfg['merchant_id'], 'datetime' => $time, 'orderId' => $order->order_no, 'challenge' => bin2hex(random_bytes(20))];
        $init = $this->http()->post($cfg['base_url'].'/check-out/initialize/'.$cfg['merchant_id'].'/'.$order->order_no, [
            'dateTime' => $time,
            'sensitiveData' => $this->encrypt($sensitive, $cfg),
            'signature' => $this->sign($sensitive, $cfg),
        ]);

        $paymentRef = $init->json('paymentReferenceId');
        $challenge = $init->json('challenge');
        if (! $paymentRef || ! $challenge) {
            $this->fail('Nagad refused to start the payment (check the sandbox keys).');
        }

        $complete = ['merchantId' => $cfg['merchant_id'], 'orderId' => $order->order_no, 'currencyCode' => '050', 'amount' => $order->total, 'challenge' => $challenge];
        $res = $this->http()->post($cfg['base_url'].'/check-out/complete/'.$paymentRef, [
            'sensitiveData' => $this->encrypt($complete, $cfg),
            'signature' => $this->sign($complete, $cfg),
            'merchantCallbackURL' => PaymentManager::callbackUrl('nagad', $order->order_no),
        ]);

        if (! $res->json('callBackUrl')) {
            $this->fail('Nagad did not return a payment page: '.($res->json('message') ?? 'HTTP '.$res->status()));
        }

        return new PaymentInitiation($res->json('callBackUrl'), $paymentRef);
    }

    public function verify(Order $order, array $payload): PaymentResult
    {
        $cfg = $this->config('nagad', 'Nagad');
        $ref = $payload['payment_ref_id'] ?? null;

        if (! $ref) {
            return new PaymentResult(false, null, 'The payment was not completed.');
        }

        $res = $this->http()->get($cfg['base_url'].'/verify/payment/'.$ref);

        $ok = $res->json('status') === 'Success'
            && $res->json('orderId') === $order->order_no
            && abs((float) $res->json('amount') - (float) $order->total) < 0.005;

        return $ok
            ? new PaymentResult(true, (string) ($res->json('issuerPaymentRefNo') ?: $ref))
            : new PaymentResult(false, null, 'Nagad did not confirm this payment.');
    }
}
