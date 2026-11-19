<?php

namespace App\Services\Payments;

use Illuminate\Validation\ValidationException;

class PaymentManager
{
    /** @return array<int,string> */
    public function keys(): array
    {
        return ['cod', 'bkash', 'nagad', 'sslcommerz'];
    }

    public function for(string $key): PaymentProvider
    {
        return match ($key) {
            'cod' => new CashOnDelivery,
            'sslcommerz' => new SslCommerzProvider,
            'bkash' => new BkashProvider,
            'nagad' => new NagadProvider,
            default => throw ValidationException::withMessages(['payment_method' => __('Unknown payment method :key.', ['key' => $key])]),
        };
    }

    /** Where the gateway sends the customer's browser back to (our API, which then forwards to the storefront). */
    public static function callbackUrl(string $key, string $orderNo): string
    {
        return route('store.payments.callback', ['provider' => $key]).'?order='.urlencode($orderNo);
    }
}
