<?php

namespace App\Agents\Chat;

use Illuminate\Support\Facades\Http;
use RuntimeException;

/** Facebook Messenger Send API. Only used with CHAT_CHANNEL_DRIVER=real and MESSENGER_PAGE_TOKEN in .env; never run against the live API here. */
class MessengerChannel implements ChatChannel
{
    public function name(): string
    {
        return 'messenger';
    }

    public function send(string $to, string $text): void
    {
        $token = config('agents.channels.messenger.page_token');
        if (empty($token)) {
            throw new RuntimeException('Messenger is not configured (MESSENGER_PAGE_TOKEN).');
        }

        Http::acceptJson()->asJson()->timeout(15)->post('https://graph.facebook.com/v19.0/me/messages?access_token='.urlencode($token), [
            'recipient' => ['id' => $to], 'messaging_type' => 'RESPONSE', 'message' => ['text' => mb_substr($text, 0, 1900)],
        ])->throw();
    }
}
