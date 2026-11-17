<?php

namespace App\Services\Couriers;

use App\Models\Order;
use Illuminate\Support\Facades\Http;

/** Steadfast driver. Not yet run against their live sandbox: check the field names against their docs. */
class SteadfastCourier extends HttpCourier
{
    public function key(): string
    {
        return 'steadfast';
    }

    public function book(Order $order, ?string $trackingNo = null): CourierBooking
    {
        $cfg = $this->config('steadfast', 'Steadfast');

        $res = Http::withHeaders(['Api-Key' => $cfg['api_key'], 'Secret-Key' => $cfg['secret_key']])
            ->acceptJson()->asJson()->timeout(20)
            ->post($cfg['base_url'].'/create_order', [
                'invoice' => $order->order_no,
                'recipient_name' => $order->ship_name,
                'recipient_phone' => $order->ship_phone,
                'recipient_address' => $this->address($order),
                'cod_amount' => $this->cashToCollect($order),
                'note' => $order->note,
            ]);

        $c = $res->json('consignment');
        if (! $res->successful() || ! $c) {
            $this->failed('Steadfast', (string) ($res->json('message') ?? 'HTTP '.$res->status()));
        }

        return new CourierBooking('steadfast', $c['tracking_code'] ?? null, (string) ($c['consignment_id'] ?? ''), 'booked', $res->json());
    }
}
