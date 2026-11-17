<?php

namespace App\Services\Couriers;

use App\Models\Order;

/** Default driver: the shop's own rider or any courier handled by hand. Staff may type a tracking number. */
class ManualCourier implements CourierProvider
{
    public function key(): string
    {
        return 'manual';
    }

    public function book(Order $order, ?string $trackingNo = null): CourierBooking
    {
        $tracking = trim((string) $trackingNo) ?: 'MAN-'.$order->order_no;

        return new CourierBooking('manual', $tracking, null, 'booked', ['note' => 'Handled by hand']);
    }
}
