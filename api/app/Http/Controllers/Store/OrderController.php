<?php

namespace App\Http\Controllers\Store;

use App\Http\Controllers\Controller;
use App\Models\Batch;
use App\Models\Customer;
use App\Models\Order;
use App\Services\Payments\PaymentManager;
use App\Services\Store\OrderInvoice;
use App\Services\Store\OrderPresenter;
use App\Services\Store\OrderService;
use App\Services\Store\PrescriptionService;
use App\Support\Money;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Validation\ValidationException;

/** Checkout, order history and tracking for the signed-in customer. */
class OrderController extends Controller
{
    public function __construct(private OrderService $orders, private PaymentManager $payments) {}

    private function own(Request $request, string $orderNo): Order
    {
        return $request->user()->orders()->where('order_no', $orderNo)->firstOrFail();
    }

    /** @return array<string,mixed> validated checkout data, with the saved address (if chosen) expanded */
    private function checkoutData(Request $request, bool $full): array
    {
        $rules = [
            'items' => ['required', 'array', 'min:1', 'max:50'],
            'items.*.medicine_id' => ['required', 'integer'],
            'items.*.sale_unit' => ['required', 'in:unit,strip,box'],
            'items.*.quantity' => ['required', 'integer', 'min:1', 'max:999'],
            'delivery_option' => ['required', 'in:delivery,pickup'],
            // Delivery zones: the district (and area) the customer picked.
            'district_id' => ['nullable', 'integer'],
            'area_id' => ['nullable', 'integer'],
        ];

        if ($full) {
            $request->merge(['address' => $this->address($request)]);
            $rules += [
                'payment_method' => ['required', 'in:'.implode(',', $this->payments->keys())],
                'address_id' => ['nullable', 'integer'],
                'address' => ['nullable', 'array'],
                'address.recipient_name' => ['required_if:delivery_option,delivery', 'nullable', 'string', 'max:120'],
                'address.recipient_phone' => ['required_if:delivery_option,delivery', 'nullable', 'regex:/^01[3-9]\d{8}$/'],
                'address.address_line' => ['required_if:delivery_option,delivery', 'nullable', 'string', 'max:255'],
                'address.area' => ['required_if:delivery_option,delivery', 'nullable', 'string', 'max:80'],
                'address.city' => ['required_if:delivery_option,delivery', 'nullable', 'string', 'max:80'],
                'address.district_id' => ['nullable', 'integer'],
                'address.area_id' => ['nullable', 'integer'],
                'note' => ['nullable', 'string', 'max:500'],
            ];
        }

        return $request->validate($rules);
    }

    /** A saved address (by id) wins over typed fields; phones are normalised either way. */
    private function address(Request $request): array
    {
        if ($id = $request->input('address_id')) {
            $saved = $request->user()->addresses()->find($id);
            if (! $saved) {
                throw ValidationException::withMessages(['address_id' => __('That address was not found.')]);
            }

            return $saved->only(['recipient_name', 'recipient_phone', 'address_line', 'area', 'city', 'district_id', 'area_id']);
        }

        $a = (array) $request->input('address', []);
        if (isset($a['recipient_phone'])) {
            $a['recipient_phone'] = Customer::normalizePhone($a['recipient_phone']);
        }

        return $a;
    }

    /** POST /api/store/checkout/quote - totals and problems (stock, prescription rules) before paying. */
    public function quote(Request $request): JsonResponse
    {
        $data = $this->checkoutData($request, full: false);
        $q = $this->orders->quote($data['items'], $data['delivery_option'], ['district_id' => $data['district_id'] ?? null, 'area_id' => $data['area_id'] ?? null]);

        return response()->json([
            'subtotal' => Money::fromPaisa($q['subtotal']),
            'tax_total' => Money::fromPaisa($q['tax']),
            'delivery_fee' => Money::fromPaisa($q['delivery_fee']),
            'total' => Money::fromPaisa($q['total']),
            'requires_prescription' => $q['requires_prescription'],
            'prices_include_vat' => $q['prices_include_vat'],
            'delivery' => $q['delivery'],
        ]);
    }

