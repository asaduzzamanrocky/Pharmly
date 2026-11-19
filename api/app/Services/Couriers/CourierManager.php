<?php

namespace App\Services\Couriers;

use Illuminate\Validation\ValidationException;

class CourierManager
{
    /** @return array<int,string> */
    public function keys(): array
    {
        return ['manual', 'steadfast', 'pathao', 'redx'];
    }

    public function for(?string $key = null): CourierProvider
    {
        $key = $key ?: config('store.couriers.default', 'manual');

        return match ($key) {
            'manual' => new ManualCourier,
            'steadfast' => new SteadfastCourier,
            'pathao' => new PathaoCourier,
            'redx' => new RedxCourier,
            default => throw ValidationException::withMessages(['courier' => __('Unknown courier :key.', ['key' => $key])]),
        };
    }
}
