<?php

namespace App\Services\Payments;

use App\Models\Order;

/** A way for an online customer to pay. Drivers only ever talk to the gateway's sandbox. */
interface PaymentProvider
{
    public function key(): string;

    /** Start a payment. For gateways this returns the page to send the customer to. */
    public function initiate(Order $order): PaymentInitiation;

    /**
     * Ask the gateway whether the customer really paid (never trust the browser's word).
     *
     * @param  array<string,mixed>  $payload  what the gateway sent back to the callback
     */
    public function verify(Order $order, array $payload): PaymentResult;
}
