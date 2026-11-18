<?php

namespace App\Http\Controllers\Store;

use App\Agents\AgentTriggers;
use App\Http\Controllers\Controller;
use App\Models\Order;
use App\Services\Payments\PaymentManager;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\ValidationException;

/**
 * Where a payment gateway sends the customer's browser back to. Nothing in the request is trusted:
 * the provider is asked directly whether the payment really happened, then the browser is
 * forwarded to the order page of the storefront.
 */
class PaymentCallbackController extends Controller
{
    public function __invoke(Request $request, string $provider, PaymentManager $payments): RedirectResponse
    {
        $order = Order::where('order_no', (string) $request->query('order'))->firstOrFail();
        $back = rtrim(config('store.storefront_url'), '/').'/orders/'.urlencode($order->order_no);

        abort_unless($order->payment_method === $provider && $provider !== 'cod', 404);

        if ($order->payment_status === 'paid') {
            return redirect($back.'?payment=success');
        }

        // Do not accept money for an order that has since been cancelled.
        if ($order->status === Order::CANCELLED) {
            return redirect($back.'?payment=failed');
        }

        try {
            $result = $payments->for($provider)->verify($order, $request->all());
        } catch (ValidationException) {
            return redirect($back.'?payment=failed');
        }

        if ($result->paid) {
            $order->update(['payment_status' => 'paid', 'payment_reference' => $result->reference ?? $order->payment_reference]);
            if ($order->status === Order::PENDING) {
                AgentTriggers::orderPending($order);
            }
        } else {
            $order->update(['payment_status' => 'failed']);
        }

        return redirect($back.'?payment='.($result->paid ? 'success' : 'failed'));
    }
}
