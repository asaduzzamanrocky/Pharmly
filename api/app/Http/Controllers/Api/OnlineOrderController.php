<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\Customer;
use App\Models\Order;
use App\Models\OrderRefund;
use App\Services\Couriers\CourierManager;
use App\Services\Store\OrderInvoice;
use App\Services\Store\OrderPresenter;
use App\Services\Store\OrderService;
use Carbon\Carbon;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;

/** Staff side of online orders: list, view, and move an order along its statuses. */
class OnlineOrderController extends Controller
{
    public function __construct(private OrderService $orders)
    {
        $this->middleware('auth:sanctum');
    }

    /** GET /api/online-orders?status=&search=&page= */
    public function index(Request $request): JsonResponse
    {
        $this->authorize('viewAny', Order::class);

        $data = $request->validate([
            'status' => ['nullable', 'in:pending,on_hold,confirmed,packed,shipped,delivered,cancelled'],
            'search' => ['nullable', 'string', 'max:100'],
            'per_page' => ['nullable', 'integer', 'min:1', 'max:100'],
        ]);

        $limited = $this->isLimited($request);
        $delivery = $this->isDelivery($request);

        $query = Order::query()->with('customer:id,name,phone')->withCount('items')
            ->when($data['status'] ?? null, fn ($q, $s) => $q->where('status', $s));

        if ($search = trim($data['search'] ?? '')) {
            $like = '%'.str_replace(['%', '_', '\\'], '', $search).'%';
            $phone = '%'.str_replace(['%', '_', '\\'], '', Customer::phoneSearchTerm($search)).'%';
            $query->where(fn (Builder $q) => $q->where('order_no', 'like', $like)
                ->orWhere(function (Builder $q2) use ($phone, $like, $limited) {
                    $q2->whereHas('customer', fn ($c) => $c->where(fn ($w) => $w->where('phone', 'like', $phone)->orWhere('name', 'like', $like)));
                    if ($limited) {
                        $q2->where('requires_prescription', false);   // a Manager cannot find a prescription order by patient
                    }
                }));
        }

        $page = $query->latest('id')->paginate((int) ($data['per_page'] ?? 15))->withQueryString();
        $page->getCollection()->transform(fn (Order $o) => $delivery ? OrderPresenter::deliveryRow($o) : ($limited && $o->requires_prescription ? OrderPresenter::restricted($o) : [
            'id' => $o->id,
            'order_no' => $o->order_no,
            'status' => $o->status,
            'placed_at' => $o->created_at->toIso8601String(),
            'total' => $o->total,
            'payment_method' => $o->payment_method,
            'payment_status' => $o->payment_status,
            'delivery_option' => $o->delivery_option,
            'requires_prescription' => $o->requires_prescription,
            'items_count' => $o->items_count,
            'customer' => ['id' => $o->customer->id, 'name' => $o->customer->name, 'phone' => $o->customer->phone],
        ]));

        return response()->json($page);
    }

    /** GET /api/online-orders/summary - how many orders wait in each status. */
    public function summary(): JsonResponse
    {
        $this->authorize('viewAny', Order::class);

        $counts = Order::query()->selectRaw('status, COUNT(*) AS n')->groupBy('status')->pluck('n', 'status');

        return response()->json(collect(['pending', 'on_hold', 'confirmed', 'packed', 'shipped', 'delivered', 'cancelled'])
            ->mapWithKeys(fn ($s) => [$s => (int) ($counts[$s] ?? 0)]));
    }

    public function show(Order $order): JsonResponse
    {
        $this->authorize('view', $order);
        $this->authorize('viewDetails', $order);

        return response()->json($this->isDelivery(request()) ? OrderPresenter::forDelivery($order) : OrderPresenter::toArray($order, staff: true));
    }

    /** GET /api/online-orders/{order}/invoice - the PDF invoice (Admin, Manager, Pharmacist). */
    public function invoice(Request $request, Order $order, OrderInvoice $invoice): Response
    {
        $this->authorize('invoice', $order);

        return $this->pdfResponse($order, $invoice, $request->query('lang'));
    }

    private function pdfResponse(Order $order, OrderInvoice $invoice, ?string $lang = null): Response
    {
        return response($invoice->pdf($order, $lang), 200, [
            'Content-Type' => 'application/pdf',
            'Content-Disposition' => 'inline; filename="invoice-'.$order->order_no.'.pdf"',
            'Cache-Control' => 'private, no-store',
        ]);
    }

