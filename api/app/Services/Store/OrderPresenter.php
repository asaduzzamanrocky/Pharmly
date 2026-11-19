<?php

namespace App\Services\Store;

use App\Models\Order;
use App\Models\OrderItem;
use App\Models\Prescription;

/** The JSON shape of an online order, for the customer (storefront) and for staff (admin). */
class OrderPresenter
{
    /** What a Manager may see of a prescription order. */
    public static function restricted(Order $order): array
    {
        return [
            'id' => $order->id,
            'order_no' => $order->order_no,
            'status' => $order->status,
            'total' => $order->total,
            'requires_prescription' => true,
            'restricted' => true,
        ];
    }

    public static function toArray(Order $order, bool $staff = false): array
    {
        $order->loadMissing(['items', 'delivery', 'prescriptions']);

        $data = [
            'id' => $order->id,
            'order_no' => $order->order_no,
            'status' => $order->status,
            'placed_at' => $order->created_at->toIso8601String(),
            'prices_include_vat' => (bool) $order->prices_include_vat,
            'subtotal' => $order->subtotal,
            'tax_total' => $order->tax_total,
            'delivery_fee' => $order->delivery_fee,
            'total' => $order->total,
            'payment' => [
                'method' => $order->payment_method,
                'status' => $order->payment_status,
                'reference' => $order->payment_reference,
            ],
            'delivery_option' => $order->delivery_option,
            'address' => $order->delivery_option === 'delivery' ? [
                'recipient_name' => $order->ship_name,
                'recipient_phone' => $order->ship_phone,
                'address_line' => $order->ship_address,
                'area' => $order->ship_area,
                'city' => $order->ship_city,
            ] : null,
            'note' => $order->note,
            'requires_prescription' => $order->requires_prescription,
            'items' => $order->items->map(fn (OrderItem $i) => [
                'id' => $i->id,
                'medicine_id' => $i->medicine_id,
                'name' => $i->medicine_name,
                'sale_unit' => $i->sale_unit,
                'quantity' => $i->quantity,
                'base_qty' => $i->base_qty,
                'unit_price' => $i->unit_price,
                'tax_amount' => $i->tax_amount,
                'line_total' => $i->line_total,
                'requires_prescription' => $i->requires_prescription,
            ])->values()->all(),
            'delivery' => $order->delivery ? [
                'courier' => $order->delivery->courier,
                'tracking_no' => $order->delivery->tracking_no,
                'status' => $order->delivery->status,
            ] : null,
            'prescriptions' => $order->prescriptions->map(fn (Prescription $p) => [
                'id' => $p->id,
                'status' => $p->status,
                'doctor_name' => $p->doctor_name,
                'issued_date' => $p->issued_date?->toDateString(),
                'uploaded_at' => $p->created_at->toIso8601String(),
                'reject_reason' => $p->reject_reason,
            ])->values()->all(),
            // The storefront shows an upload box while a prescription order has nothing usable on file.
            'needs_prescription_upload' => $order->status === Order::ON_HOLD
                && ! $order->prescriptions->contains(fn ($p) => $p->status !== 'rejected'),
            'timeline' => [
                'placed' => $order->created_at->toIso8601String(),
                'confirmed' => $order->confirmed_at?->toIso8601String(),
                'packed' => $order->packed_at?->toIso8601String(),
                'shipped' => $order->shipped_at?->toIso8601String(),
                'delivered' => $order->delivered_at?->toIso8601String(),
                'cancelled' => $order->cancelled_at?->toIso8601String(),
            ],
            'cancel_reason' => $order->cancel_reason,
            'can_cancel' => in_array($order->status, [Order::PENDING, Order::ON_HOLD], true),
            'can_pay' => $order->payment_method !== 'cod'
                && in_array($order->payment_status, ['unpaid', 'failed'], true)
                && in_array($order->status, [Order::PENDING, Order::ON_HOLD], true),
        ];

        if ($staff) {
            $order->loadMissing(['customer:id,name,phone', 'confirmedBy:id,name', 'items.allocations.batch:id,batch_no,expiry_date']);
            $data['customer'] = ['id' => $order->customer->id, 'name' => $order->customer->name, 'phone' => $order->customer->phone];
            $data['confirmed_by'] = $order->confirmedBy?->name;
            $order->loadMissing('refund.user:id,name');
            $data['refund'] = $order->refund ? [
                'amount' => $order->refund->amount,
                'method' => $order->refund->method,
                'reference' => $order->refund->reference,
                'note' => $order->refund->note,
                'by' => $order->refund->user?->name,
                'at' => $order->refund->refunded_at->toIso8601String(),
            ] : null;
            $data['batches'] = $order->items->flatMap(fn (OrderItem $i) => $i->allocations->map(fn ($a) => [
                'item' => $i->medicine_name,
                'batch_no' => $a->batch->batch_no,
                'expiry_date' => $a->batch->expiry_date->toDateString(),
                'base_qty' => $a->base_qty,
            ]))->values()->all();
        }

        return $data;
    }
}
