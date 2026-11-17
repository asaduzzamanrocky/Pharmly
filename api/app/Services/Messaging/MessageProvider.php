<?php

namespace App\Services\Messaging;

/** Sends SMS / WhatsApp messages (OTP codes, order updates). Real gateways are added later. */
interface MessageProvider
{
    public function send(string $phone, string $message): void;
}
