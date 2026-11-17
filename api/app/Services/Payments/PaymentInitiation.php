<?php

namespace App\Services\Payments;

final class PaymentInitiation
{
    public function __construct(
        public readonly ?string $redirectUrl = null,
        public readonly ?string $reference = null,
    ) {}
}
