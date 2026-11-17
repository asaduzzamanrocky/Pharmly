<?php

namespace App\Services\Payments;

use Illuminate\Validation\ValidationException;

/** Shared helpers for the sandbox gateway drivers. */
abstract class GatewayProvider implements PaymentProvider
{
    /** @return array<string,mixed> the driver's config, refusing to run while keys are missing */
    protected function config(string $key, string $name): array
    {
        $cfg = config("store.payments.$key");
        foreach ($cfg as $k => $v) {
            if ($k !== 'base_url' && ($v === null || $v === '')) {
                $this->fail("$name sandbox is not configured (missing $k in .env).");
            }
        }

        return $cfg;
    }

    protected function fail(string $message): never
    {
        throw ValidationException::withMessages(['payment' => $message]);
    }
}
