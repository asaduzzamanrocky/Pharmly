<?php

namespace App\Http\Controllers\Store;

use App\Http\Controllers\Controller;
use App\Models\Order;
use App\Services\Payments\PaymentRecorder;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;

/**
 * Where a payment gateway sends the customer's browser back to. Nothing in the request is trusted:
 * the provider is asked directly whether the payment really happened, then the browser is
 * forwarded to the order page of the storefront.
 */
class PaymentCallbackController extends Controller
{
    public function __invoke(Request $request, string $provider): RedirectResponse
    {
        $order = Order::where('order_no', (string) $request->query('order'))->firstOrFail();
        $back = rtrim(config('store.storefront_url'), '/').'/orders/'.urlencode($order->order_no);

        abort_unless($order->payment_method === $provider && $provider !== 'cod', 404);

        // The gateway itself is asked; nothing the browser sent is trusted.
        $outcome = app(PaymentRecorder::class)->verifyAndRecord($order, $provider, $request->all());

        return redirect($back.'?payment='.(in_array($outcome, ['paid', 'already_paid'], true) ? 'success' : 'failed'));
    }
}
