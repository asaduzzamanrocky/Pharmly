<?php

namespace App\Services\Store;

use App\Agents\AgentTriggers;
use App\Models\Customer;
use App\Models\Delivery;
use App\Models\DeliveryPartner;
use App\Models\Location;
use App\Models\Medicine;
use App\Models\Order;
use App\Models\OrderItem;
use App\Models\OrderItemAllocation;
use App\Models\OrderRefund;
use App\Models\StoreAccount;
use App\Models\User;
use App\Services\AuditLogger;
use App\Services\BusinessSettings;
use App\Services\ControlledList;
use App\Services\Couriers\CourierManager;
use App\Services\DeliveryCharges;
use App\Services\StockService;
use App\Support\BranchContext;
use App\Support\Money;
use App\Support\Vat;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Online orders. Prices are always worked out here from the medicine records, never taken from
 * the customer. Stock is only reserved (taken from batches, FEFO) when staff confirm the order.
 */
class OrderService
{
    public function __construct(
        private StockService $stock,
        private StoreCatalogue $catalogue,
        private BusinessSettings $settings,
        private CourierManager $couriers,
    ) {}

    /**
     * Work out lines and totals for a cart, or explain what is wrong with it.
     *
     * @param  array<int,array{medicine_id:int,sale_unit:string,quantity:int}>  $items
     * @return array{lines:array<int,array<string,mixed>>,subtotal:int,tax:int,delivery_fee:int,total:int,requires_prescription:bool,prices_include_vat:bool}
     */
    public function quote(array $items, string $deliveryOption, array $where = []): array
    {
        $medicines = Medicine::with('generic')->whereIn('id', collect($items)->pluck('medicine_id'))->get()->keyBy('id');
        $stock = $this->catalogue->stockFor($medicines->keys());
        $rxEnabled = $this->catalogue->rxEnabled();
        $includeVat = $this->settings->pricesIncludeVat();

        $errors = [];
        $lines = [];
        $needed = [];   // base units per medicine across all lines, so two lines cannot oversell together
        $subtotal = $tax = 0;
        $rx = false;

        foreach ($items as $i => $item) {
            $m = $medicines->get($item['medicine_id']);
            $key = "items.$i.medicine_id";

            $isControlled = $m && app(ControlledList::class)->isControlledMedicine($m);
            if (! $m || ! $m->is_active || ! $m->is_online || $isControlled || app(ControlledList::class)->isBlockedOnline($m)) {
                $errors[$key] = $m && $isControlled
                    ? 'Controlled medicines cannot be ordered online.'
                    : 'This product is not available online.';

                continue;
            }

            $sizes = $m->saleUnitSizes();
            if (! isset($sizes[$item['sale_unit']])) {
                $errors["items.$i.sale_unit"] = "{$m->name} is not sold by the {$item['sale_unit']}.";

                continue;
            }

            if ($m->requires_prescription && ! $rxEnabled) {
                $errors[$key] = "{$m->name} needs a prescription and cannot be ordered online yet.";

                continue;
            }

            $size = $sizes[$item['sale_unit']];
            $base = $size * (int) $item['quantity'];
            $needed[$m->id] = ($needed[$m->id] ?? 0) + $base;

            if ($needed[$m->id] > ($stock[$m->id] ?? 0)) {
                $errors["items.$i.quantity"] = "Not enough stock of {$m->name}.";

                continue;
            }

            ['net' => $line, 'tax' => $lineTax] = Vat::line(Money::toPaisa($m->selling_price), $base, $m->tax_rate, $includeVat);
            $subtotal += $line;
            $tax += $lineTax;
            $rx = $rx || $m->requires_prescription;

            $lines[] = [
                'medicine' => $m,
                'sale_unit' => $item['sale_unit'],
                'unit_size' => $size,
                'quantity' => (int) $item['quantity'],
                'base_qty' => $base,
                'line_total' => $line,
                'tax' => $lineTax,
            ];
        }

        if ($errors) {
            throw ValidationException::withMessages($errors);
        }

        // Delivery: with zones switched on the charge comes from the zone and rate of the address (or the order is refused); otherwise the flat fee.
        $delivery = null;
        $charges = app(DeliveryCharges::class);
        if ($deliveryOption === 'delivery' && $charges->enabled()) {
            $delivery = $charges->quote($where['district_id'] ?? null, $where['area_id'] ?? null, (int) array_sum(array_column($lines, 'quantity')), $subtotal + $tax);
            if (! $delivery['deliverable']) {
                throw ValidationException::withMessages(['delivery_area' => $delivery['message']]);
            }
            $fee = $delivery['charge'];
        } else {
            $fee = $deliveryOption === 'delivery' ? Money::toPaisa($this->settings->all()['delivery_fee']) : 0;
        }

        return [
            'lines' => $lines,
            'subtotal' => $subtotal,
            'tax' => $tax,
            'delivery_fee' => $fee,
            'delivery' => $delivery,
            'total' => $subtotal + $tax + $fee,
            'requires_prescription' => $rx,
            'prices_include_vat' => $includeVat,
        ];
    }

