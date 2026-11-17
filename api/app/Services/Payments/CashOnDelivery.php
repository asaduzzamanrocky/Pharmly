<?php

namespace App\Services\Payments;

use App\Models\Order;

/** Pay the rider (or the counter, for pickup). The order is marked paid when it is delivered. */
class CashOnDelivery implements PaymentProvider
{
    public function key(): string
    {
        return 'cod';
    }

    public function initiate(Order $order): PaymentInitiation
    {
        return new PaymentInitiation;
    }

    public function verify(Order $order, array $payload): PaymentResult
    {
        return new PaymentResult(false, null, 'Cash on delivery is settled when the order is delivered.');
    }
}
