<?php

namespace App\Services\Payments;

use App\Agents\AgentTriggers;
use App\Models\Order;
use Illuminate\Validation\ValidationException;

/**
 * Records a payment the GATEWAY ITSELF confirmed (PaymentProvider::verify). Used by the browser callback and by provider notifications; nothing a
 * caller sends is ever trusted on its own.
 */
class PaymentRecorder
{
    public function __construct(private PaymentManager $payments) {}

    /**
     * @param  array<string,mixed>  $payload  what the gateway sent
     * @param  bool  $markFailure  the browser callback records a failed attempt; a notification never does
     * @return string paid | already_paid | cancelled | not_paid | error
     */
    public function verifyAndRecord(Order $order, string $provider, array $payload, bool $markFailure = true): string
    {
        if ($order->payment_status === 'paid') {
            return 'already_paid';
        }
        // Do not accept money for an order that has since been cancelled.
        if ($order->status === Order::CANCELLED) {
            return 'cancelled';
        }
        try {
            $result = $this->payments->for($provider)->verify($order, $payload);
        } catch (ValidationException) {
            return 'error';
        }
        if ($result->paid) {
            $order->update(['payment_status' => 'paid', 'payment_reference' => $result->reference ?? $order->payment_reference]);
            if ($order->status === Order::PENDING) {
                AgentTriggers::orderPending($order);
            }

            return 'paid';
        }
        if ($markFailure) {
            $order->update(['payment_status' => 'failed']);
        }

        return 'not_paid';
    }
}
