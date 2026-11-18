<?php

namespace App\Http\Controllers\Webhooks;

use App\Agents\Chat\ChatChannels;
use App\Agents\CustomerChatAgent;
use App\Http\Controllers\Controller;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\DB;

/**
 * WhatsApp Cloud API and Messenger webhooks. Every POST must carry a valid X-Hub-Signature-256 (HMAC of the body with the
 * app secret); without a configured secret the endpoint refuses, except on a local or test machine with the fake channel driver.
 */
class ChatWebhookController extends Controller
{
    /** Meta's subscription handshake. */
    public function verify(Request $request, string $channel): Response
    {
        $token = (string) config("agents.channels.$channel.verify_token");

        if ($token !== '' && $request->query('hub_mode') === 'subscribe' && hash_equals($token, (string) $request->query('hub_verify_token'))) {
            return response((string) $request->query('hub_challenge'), 200)->header('Content-Type', 'text/plain');
        }

        return response('Forbidden', 403);
    }

    public function receive(Request $request, string $channel, CustomerChatAgent $agent, ChatChannels $channels): Response
    {
        if (! $this->signatureOk($request, $channel)) {
            return response('Invalid signature', 403);
        }

        $driver = $channels->for($channel);

        foreach ($this->messages($channel, (array) $request->json()->all()) as [$sender, $text]) {
            try {
                // At most 20 messages a minute from one sender: protects the model bill from loops and abuse.
                $recent = DB::table('chat_messages')->where('channel', $channel)->where('sender_id', $sender)->where('direction', 'in')->where('created_at', '>=', now()->subMinute())->count();
                if ($recent >= 20) {
                    continue;
                }
                $driver->send($sender, $agent->handle($channel, $sender, $text));
            } catch (\Throwable $e) {
                report($e);
            }
        }

        // Always 200: Meta retries anything else, which would repeat our replies.
        return response('EVENT_RECEIVED', 200);
    }

    private function signatureOk(Request $request, string $channel): bool
    {
        $secret = (string) config("agents.channels.$channel.app_secret");

        if ($secret === '') {
            return app()->environment(['local', 'testing']) && config('agents.channels.driver') !== 'real';
        }

        $given = (string) $request->header('X-Hub-Signature-256');

        return hash_equals('sha256='.hash_hmac('sha256', $request->getContent(), $secret), $given);
    }

    /** @return array<int,array{0:string,1:string}> sender id and text of each text message */
    private function messages(string $channel, array $payload): array
    {
        $out = [];

        foreach ((array) ($payload['entry'] ?? []) as $entry) {
            if ($channel === 'whatsapp') {
                foreach ((array) ($entry['changes'] ?? []) as $change) {
                    foreach ((array) ($change['value']['messages'] ?? []) as $m) {
                        if (($m['type'] ?? '') === 'text' && isset($m['from'], $m['text']['body'])) {
                            $out[] = [(string) $m['from'], (string) $m['text']['body']];
                        }
                    }
                }
            } else {
                foreach ((array) ($entry['messaging'] ?? []) as $m) {
                    if (isset($m['sender']['id'], $m['message']['text']) && empty($m['message']['is_echo'])) {
                        $out[] = [(string) $m['sender']['id'], (string) $m['message']['text']];
                    }
                }
            }
        }

        return $out;
    }
}
