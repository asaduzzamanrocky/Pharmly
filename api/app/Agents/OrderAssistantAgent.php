<?php

namespace App\Agents;

use App\Models\AgentTask;
use App\Models\Batch;
use App\Models\Order;
use App\Models\User;
use App\Services\Store\OrderService;

/**
 * When an online order is ready for staff (pending, and paid if it was paid online): checks the stock, works out which
 * batches the order would be picked from (earliest expiry first) and proposes confirming it. Approving runs the normal
 * "confirm order" step, which takes the stock; the courier is booked later when the order is packed.
 * Orders that wait for a prescription (on hold) get nothing until the pharmacist has verified it.
 */
class OrderAssistantAgent extends Agent
{
    public function key(): string
    {
        return 'order_assistant';
    }

    public function label(): string
    {
        return 'Order assistant';
    }

    public function description(): string
    {
        return 'For each new online order, checks stock, drafts the batch picking and suggests confirming it.';
    }

    public function systemPrompt(): string
    {
        return 'You write one short plain sentence for pharmacy staff about an online order, using only the facts you are given. '
            .'Never give medical or dosing advice.';
    }

    public function approverRoles(): array
    {
        return ['Admin', 'Manager', 'Pharmacist'];
    }

    /** Triggered with the order id. */
    public function assist(int $orderId): void
    {
        $order = Order::with(['items.medicine', 'customer'])->find($orderId);

        if (! $order || $order->status !== Order::PENDING) {
            return;
        }
        // Paid online orders can only be confirmed once paid: look again when the payment arrives.
        if ($order->payment_method !== 'cod' && $order->payment_status !== 'paid') {
            return;
        }

        $picks = [];
        $short = [];
        foreach ($order->items as $item) {
            $left = $item->base_qty;
            $lines = [];
            foreach (Batch::where('medicine_id', $item->medicine_id)->sellable()->fefo()->get() as $b) {
                if ($left <= 0) {
                    break;
                }
                $take = min($left, $b->qty_available);
                $lines[] = "$take from batch {$b->batch_no} (expires {$b->expiry_date->toDateString()})";
                $left -= $take;
            }
            if ($left > 0) {
                $short[] = "{$item->medicine_name}: {$left} short of {$item->base_qty} in the smallest unit";
            }
            $picks[] = "{$item->medicine_name} x {$item->quantity} {$item->sale_unit}: ".($lines ? implode(', ', $lines) : 'no stock');
        }

        $delivery = $order->delivery_option === 'delivery'
            ? 'Home delivery to '.trim("{$order->ship_area}, {$order->ship_city}", ', ').'. Courier: '.config('store.couriers.default', 'manual').' (booked when the order is packed).'
            : 'The customer collects it in the shop.';
        $payment = $order->payment_method === 'cod' ? 'Cash on delivery.' : 'Already paid online.';
        $facts = "Order {$order->order_no} for {$order->customer->name}, total {$order->total} BDT. $payment $delivery";

        if ($short) {
            $this->tasks->propose($this->key(), 'info', "Not enough stock for order {$order->order_no}",
                $this->runner->ask($this, "Say in one plain sentence that this order cannot be fully picked. $facts Shortages: ".implode('; ', $short).'.'),
                ['order_id' => $order->id, 'display' => array_merge($short, ['Contact the customer or order more stock; the order stays pending.'])],
                ['order_id' => $order->id], $order, "order:{$order->id}:shortage");

            return;
        }

        $this->tasks->propose($this->key(), 'confirm_order', "Confirm order {$order->order_no}",
            $this->runner->ask($this, "Say in one plain sentence that this order is ready to be confirmed. $facts"),
            ['order_id' => $order->id, 'display' => array_merge(['Confirm the order and take the stock from these batches (earliest expiry first):'], $picks, [$delivery, $payment])],
            ['order_id' => $order->id], $order, "order:{$order->id}");
    }

    public function execute(AgentTask $task, User $by): array
    {
        if ($task->type !== 'confirm_order') {
            return ['acknowledged' => true];
        }

        $order = app(OrderService::class)->confirm(Order::findOrFail($task->proposal['order_id']), $by);

        return ['order_no' => $order->order_no, 'status' => $order->status];
    }
}
