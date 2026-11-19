<?php

namespace App\Services\Messaging\Sms;

/** The provider's balance: an amount in the provider's own unit (usually BDT) or an SMS count. */
final class SmsBalance
{
    public function __construct(public readonly float $amount, public readonly string $unit = 'BDT') {}
}
