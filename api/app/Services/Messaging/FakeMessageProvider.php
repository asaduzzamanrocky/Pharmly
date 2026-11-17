<?php

namespace App\Services\Messaging;

use Illuminate\Support\Facades\Log;

/** Default driver: nothing is sent, the message is only written to the Laravel log. */
class FakeMessageProvider implements MessageProvider
{
    public function send(string $phone, string $message): void
    {
        Log::info("[fake message] to {$phone}: {$message}");
    }
}
