<?php

namespace App\Agents\Llm;

use App\Agents\Tool;

/**
 * The default model: no network, no key, no cost. It is deliberately simple.
 * - Without tools it hands back the last user message (the agents write plain-language facts there).
 * - With tools it calls the first tool whose hint matches the message, then reports what the tool returned.
 * It never gives advice of its own.
 */
class FakeLlmClient implements LlmClient
{
    public function complete(string $system, array $messages, array $tools = []): LlmResponse
    {
        $last = end($messages) ?: ['role' => 'user', 'content' => ''];
        $in = (int) ceil(mb_strlen($system.json_encode($messages)) / 4);

        // A tool answered: turn its result into the reply.
        if (is_array($last['content']) && ($last['content'][0]['type'] ?? null) === 'tool_result') {
            $text = collect($last['content'])->pluck('content')->implode("\n");

            return $this->reply($text, $in);
        }

        $userText = is_array($last['content']) ? '' : (string) $last['content'];

        foreach ($tools as $tool) {
            if ($tool instanceof Tool && $tool->hint !== null && preg_match($tool->hint, $userText)) {
                $input = $tool->fakeInput ? ($tool->fakeInput)($userText) : [];
                $id = 'fake_'.bin2hex(random_bytes(4));
                $block = ['type' => 'tool_use', 'id' => $id, 'name' => $tool->name, 'input' => $input];

                return new LlmResponse('', [['id' => $id, 'name' => $tool->name, 'input' => $input]], [$block], $in, 10);
            }
        }

        return $this->reply($userText, $in);
    }

    private function reply(string $text, int $in): LlmResponse
    {
        return new LlmResponse($text, [], [['type' => 'text', 'text' => $text]], $in, (int) ceil(mb_strlen($text) / 4));
    }
}
