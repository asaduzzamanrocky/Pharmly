<?php

namespace App\Agents\Chat;

class ChatChannels
{
    public const NAMES = ['whatsapp', 'messenger'];

    public function for(string $name): ChatChannel
    {
        if (config('agents.channels.driver') !== 'real') {
            return new FakeChannel($name);
        }

        return $name === 'whatsapp' ? new WhatsAppChannel : new MessengerChannel;
    }
}
