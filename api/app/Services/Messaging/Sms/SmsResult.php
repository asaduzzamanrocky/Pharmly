<?php

namespace App\Services\Messaging\Sms;

/** What the provider answered for an accepted message. */
final class SmsResult
{
    public function __construct(public readonly ?string $providerMessageId, public readonly string $providerStatus = 'accepted') {}
}
