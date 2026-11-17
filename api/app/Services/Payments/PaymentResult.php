<?php

namespace App\Services\Payments;

final class PaymentResult
{
    public function __construct(
        public readonly bool $paid,
        public readonly ?string $reference = null,
        public readonly ?string $message = null,
    ) {}
}
