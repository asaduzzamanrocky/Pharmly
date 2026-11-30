<?php

namespace App\Http\Controllers\Store;

use App\Http\Controllers\Controller;
use App\Models\Order;
use App\Models\WebhookEvent;
use App\Services\AuditLogger;
use App\Services\Payments\PaymentRecorder;
use App\Services\Payments\SnsMessage;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Http;

/**
 * Server-to-server payment notifications. OFF unless switched on in .env, and written only from the providers' public documentation
 * (docs/api.md "Payment webhooks"). A message must pass its check, is processed once (replays are ignored), and never makes an order "paid" by
 * itself: SSLCommerz is confirmed with its validation API; bKash is only recorded for a person to check.
 */
class PaymentWebhookController extends Controller
{
    /** POST /api/webhooks/payments/bkash (Content-Type text/plain, an SNS style signed JSON). */
    public function bkash(Request $request, SnsMessage $sns, AuditLogger $audit): JsonResponse
    {
        $cfg = config('store.webhooks.bkash');
        abort_unless($cfg['enabled'] && trim((string) $cfg['topic_arn']) !== '', 404);
        abort_if(strlen($request->getContent()) > 262144, 413);
        $m = json_decode($request->getContent(), true);
        abort_unless(is_array($m), 400, 'Not a JSON message.');
        // AWS: reject any message with an unexpected topic
        abort_unless(hash_equals((string) $cfg['topic_arn'], (string) ($m['TopicArn'] ?? '')), 403, 'Unexpected topic.');
        abort_unless($sns->verify($m), 403, 'The signature did not verify.');
        try {
            $at = Carbon::parse((string) $m['Timestamp']);
        } catch (\Throwable) {
            abort(400, 'Bad timestamp.');
        }
        abort_if($at->lt(now()->subMinutes((int) $cfg['max_age_minutes'])) || $at->gt(now()->addMinutes(5)), 403, 'The message is too old (or from the future).');

        if ($m['Type'] !== 'Notification') {
            if ($m['Type'] === 'SubscriptionConfirmation' && SnsMessage::isSnsAddress($m['SubscribeURL'] ?? null)) {
                $ok = Http::withOptions(['allow_redirects' => false])->timeout(10)->get($m['SubscribeURL'])->successful();
                $audit->record('payment.webhook_subscription', null, null, 'bKash webhook subscription '.($ok ? 'confirmed' : 'could not be confirmed'), ['topic' => $m['TopicArn']], 'system');
            }

            return response()->json(['status' => 'ok']);
        }

        $pay = json_decode((string) $m['Message'], true) ?: [];
        $summary = mb_substr(sprintf('trxID %s, amount %s %s, invoice %s, status %s', $pay['trxID'] ?? '-', $pay['amount'] ?? '-', $pay['currency'] ?? '-', $pay['merchantInvoiceNumber'] ?? '-', $pay['transactionStatus'] ?? '-'), 0, 300);
        $order = Order::where('order_no', (string) ($pay['merchantInvoiceNumber'] ?? ''))->where('payment_method', 'bkash')->first();
        if (! $this->once('bkash', (string) $m['MessageId'], $order?->id, 'recorded', $summary)) {
            return response()->json(['status' => 'already received']);
        }
        // Money safe default: nothing about the order changes. A person checks the payment in the bKash portal.
        $audit->record('payment.webhook', null, $order, 'bKash payment notification received'.($order ? " for order {$order->order_no}" : ' (no matching order)').': check it in the bKash portal', ['summary' => $summary, 'matched' => (bool) $order, 'paid_before' => $order?->payment_status], 'system');

        return response()->json(['status' => 'ok']);
    }

    /** POST /api/webhooks/payments/sslcommerz (form fields: tran_id, val_id, status ...). */
    public function sslcommerz(Request $request, PaymentRecorder $recorder, AuditLogger $audit): JsonResponse
    {
        $cfg = config('store.webhooks.sslcommerz');
        abort_unless($cfg['enabled'], 404);
        // SSLCommerz documents the addresses its notifications come from (an empty list turns this check off, e.g. behind a proxy).
        $ips = array_filter(array_map('trim', explode(',', (string) $cfg['allow_ips'])));
        abort_if($ips && ! in_array($request->ip(), $ips, true), 403, 'Not from the gateway.');
        $d = $request->validate(['tran_id' => ['required', 'string', 'max:60'], 'val_id' => ['required', 'string', 'max:60', 'regex:/^[A-Za-z0-9_-]+$/'], 'status' => ['required', 'string', 'max:20']]);
        $order = Order::where('order_no', $d['tran_id'])->where('payment_method', 'sslcommerz')->first();
        abort_unless($order, 404);
        $key = $d['val_id'].':'.$d['status'];
        if (WebhookEvent::where('provider', 'sslcommerz')->where('event_id', $key)->exists()) {
            return response()->json(['status' => 'already received']);
        }
        // The notification is only a hint: the payment is confirmed with SSLCommerz's validation API (its documentation gives no signature).
        $outcome = $recorder->verifyAndRecord($order, 'sslcommerz', $request->all(), markFailure: false);
        if ($outcome === 'error') {
            return response()->json(['status' => 'try again'], 503);      // not remembered: the gateway may send it again
        }
        if ($this->once('sslcommerz', $key, $order->id, $outcome, "tran_id {$d['tran_id']}, status {$d['status']}")) {
            $audit->record('payment.webhook', null, $order, "SSLCommerz notification for order {$order->order_no}: $outcome", ['outcome' => $outcome], 'system');
        }

        return response()->json(['status' => 'ok']);
    }

    private function once(string $provider, string $eventId, ?int $orderId, string $outcome, string $summary): bool
    {
        try {
            WebhookEvent::create(['provider' => $provider, 'event_id' => mb_substr($eventId, 0, 120), 'order_id' => $orderId, 'outcome' => $outcome, 'summary' => $summary]);

            return true;
        } catch (UniqueConstraintViolationException) {
            return false;
        }
    }
}
