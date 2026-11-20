<?php

namespace App\Http\Controllers\Store;

use App\Http\Controllers\Controller;
use App\Models\Order;
use App\Services\Store\OrderInvoice;
use App\Support\BdPhone;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\URL;

/**
 * Order tracking without a login: the customer gives the order number AND the phone number the order was placed with (or delivered to).
 * Anything that does not match - an unknown number, a wrong phone, a badly written phone - gets the SAME answer, so nobody can find out which
 * order numbers exist. It is rate-limited (see the "track" limiter). Only what a customer needs is returned: status, items, delivery details
 * (area, not the street), courier tracking and a short-lived link to the invoice. Never a prescription, a note or a payment reference.
 */
class TrackController extends Controller
{
    private const NOT_FOUND = 'We could not find an order with that number and phone. Check both and try again.';

    /** POST /api/store/orders/track {order_no, phone} */
    public function show(Request $request): JsonResponse
    {
        $data = $request->validate(['order_no' => ['required', 'string', 'max:40'], 'phone' => ['required', 'string', 'max:30']]);
        $orderNo = strtoupper(trim($data['order_no']));
        $phone = BdPhone::normalize($data['phone']);

        $order = Order::query()->with(['customer:id,name,phone', 'items', 'delivery'])->where('order_no', $orderNo)->first();

        // Both numbers are always compared, so a wrong order number and a wrong phone take the same path.
        $known = array_filter([BdPhone::normalize($order?->customer?->phone), BdPhone::normalize($order?->ship_phone)]);
        $match = false;
        foreach ($known as $k) {
            $match = hash_equals($k, (string) $phone) || $match;
        }
        if (! $order || ! $phone || ! $match) {
            return response()->json(['message' => __(self::NOT_FOUND)], 404);
        }

        $d = $order->delivery;
        $cancelled = $order->status === Order::CANCELLED;

        return response()->json([
            'order_no' => $order->order_no,
            'status' => $order->status,
            'placed_at' => $order->created_at->toIso8601String(),
            'payment_method' => $order->payment_method,
            'payment_status' => $order->payment_status,
            'needs_prescription' => (bool) $order->requires_prescription && $order->status === Order::ON_HOLD,
            'items' => $order->items->map(fn ($i) => ['name' => $i->medicine_name, 'quantity' => (int) $i->quantity, 'sale_unit' => $i->sale_unit, 'line_total' => $i->line_total])->all(),
            'subtotal' => $order->subtotal,
            'delivery_fee' => $order->delivery_fee,
            'total' => $order->total,
            'delivery' => [
                'option' => $order->delivery_option,
                // the area and district only: the street address is not shown to someone who only knows a phone number
                'area' => $order->delivery_option === 'delivery' ? ($order->ship_area ?: null) : null,
                'district' => $order->delivery_option === 'delivery' ? ($order->ship_district ?: $order->ship_city ?: null) : null,
                'zone' => $order->delivery_zone_name,
                'estimated_time' => $order->delivery_eta,
                'courier' => $d?->courier,
                'tracking_no' => $d?->tracking_no,
                'courier_status' => $d?->status,
            ],
            'timeline' => array_filter([
                'confirmed_at' => $order->confirmed_at?->toIso8601String(), 'packed_at' => $order->packed_at?->toIso8601String(), 'shipped_at' => $order->shipped_at?->toIso8601String(),
                'delivered_at' => $order->delivered_at?->toIso8601String(), 'cancelled_at' => $order->cancelled_at?->toIso8601String(),
            ]),
            'invoice_url' => $cancelled ? null : URL::temporarySignedRoute('store.track.invoice', now()->addMinutes(15), ['order' => $order->id], absolute: false),
        ], 200, ['Cache-Control' => 'no-store']);
    }

    /** GET /api/store/track/invoice/{order} - only with the signed link that tracking handed out (15 minutes). */
    public function invoice(Request $request, int $order, OrderInvoice $invoice): Response
    {
        $o = Order::findOrFail($order);
        abort_if($o->status === Order::CANCELLED, 404);

        return response($invoice->pdf($o), 200, [
            'Content-Type' => 'application/pdf',
            'Content-Disposition' => 'inline; filename="invoice-'.$o->order_no.'.pdf"',
            'Cache-Control' => 'private, no-store',
        ]);
    }
}
