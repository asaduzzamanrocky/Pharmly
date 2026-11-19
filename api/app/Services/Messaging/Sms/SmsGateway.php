<?php

namespace App\Services\Messaging\Sms;

/**
 * The provider-specific part of sending SMS. One class per provider, written from that provider's official documentation (endpoint, fields,
 * authentication, response codes). It must:
 *  - read its settings only from config('sms.*') (which comes from .env);
 *  - throw SmsTransientException for things worth retrying (timeout, 5xx, "try again later", rate limited) and SmsPermanentException for the
 *    rest (bad number, bad credentials, rejected sender, no balance);
 *  - never write a full phone number, a message text or an API key to a log or into an exception message.
 */
interface SmsGateway
{
    /** Short lower-case name, as used in SMS_GATEWAY. */
    public function name(): string;

    /** @throws SmsTransientException|SmsPermanentException */
    public function send(SmsRequest $request): SmsResult;

    /**
     * The balance the provider reports, or null when the provider has no balance call.
     *
     * @throws SmsTransientException|SmsPermanentException
     */
    public function balance(): ?SmsBalance;
}