    /** @param array<string,mixed> $data validated checkout data */
    public function place(StoreAccount $account, array $data): Order
    {
        return DB::transaction(function () use ($account, $data) {
            $quote = $this->quote($data['items'], $data['delivery_option'], $data['delivery_option'] === 'delivery' ? (array) ($data['address'] ?? []) : []);
            $ship = $data['delivery_option'] === 'delivery' ? $data['address'] : [];
            $zone = $quote['delivery'];
            if ($zone && ! $zone['cod_allowed'] && $data['payment_method'] === 'cod') {
                throw ValidationException::withMessages(['payment_method' => __('Cash on delivery is not available for this area. Please pay online or choose store pickup.')]);
            }
            // The place the customer picked (zones on): the names come from the locations, not from typed text.
            [$shipDistrict, $shipArea] = $zone ? app(DeliveryCharges::class)->locations($ship['district_id'] ?? null, $ship['area_id'] ?? null) : [null, null];
            $shipDivision = $shipDistrict ? Location::query()->whereKey($shipDistrict->parent_id)->value('name') : null;

            $order = Order::create([
                'order_no' => 'TMP-'.bin2hex(random_bytes(8)),
                'store_account_id' => $account->id,
                'branch_id' => app(BranchContext::class)->onlineId(),
                'customer_id' => $account->customer_id,      // the shop customer, once the phone is verified
                'status' => $quote['requires_prescription'] ? Order::ON_HOLD : Order::PENDING,
                'subtotal' => Money::fromPaisa($quote['subtotal']),
                'tax_total' => Money::fromPaisa($quote['tax']),
                'delivery_fee' => Money::fromPaisa($quote['delivery_fee']),
                'total' => Money::fromPaisa($quote['total']),
                'prices_include_vat' => $quote['prices_include_vat'],
                'payment_method' => $data['payment_method'],
                'payment_status' => 'unpaid',
                'delivery_option' => $data['delivery_option'],
                'ship_name' => $ship['recipient_name'] ?? null,
                'ship_phone' => isset($ship['recipient_phone']) ? Customer::normalizePhone($ship['recipient_phone']) : null,
                'ship_address' => $ship['address_line'] ?? null,
                'ship_area' => $shipArea?->name ?? ($ship['area'] ?? null),
                'ship_city' => $shipDistrict?->name ?? ($ship['city'] ?? null),
                'ship_division' => $shipDivision,
                'ship_district' => $shipDistrict?->name,
                'delivery_zone_id' => $zone['zone_id'] ?? null,
                'delivery_partner_id' => $zone['partner_id'] ?? null,
                'delivery_zone_name' => $zone['zone_name'] ?? null,
                'delivery_eta' => $zone['estimated_time'] ?? null,
                'note' => $data['note'] ?? null,
                'requires_prescription' => $quote['requires_prescription'],
            ]);

            $order->update(['order_no' => sprintf('ON-%s-%06d', now(config('app.shop_timezone'))->format('Ymd'), $order->id)]);

            foreach ($quote['lines'] as $l) {
                $m = $l['medicine'];
                OrderItem::create([
                    'order_id' => $order->id,
                    'medicine_id' => $m->id,
                    'medicine_name' => trim($m->name.' '.$m->strength),
                    'sale_unit' => $l['sale_unit'],
                    'unit_size' => $l['unit_size'],
                    'quantity' => $l['quantity'],
                    'base_qty' => $l['base_qty'],
                    'unit_price' => $m->selling_price,
                    'tax_rate' => $m->tax_rate,
                    'tax_amount' => Money::fromPaisa($l['tax']),
                    'line_total' => Money::fromPaisa($l['line_total']),
                    'requires_prescription' => $m->requires_prescription,
                ]);
            }

            if ($order->status === Order::PENDING) {
                AgentTriggers::orderPending($order);
            }

            return $order->load('items');
        });
    }

