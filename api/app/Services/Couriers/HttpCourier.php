<?php

namespace App\Services\Couriers;

use App\Models\Order;
use Illuminate\Validation\ValidationException;

/** Shared bits of the courier drivers that call a courier's SANDBOX API. */
abstract class HttpCourier implements CourierProvider
{
    protected function config(string $key, string $name): array
    {
        $cfg = config("store.couriers.$key");
        foreach ($cfg as $k => $v) {
            if ($k !== 'base_url' && ($v === null || $v === '')) {
                throw ValidationException::withMessages(['courier' => __(':name sandbox is not configured (missing :k in .env).', ['name' => $name, 'k' => $k])]);
            }
        }

        return $cfg;
    }

    protected function failed(string $name, string $detail): never
    {
        throw ValidationException::withMessages(['courier' => __(':name could not book this parcel: :detail', ['name' => $name, 'detail' => $detail])]);
    }

    /** Cash the rider must collect: the whole total for unpaid cash-on-delivery orders, otherwise nothing. */
    protected function cashToCollect(Order $order): int
    {
        return $order->payment_method === 'cod' && $order->payment_status !== 'paid' ? (int) round((float) $order->total) : 0;
    }

    protected function address(Order $order): string
    {
        return implode(', ', array_filter([$order->ship_address, $order->ship_area, $order->ship_city]));
    }
}
