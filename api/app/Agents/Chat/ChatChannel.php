<?php

namespace App\Agents\Chat;

/** A place customers write to us (WhatsApp, Messenger) and where our replies go. */
interface ChatChannel
{
    public function name(): string;

    public function send(string $to, string $text): void;
}
