<?php

namespace App\Agents\Llm;

use App\Agents\Tool;

/**
 * The model behind the agents. Messages use the common chat-messages shape:
 * ['role' => 'user'|'assistant', 'content' => string | array of content blocks].
 */
interface LlmClient
{
    /**
     * @param  array<int,array<string,mixed>>  $messages
     * @param  array<int,Tool>  $tools
     */
    public function complete(string $system, array $messages, array $tools = []): LlmResponse;
}