    public function confirm(Request $request, Order $order): JsonResponse
    {
        $this->authorize('manage', $order);

        return $this->respond($this->orders->confirm($order, $request->user()));
    }

    public function pack(Order $order): JsonResponse
    {
        $this->authorize('manage', $order);

        return $this->respond($this->orders->pack($order));
    }

    /** POST /api/online-orders/{order}/ship - courier: manual (default), steadfast, pathao, redx. */
    public function ship(Request $request, Order $order, CourierManager $couriers): JsonResponse
    {
        $this->authorize('manage', $order);

        $data = $request->validate([
            'courier' => ['nullable', 'in:'.implode(',', $couriers->keys())],
            'tracking_no' => ['nullable', 'string', 'max:100'],
        ]);

        return $this->respond($this->orders->ship($order, $data['courier'] ?? null, $data['tracking_no'] ?? null));
    }

    /** POST /api/online-orders/{order}/deliver - the delivery person or the counter marks it delivered. */
    public function deliver(Order $order): JsonResponse
    {
        $this->authorize('deliver', $order);

        return $this->respond($this->orders->deliver($order));
    }

    /** POST /api/online-orders/{order}/refund {method, reference, note} - mark a refund_due order as refunded. */
    public function refund(Request $request, Order $order): JsonResponse
    {
        $this->authorize('refund', $order);

        $data = $request->validate([
            'method' => ['required', 'in:bkash,nagad,card,bank,cash'],
            'reference' => ['nullable', 'string', 'max:100'],
            'note' => ['nullable', 'string', 'max:200'],
        ]);

        return $this->respond($this->orders->markRefunded($order, $request->user(), $data['method'], $data['reference'] ?? null, $data['note'] ?? null));
    }

    /** GET /api/online-orders/refunds?from=&to= - payment reversals, for the reports. */
    public function refunds(Request $request): JsonResponse
    {
        $this->authorize('refund', Order::class);

        $data = $request->validate([
            'from' => ['nullable', 'date_format:Y-m-d'],
            'to' => ['nullable', 'date_format:Y-m-d', 'after_or_equal:from'],
        ]);
        $tz = config('app.shop_timezone');

        $rows = OrderRefund::query()->with(['order:id,order_no', 'user:id,name'])
            ->when($data['from'] ?? null, fn ($q, $d) => $q->where('refunded_at', '>=', Carbon::parse($d, $tz)->startOfDay()->utc()))
            ->when($data['to'] ?? null, fn ($q, $d) => $q->where('refunded_at', '<=', Carbon::parse($d, $tz)->endOfDay()->utc()))
            ->latest('id')->get();

        return response()->json([
            'total' => number_format($rows->sum(fn ($r) => (float) $r->amount), 2, '.', ''),
            'data' => $rows->map(fn (OrderRefund $r) => [
                'order_no' => $r->order->order_no,
                'amount' => $r->amount,
                'method' => $r->method,
                'reference' => $r->reference,
                'note' => $r->note,
                'refunded_by' => $r->user->name,
                'refunded_at' => $r->refunded_at->toIso8601String(),
            ])->values(),
        ]);
    }

    public function cancel(Request $request, Order $order): JsonResponse
    {
        $this->authorize('manage', $order);
        $data = $request->validate(['reason' => ['required', 'string', 'max:200']]);

        return $this->respond($this->orders->cancel($order, $data['reason'], $request->user()));
    }

    /** A Manager (not Admin / Pharmacist) is limited to order no, total and status on prescription orders. */
    private function isLimited(Request $request): bool
    {
        $u = $request->user();

        return $u->hasRole('Manager') && ! $u->hasAnyRole(['Admin', 'Pharmacist']);
    }

    /** A user who has only the Delivery role sees the delivery view of every order. */
    private function isDelivery(Request $request): bool
    {
        $u = $request->user();

        return $u->hasRole('Delivery') && ! $u->hasAnyRole(['Admin', 'Manager', 'Pharmacist']);
    }

    private function respond(Order $order): JsonResponse
    {
        $order = $order->fresh();

        if ($this->isDelivery(request())) {
            return response()->json(OrderPresenter::forDelivery($order));
        }

        return response()->json($this->isLimited(request()) && $order->requires_prescription
            ? OrderPresenter::restricted($order)
            : OrderPresenter::toArray($order, staff: true));
    }
}
