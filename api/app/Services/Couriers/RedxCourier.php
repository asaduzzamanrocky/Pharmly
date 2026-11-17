<?php

namespace App\Services\Couriers;

use App\Models\Order;
use Illuminate\Support\Facades\Http;

/** RedX sandbox driver. Not yet run against their live sandbox: check the field names against their docs. */
class RedxCourier extends HttpCourier
{
    public function key(): string
    {
        return 'redx';
    }

    public function book(Order $order, ?string $trackingNo = null): CourierBooking
    {
        $cfg = $this->config('redx', 'RedX');
        $http = Http::withHeaders(['API-ACCESS-TOKEN' => 'Bearer '.$cfg['access_token']])->acceptJson()->timeout(20);

        // RedX wants its own delivery-area id: find it by the area name the customer typed.
        $areas = $http->get($cfg['base_url'].'/areas', ['district_name' => $order->ship_city])->json('areas') ?? [];
        $area = collect($areas)->first(fn ($a) => mb_strtolower($a['name'] ?? '') === mb_strtolower((string) $order->ship_area));
        if (! $area) {
            $this->failed('RedX', "area {$order->ship_area} not found in {$order->ship_city}");
        }

        $res = $http->asJson()->post($cfg['base_url'].'/parcel', [
            'customer_name' => $order->ship_name,
            'customer_phone' => $order->ship_phone,
            'delivery_area' => $area['name'],
            'delivery_area_id' => $area['id'],
            'customer_address' => $this->address($order),
            'merchant_invoice_id' => $order->order_no,
            'cash_collection_amount' => (string) $this->cashToCollect($order),
            'parcel_weight' => 500,
            'value' => (int) round((float) $order->total),
        ]);

        $tracking = $res->json('tracking_id');
        if (! $res->successful() || ! $tracking) {
            $this->failed('RedX', (string) ($res->json('message') ?? 'HTTP '.$res->status()));
        }

        return new CourierBooking('redx', (string) $tracking, (string) $tracking, 'booked', $res->json());
    }
}
