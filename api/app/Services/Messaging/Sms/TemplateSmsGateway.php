<?php

namespace App\Services\Messaging\Sms;

use App\Models\SmsMessage;
use Illuminate\Http\Client\Response;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Http;

/**
 * A TEMPLATE, not a provider: copy it, rename it, and replace every field name, status word and check with the chosen provider's official
 * documentation; then add it to GatewayManager::GATEWAYS. It is deliberately not registered there, so it can never send anything. Its example
 * format is invented (JSON in, {"code":0,"message_id":"..."} out) and tested with faked answers (tests/Feature/SmsConnectorTemplateTest.php).
 */
class TemplateSmsGateway extends HttpSmsGateway implements ReportsDelivery
{
    /** Their status word => ours. */
    private const STATES = ['DELIVERED' => SmsMessage::DELIVERED, 'UNDELIVERABLE' => SmsMessage::UNDELIVERED, 'EXPIRED' => SmsMessage::UNDELIVERED, 'REJECTED' => SmsMessage::FAILED];

    public function name(): string
    {
        return 'template';
    }

    protected function request(SmsRequest $message): Response
    {
        $unicode = SmsSegments::analyse($message->text)['encoding'] === 'Unicode';

        return Http::asJson()->acceptJson()->timeout((int) config('sms.timeout_seconds'))->post((string) config('sms.url'), [
            'api_key' => config('sms.api_key'),
            'sender' => config('sms.sender_id'),
            'to' => '88'.ltrim($message->phone, '+88'),        // check the number format the provider wants
            'text' => $message->text,
            'type' => $unicode ? 'unicode' : 'text',           // Bangla must be sent as Unicode
            'client_ref' => $message->reference,
        ]);
    }

    protected function accepted(Response $response, SmsRequest $message): SmsResult
    {
        $code = $response->json('code');
        if ($code === 0 && is_string($response->json('message_id'))) {
            return new SmsResult($response->json('message_id'));
        }
        // example split: 1xx busy / try later, everything else (bad number, bad key, no balance, sender refused) permanent
        $text = $this->name().': provider code '.(is_int($code) ? $code : 'unknown');
        throw is_int($code) && $code >= 100 && $code < 200 ? new SmsTransientException($text) : new SmsPermanentException($text);
    }

    public function reportsAreAuthentic(Request $request): bool
    {
        $secret = (string) config('sms.report_token');

        return strlen($secret) >= 32 && hash_equals($secret, (string) ($request->header('X-Report-Token') ?? $request->query('token', '')));
    }

    public function parseReports(Request $request): array
    {
        $out = [];
        foreach (array_slice((array) $request->input('reports', [$request->all()]), 0, 500) as $r) {
            $status = self::STATES[strtoupper((string) ($r['status'] ?? ''))] ?? null;
            if ($status && is_string($r['message_id'] ?? null) && $r['message_id'] !== '') {
                $out[] = ['id' => $r['message_id'], 'status' => $status];
            }
        }

        return $out;
    }
}
