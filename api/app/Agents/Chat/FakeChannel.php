<?php

namespace App\Agents\Chat;

use Illuminate\Support\Facades\Log;

/** Default channel driver: nothing is sent, the reply is only written to the Laravel log. */
class FakeChannel implements ChatChannel
{
    public function __construct(private string $channel) {}

    public function name(): string
    {
        return $this->channel;
    }

    public function send(string $to, string $text): void
    {
        Log::info("[fake {$this->channel}] to {$to}: {$text}");
    }
}