    /** Staff accept the order: stock is taken from the earliest-expiring batches. */
    public function confirm(Order $order, User $user): Order
    {
        return DB::transaction(function () use ($order, $user) {
            $order = Order::whereKey($order->id)->lockForUpdate()->firstOrFail();

            if ($order->status === Order::ON_HOLD) {
                $this->fail('This order is on hold until a pharmacist verifies the prescription.');
            }
            $this->requireStatus($order, [Order::PENDING], 'confirmed');

            if ($order->payment_method !== 'cod' && $order->payment_status !== 'paid') {
                $this->fail('This order must be paid online before it can be confirmed.');
            }

            foreach ($order->items()->with('medicine')->get() as $item) {
                if (app(ControlledList::class)->isBlockedOnline($item->medicine)) {
                    $this->fail("{$item->medicine_name} is a controlled medicine and cannot be sold online.");
                }

                $allocations = $this->stock->allocateFefo($item->medicine_id, $item->base_qty);
                if (! $allocations) {
                    $this->fail("Not enough unexpired stock of {$item->medicine_name} to confirm this order.");
                }

                foreach ($allocations as $a) {
                    $this->stock->issueForSale($a['batch'], $a['qty'], $order, $user, "Online order {$order->order_no}");
                    OrderItemAllocation::create(['order_item_id' => $item->id, 'batch_id' => $a['batch']->id, 'base_qty' => $a['qty']]);
                }
            }

            $order->update(['status' => Order::CONFIRMED, 'confirmed_by' => $user->id, 'confirmed_at' => now()]);

            return $order;
        });
    }

    public function pack(Order $order): Order
    {
        return DB::transaction(function () use ($order) {
            $order = Order::whereKey($order->id)->lockForUpdate()->firstOrFail();
            $this->requireStatus($order, [Order::CONFIRMED], 'packed');
            $order->update(['status' => Order::PACKED, 'packed_at' => now()]);

            return $order;
        });
    }

    /** Hand the parcel to a courier (the "manual" driver just records a tracking number). */
    public function ship(Order $order, ?string $courier, ?string $trackingNo): Order
    {
        return DB::transaction(function () use ($order, $courier, $trackingNo) {
            $order = Order::whereKey($order->id)->lockForUpdate()->firstOrFail();
            $this->requireStatus($order, [Order::PACKED], 'shipped');

            if ($order->delivery_option !== 'delivery') {
                $this->fail('Pickup orders are not shipped: mark them delivered when the customer collects them.');
            }

            // No courier chosen: use the one of the delivery partner of the zone the order was placed in (own riders = manual).
            $courier ??= $order->delivery_partner_id ? DeliveryPartner::query()->find($order->delivery_partner_id)?->courierKey() : null;
            $booking = $this->couriers->for($courier)->book($order->loadMissing('customer'), $trackingNo);

            Delivery::create([
                'order_id' => $order->id,
                'courier' => $booking->courier,
                'tracking_no' => $booking->trackingNo,
                'consignment_id' => $booking->consignmentId,
                'status' => $booking->status,
                'fee' => $order->delivery_fee,
                'payload' => $booking->payload,
                'booked_at' => now(),
            ]);

            $order->update(['status' => Order::SHIPPED, 'shipped_at' => now()]);

            return $order;
        });
    }

