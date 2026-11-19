<?php

namespace App\Agents;

use App\Agents\Llm\LlmClient;
use App\Services\AuditLogger;

/**
 * Runs one conversation of an agent with the model: send the messages, run any tools it asks for (read-only,
 * or creating proposals), send the results back, until it answers. Every model call is written to the audit
 * log with the prompt, the tools used, the result, the token counts and the cost.
 */
class AgentRunner
{
    public function __construct(private LlmClient $llm, private AuditLogger $audit) {}

    /**
     * @param  array<int,array<string,mixed>>  $messages
     * @return array{text:string,tools_used:array<int,string>}
     */
    public function converse(Agent $agent, array $messages): array
    {
        $tools = $agent->tools();
        $byName = collect($tools)->keyBy('name');
        $used = [];
        $prompt = $this->lastUserText($messages);
        $rounds = (int) config('agents.max_tool_rounds', 5);
        $text = '';
        $tokensIn = 0;
        $tokensOut = 0;
        $model = 'fake';

        for ($i = 0; $i <= $rounds; $i++) {
            $response = $this->llm->complete($agent->systemPrompt(), $messages, $tools);
            $tokensIn += $response->inputTokens;
            $tokensOut += $response->outputTokens;
            $model = $response->model;
            $text = $response->text;

            if (! $response->toolCalls || $i === $rounds) {
                break;
            }

            $messages[] = ['role' => 'assistant', 'content' => $response->blocks];
            $results = [];
            foreach ($response->toolCalls as $call) {
                $used[] = $call['name'];
                $tool = $byName->get($call['name']);
                try {
                    $out = $tool ? $tool->run($call['input']) : ['error' => __('Unknown tool')];
                } catch (\Throwable $e) {
                    report($e);
                    $out = ['error' => __('The tool failed.')];
                }
                $results[] = ['type' => 'tool_result', 'tool_use_id' => $call['id'], 'content' => is_string($out) ? $out : json_encode($out, JSON_UNESCAPED_UNICODE)];
            }
            $messages[] = ['role' => 'user', 'content' => $results];
        }

        $price = config('agents.price_per_million');
        $this->audit->record(
            'agent.llm_call', null, null, "{$agent->label()} asked the model",
            $agent->auditsText()
                ? ['agent' => $agent->key(), 'model' => $model, 'prompt' => mb_substr($prompt, 0, 2000), 'tools_used' => $used, 'result' => mb_substr($text, 0, 2000)]
                : ['agent' => $agent->key(), 'model' => $model, 'prompt_chars' => mb_strlen($prompt), 'result_chars' => mb_strlen($text), 'tools_used' => $used],
            'agent', $agent->key(),
            ['tokens_in' => $tokensIn, 'tokens_out' => $tokensOut, 'cost' => ($tokensIn * $price['input'] + $tokensOut * $price['output']) / 1_000_000],
        );

        return ['text' => $text, 'tools_used' => $used];
    }

    /** One question, one answer, no tools (used to put facts into plain language). */
    public function ask(Agent $agent, string $prompt): string
    {
        return $this->converse($agent, [['role' => 'user', 'content' => $prompt]])['text'];
    }

    /** @param array<int,array<string,mixed>> $messages */
    private function lastUserText(array $messages): string
    {
        foreach (array_reverse($messages) as $m) {
            if ($m['role'] === 'user' && is_string($m['content'])) {
                return $m['content'];
            }
        }

        return '';
    }
}