    /** POST /api/store/orders */
    public function store(Request $request): JsonResponse
    {
        if (! $request->user()->isVerified()) {
            return response()->json([
                'message' => __('Please verify your phone number before placing an order.'),
                'code' => 'phone_not_verified',
            ], 403);
        }

        $data = $this->checkoutData($request, full: true);
        $order = $this->orders->place($request->user(), $data);

        return response()->json([
            'order' => OrderPresenter::toArray($order),
            'payment' => $this->startPayment($order),
        ], 201);
    }

    /** POST /api/store/orders/{order_no}/pay - start (or restart) an online payment. */
    public function pay(Request $request, string $orderNo): JsonResponse
    {
        $order = $this->own($request, $orderNo);

        if (! OrderPresenter::toArray($order)['can_pay']) {
            throw ValidationException::withMessages(['payment' => __('This order cannot be paid online.')]);
        }

        return response()->json(['order' => OrderPresenter::toArray($order), 'payment' => $this->startPayment($order)]);
    }

    /** @return array{redirect_url:?string,error:?string} a gateway that is down does not lose the order */
    private function startPayment(Order $order): array
    {
        if ($order->payment_method === 'cod') {
            return ['redirect_url' => null, 'error' => null];
        }

        try {
            $init = $this->payments->for($order->payment_method)->initiate($order);
            $order->update(['payment_reference' => $init->reference]);

            return ['redirect_url' => $init->redirectUrl, 'error' => null];
        } catch (ValidationException $e) {
            return ['redirect_url' => null, 'error' => collect($e->errors())->flatten()->first()];
        } catch (\Throwable $e) {
            report($e);

            return ['redirect_url' => null, 'error' => __('The payment service is not reachable. Please try again.')];
        }
    }

    public function index(Request $request): JsonResponse
    {
        $page = $request->user()->orders()->with(['items', 'delivery', 'prescriptions'])->latest('id')->paginate(10);
        $page->getCollection()->transform(fn (Order $o) => OrderPresenter::toArray($o));

        return response()->json($page);
    }

    public function show(Request $request, string $orderNo): JsonResponse
    {
        return response()->json(OrderPresenter::toArray($this->own($request, $orderNo)));
    }

    /** GET /api/store/orders/{order_no}/invoice - the customer's own invoice as a PDF (not for a cancelled order). */
    public function invoice(Request $request, string $orderNo, OrderInvoice $invoice): Response
    {
        $order = $this->own($request, $orderNo);
        abort_if($order->status === Order::CANCELLED, 404, 'A cancelled order has no invoice.');

        return response($invoice->pdf($order), 200, [
            'Content-Type' => 'application/pdf',
            'Content-Disposition' => 'inline; filename="invoice-'.$order->order_no.'.pdf"',
            'Cache-Control' => 'private, no-store',
        ]);
    }

    /** POST /api/store/orders/{order_no}/cancel - only before the shop confirms the order. */
    public function cancel(Request $request, string $orderNo): JsonResponse
    {
        $order = $this->own($request, $orderNo);

        if (! in_array($order->status, [Order::PENDING, Order::ON_HOLD], true)) {
            throw ValidationException::withMessages(['order' => __('The shop has already started this order. Please call the pharmacy to cancel it.')]);
        }

        $request->validate(['reason' => ['nullable', 'string', 'max:200']]);
        $reason = (string) $request->input('reason') ?: 'Cancelled by the customer';

        return response()->json(OrderPresenter::toArray($this->orders->cancel($order, $reason)->fresh()));
    }

    /** POST /api/store/orders/{order_no}/prescriptions - multipart: file (jpg, png or pdf, 5 MB), doctor_name, issued_date. */
    public function uploadPrescription(Request $request, string $orderNo, PrescriptionService $prescriptions): JsonResponse
    {
        $order = $this->own($request, $orderNo);

        $data = $request->validate([
            // Two checks on the file's real content (not its name): the detected type must be JPEG, PNG or PDF, and so must its detected extension.
            'file' => ['required', 'file', 'mimes:jpg,jpeg,png,pdf', 'mimetypes:image/jpeg,image/png,application/pdf', 'max:5120'],
            'doctor_name' => ['nullable', 'string', 'max:120'],
            'issued_date' => ['nullable', 'date_format:Y-m-d', 'before_or_equal:'.Batch::today()],
        ]);

        $prescriptions->store($order, $request->user(), $request->file('file'), $data['doctor_name'] ?? null, $data['issued_date'] ?? null);

        return response()->json(OrderPresenter::toArray($order->fresh()), 201);
    }
}
