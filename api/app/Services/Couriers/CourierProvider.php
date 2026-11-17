<?php

namespace App\Services\Couriers;

use App\Models\Order;

/** A delivery company. Drivers book a parcel and return its tracking number. */
interface CourierProvider
{
    public function key(): string;

    /** @param string|null $trackingNo only used by the "manual" driver (staff type it in) */
    public function book(Order $order, ?string $trackingNo = null): CourierBooking;
}
