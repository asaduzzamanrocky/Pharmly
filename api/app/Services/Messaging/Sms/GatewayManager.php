<?php

namespace App\Services\Messaging\Sms;

/**
 * Finds the gateway class for SMS_GATEWAY. The list is EMPTY until a provider class has been written from the provider's official documentation:
 * add one line `'name' => NameGateway::class`. A test (or a future provider) can also bind SmsGateway in the container.
 */
class GatewayManager
{
    /** @var array<string,class-string<SmsGateway>> */
    public const GATEWAYS = [];

    public function gateway(): SmsGateway
    {
        if (app()->bound(SmsGateway::class)) {
            return app(SmsGateway::class);
        }
        $name = (string) config('sms.gateway');
        if ($name === '') {
            throw new SmsNotConfigured('SMS_GATEWAY is not set.');
        }
        $class = self::GATEWAYS[$name] ?? null;
        if (! $class) {
            throw new SmsNotConfigured("No SMS gateway named \"$name\" has been written yet.");
        }

        return app($class);
    }

    /** Is everything needed to send configured (name, URL, key, sender ID, and a gateway class)? @return list<string> what is missing */
    public function missing(): array
    {
        $missing = [];
        foreach (['url' => 'SMS_API_URL', 'api_key' => 'SMS_API_KEY', 'sender_id' => 'SMS_SENDER_ID'] as $key => $env) {
            if (trim((string) config("sms.$key")) === '') {
                $missing[] = $env;
            }
        }
        try {
            $this->gateway();
        } catch (SmsNotConfigured $e) {
            $missing[] = $e->getMessage();
        }

        return $missing;
    }
}
