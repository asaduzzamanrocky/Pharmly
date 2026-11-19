<?php

namespace App\Services\Messaging\Sms;

/** What a gateway is asked to send. `reference` is our own id, so a provider that echoes it back lets a delivery report find the message. */
final class SmsRequest
{
    public function __construct(public readonly string $phone, public readonly string $text, public readonly string $reference) {}
}