    /** Delivered to the customer, or collected in the shop. Cash on delivery is paid now. */
    public function deliver(Order $order): Order
    {
        return DB::transaction(function () use ($order) {
            $order = Order::whereKey($order->id)->lockForUpdate()->firstOrFail();
            $allowed = $order->delivery_option === 'pickup' ? [Order::PACKED] : [Order::SHIPPED];
            $this->requireStatus($order, $allowed, 'delivered');

            $order->update([
                'status' => Order::DELIVERED,
                'delivered_at' => now(),
                'payment_status' => $order->payment_method === 'cod' ? 'paid' : $order->payment_status,
            ]);
            $order->delivery?->update(['status' => 'delivered', 'delivered_at' => now()]);

            return $order;
        });
    }

    /** Cancel before the parcel leaves. Stock taken at confirmation goes back to the same batches. */
    public function cancel(Order $order, string $reason, ?User $user = null): Order
    {
        return DB::transaction(function () use ($order, $reason, $user) {
            $order = Order::whereKey($order->id)->lockForUpdate()->firstOrFail();
            $this->requireStatus($order, [Order::PENDING, Order::ON_HOLD, Order::CONFIRMED, Order::PACKED], 'cancelled');

            if ($order->holdsStock()) {
                foreach ($order->items()->with('allocations.batch')->get() as $item) {
                    foreach ($item->allocations as $a) {
                        $this->stock->returnToBatch($a->batch, $a->base_qty, $order, $user, "Online order {$order->order_no} cancelled");
                    }
                }
            }

            $order->update([
                'status' => Order::CANCELLED,
                'cancelled_at' => now(),
                'cancel_reason' => $reason,
                // Money already received online is not refunded by the system: staff see this and refund by hand.
                'payment_status' => $order->payment_status === 'paid' && $order->payment_method !== 'cod' ? 'refund_due' : $order->payment_status,
            ]);

            return $order;
        });
    }

    /**
     * Staff paid the customer back (outside the system: bKash, Nagad, card, bank or cash). Recorded as a
     * payment reversal of the whole order amount; the order's payment status becomes "refunded".
     */
    public function markRefunded(Order $order, User $user, string $method, ?string $reference, ?string $note): Order
    {
        return DB::transaction(function () use ($order, $user, $method, $reference, $note) {
            $order = Order::whereKey($order->id)->lockForUpdate()->firstOrFail();

            if ($order->payment_status !== 'refund_due') {
                $this->fail('Only a cancelled order whose online payment is waiting to be refunded can be marked refunded.');
            }

            $reference = trim((string) $reference);
            if ($method !== 'cash' && $reference === '') {
                throw ValidationException::withMessages(['reference' => __('Enter the transaction ID of the refund.')]);
            }

            OrderRefund::create([
                'order_id' => $order->id,
                'amount' => $order->total,
                'method' => $method,
                'reference' => $reference !== '' ? $reference : null,
                'note' => $note,
                'user_id' => $user->id,
                'refunded_at' => now(),
            ]);
            $order->update(['payment_status' => 'refunded']);
            app(AuditLogger::class)->record('order.refunded', $user, $order, "Refund of order {$order->order_no} recorded", ['amount' => $order->total, 'method' => $method, 'reference' => $reference]);

            return $order;
        });
    }

    /** @param array<int,string> $allowed */
    private function requireStatus(Order $order, array $allowed, string $target): void
    {
        if (! in_array($order->status, $allowed, true)) {
            $this->fail("An order that is {$order->status} cannot be moved to {$target}.");
        }
    }

    private function fail(string $message): never
    {
        throw ValidationException::withMessages(['order' => $message]);
    }
}
