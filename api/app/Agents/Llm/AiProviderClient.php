<?php

namespace App\Agents\Llm;

use App\Agents\Tool;
use Illuminate\Support\Facades\Http;
use RuntimeException;

/**
 * The AI provider (an LLM messages API over HTTPS). Only used when AGENTS_DRIVER=live AND AI_API_KEY and AI_MODEL are set in .env.
 * Written from the public API documentation and never run against the live API in this project's tests.
 */
class AiProviderClient implements LlmClient
{
    public function complete(string $system, array $messages, array $tools = []): LlmResponse
    {
        $cfg = config('agents.provider');
        if (empty($cfg['api_key']) || empty($cfg['model'])) {
            throw new RuntimeException('The AI provider needs AI_API_KEY and AI_MODEL in .env.');
        }

        $body = ['model' => $cfg['model'], 'max_tokens' => $cfg['max_tokens'], 'system' => $system, 'messages' => $messages];
        if ($tools) {
            $body['tools'] = array_map(fn (Tool $t) => $t->definition(), $tools);
        }

        $res = Http::withHeaders(['x-api-key' => $cfg['api_key'], 'anthropic-version' => $cfg['version']])
            ->acceptJson()->asJson()->timeout(60)->post(rtrim($cfg['base_url'], '/').'/v1/messages', $body);

        if (! $res->successful()) {
            throw new RuntimeException('AI provider error '.$res->status().': '.mb_substr((string) $res->json('error.message'), 0, 200));
        }

        $blocks = $res->json('content') ?? [];
        $text = collect($blocks)->where('type', 'text')->pluck('text')->implode("\n");
        $calls = collect($blocks)->where('type', 'tool_use')->map(fn ($b) => ['id' => $b['id'], 'name' => $b['name'], 'input' => (array) ($b['input'] ?? [])])->values()->all();

        return new LlmResponse($text, $calls, $blocks, (int) $res->json('usage.input_tokens'), (int) $res->json('usage.output_tokens'), (string) $res->json('model', $cfg['model']));
    }
}
