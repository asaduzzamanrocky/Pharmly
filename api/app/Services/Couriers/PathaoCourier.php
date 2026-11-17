<?php

namespace App\Services\Couriers;

use App\Models\Order;
use Illuminate\Support\Facades\Http;

/** Pathao sandbox driver. Not yet run against their live sandbox: check the field names against their docs. */
class PathaoCourier extends HttpCourier
{
    public function key(): string
    {
        return 'pathao';
    }

    public function book(Order $order, ?string $trackingNo = null): CourierBooking
    {
        $cfg = $this->config('pathao', 'Pathao');

        $token = Http::acceptJson()->asJson()->timeout(20)->post($cfg['base_url'].'/aladdin/api/v1/issue-token', [
            'client_id' => $cfg['client_id'],
            'client_secret' => $cfg['client_secret'],
            'username' => $cfg['username'],
            'password' => $cfg['password'],
            'grant_type' => 'password',
        ])->json('access_token');

        if (! $token) {
            $this->failed('Pathao', 'login was refused');
        }

        $res = Http::withToken($token)->acceptJson()->asJson()->timeout(20)
            ->post($cfg['base_url'].'/aladdin/api/v1/orders', [
                'store_id' => (int) $cfg['store_id'],
                'merchant_order_id' => $order->order_no,
                'recipient_name' => $order->ship_name,
                'recipient_phone' => $order->ship_phone,
                'recipient_address' => $this->address($order),
                'delivery_type' => 48,        // normal delivery
                'item_type' => 2,             // parcel
                'item_quantity' => max(1, (int) $order->items()->count()),
                'item_weight' => 0.5,
                'amount_to_collect' => $this->cashToCollect($order),
                'special_instruction' => $order->note,
            ]);

        $consignment = $res->json('data.consignment_id');
        if (! $res->successful() || ! $consignment) {
            $this->failed('Pathao', (string) ($res->json('message') ?? 'HTTP '.$res->status()));
        }

        // Pathao tracks by the consignment id.
        return new CourierBooking('pathao', (string) $consignment, (string) $consignment, 'booked', $res->json());
    }
}
