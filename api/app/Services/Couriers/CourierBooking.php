<?php

namespace App\Services\Couriers;

final class CourierBooking
{
    public function __construct(
        public readonly string $courier,
        public readonly ?string $trackingNo,
        public readonly ?string $consignmentId = null,
        public readonly string $status = 'booked',
        public readonly array $payload = [],
    ) {}
}
