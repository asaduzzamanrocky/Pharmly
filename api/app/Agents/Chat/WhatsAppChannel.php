<?php

namespace App\Agents\Chat;

use Illuminate\Support\Facades\Http;
use RuntimeException;

/** WhatsApp Cloud API. Only used with CHAT_CHANNEL_DRIVER=real and the WHATSAPP_* keys in .env; never run against the live API here. */
class WhatsAppChannel implements ChatChannel
{
    public function name(): string
    {
        return 'whatsapp';
    }

    public function send(string $to, string $text): void
    {
        $cfg = config('agents.channels.whatsapp');
        if (empty($cfg['token']) || empty($cfg['phone_number_id'])) {
            throw new RuntimeException('WhatsApp is not configured (WHATSAPP_TOKEN, WHATSAPP_PHONE_NUMBER_ID).');
        }

        Http::withToken($cfg['token'])->acceptJson()->asJson()->timeout(15)
            ->post("https://graph.facebook.com/v19.0/{$cfg['phone_number_id']}/messages", [
                'messaging_product' => 'whatsapp', 'to' => $to, 'type' => 'text', 'text' => ['body' => mb_substr($text, 0, 4000)],
            ])->throw();
    }
}
