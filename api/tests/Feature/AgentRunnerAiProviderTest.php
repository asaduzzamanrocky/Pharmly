<?php

namespace Tests\Feature;

use App\Agents\Agent;
use App\Agents\AgentRunner;
use App\Agents\AgentTaskService;
use App\Agents\Llm\AiProviderClient;
use App\Agents\Llm\LlmClient;
use App\Agents\Llm\LlmResponse;
use App\Agents\Tool;
use App\Models\AuditLog;
use App\Services\AuditLogger;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

/** The model loop (tool rounds, unknown / failing tools, audit row with cost) and the AI provider request shape (faked HTTP). */
class AgentRunnerAiProviderTest extends TestCase
{
    use RefreshDatabase;

    private function agent(array $tools = []): Agent
    {
        return new class(app(AgentTaskService::class), app(AgentRunner::class), $tools) extends Agent
        {
            public function __construct(AgentTaskService $t, AgentRunner $r, private array $toolList)
            {
                parent::__construct($t, $r);
            }

            public function key(): string
            {
                return 'stub';
            }

            public function label(): string
            {
                return 'Stub agent';
            }

            public function description(): string
            {
                return 'test';
            }

            public function systemPrompt(): string
            {
                return 'You are a stub.';
            }

            public function tools(): array
            {
                return $this->toolList;
            }
        };
    }

    /** A model that always asks for a tool, so the loop would never end by itself. */
    private function loopingModel(string $tool = 'lookup'): LlmClient
    {
        return new class($tool) implements LlmClient
        {
            public int $calls = 0;

            public function __construct(private string $tool) {}

            public function complete(string $system, array $messages, array $tools = []): LlmResponse
            {
                $this->calls++;
                $block = ['type' => 'tool_use', 'id' => 'toolu_'.$this->calls, 'name' => $this->tool, 'input' => ['q' => 'x']];

                return new LlmResponse('still thinking', [['id' => $block['id'], 'name' => $this->tool, 'input' => ['q' => 'x']]], [$block], 10, 5, 'test-model');
            }
        };
    }

    public function test_the_tool_loop_stops_at_the_round_limit(): void
    {
        config(['agents.max_tool_rounds' => 3]);
        $model = $this->loopingModel();
        $runner = new AgentRunner($model, app(AuditLogger::class));
        $tool = new Tool('lookup', 'finds something', ['properties' => []], fn () => ['ok' => true]);
        $out = $runner->converse($this->agent([$tool]), [['role' => 'user', 'content' => 'hi']]);
        $this->assertSame(4, $model->calls, 'the first call plus 3 rounds');
        $this->assertCount(3, $out['tools_used']);
    }

    public function test_an_unknown_or_failing_tool_gives_an_error_result_not_a_crash(): void
    {
        config(['agents.max_tool_rounds' => 1]);
        $unknown = new AgentRunner($this->loopingModel('does_not_exist'), app(AuditLogger::class));
        $this->assertSame(['does_not_exist'], $unknown->converse($this->agent(), [['role' => 'user', 'content' => 'hi']])['tools_used']);

        $boom = new Tool('lookup', 'x', ['properties' => []], fn () => throw new \RuntimeException('database exploded'));
        $failing = new AgentRunner($this->loopingModel(), app(AuditLogger::class));
        $this->assertSame(['lookup'], $failing->converse($this->agent([$boom]), [['role' => 'user', 'content' => 'hi']])['tools_used']);
    }

    public function test_every_model_call_writes_one_audit_row_with_tokens_and_cost(): void
    {
        config(['agents.max_tool_rounds' => 0, 'agents.price_per_million' => ['input' => 3.0, 'output' => 15.0]]);
        $runner = new AgentRunner($this->loopingModel(), app(AuditLogger::class));
        $runner->converse($this->agent(), [['role' => 'user', 'content' => 'How much stock?']]);
        $rows = AuditLog::where('action', 'agent.llm_call')->get();
        $this->assertCount(1, $rows);
        $this->assertSame(10, (int) $rows[0]->tokens_in);
        $this->assertSame(5, (int) $rows[0]->tokens_out);
        $this->assertEqualsWithDelta((10 * 3 + 5 * 15) / 1_000_000, (float) $rows[0]->cost, 1e-9);
        $this->assertStringContainsString('How much stock?', json_encode($rows[0]->meta));
    }

    // ---- the AI provider client (never the real API) ----

    public function test_the_client_refuses_without_a_key_or_model(): void
    {
        config(['agents.provider.api_key' => '', 'agents.provider.model' => '']);
        Http::fake();
        $this->expectExceptionMessage('AI_API_KEY and AI_MODEL');
        (new AiProviderClient)->complete('sys', [['role' => 'user', 'content' => 'hi']]);
    }

    public function test_the_client_sends_the_documented_request_and_reads_text_and_tool_calls(): void
    {
        config(['agents.provider.api_key' => 'sk-test-not-real', 'agents.provider.model' => 'model-from-env', 'agents.provider.base_url' => 'https://ai.example.test']);
        Http::fake(['ai.example.test/*' => Http::response([
            'model' => 'model-from-env',
            'content' => [['type' => 'text', 'text' => 'Let me check.'], ['type' => 'tool_use', 'id' => 'toolu_9', 'name' => 'lookup', 'input' => ['q' => 'napa']]],
            'usage' => ['input_tokens' => 120, 'output_tokens' => 30],
        ])]);
        $tool = new Tool('lookup', 'finds a medicine', ['properties' => ['q' => ['type' => 'string']]], fn () => []);

        $res = (new AiProviderClient)->complete('You are careful.', [['role' => 'user', 'content' => 'Do you have napa?']], [$tool]);

        Http::assertSent(function ($request) {
            $body = $request->data();

            return $request->url() === 'https://ai.example.test/v1/messages'
                && $request->hasHeader('x-api-key', 'sk-test-not-real')
                && $request->hasHeader('anthropic-version', '2023-06-01')
                && $body['model'] === 'model-from-env'
                && $body['system'] === 'You are careful.'
                && $body['messages'][0]['content'] === 'Do you have napa?'
                && $body['tools'][0]['name'] === 'lookup'
                && $body['tools'][0]['input_schema']['type'] === 'object'
                && isset($body['max_tokens']);
        });
        $this->assertSame('Let me check.', $res->text);
        $this->assertSame([['id' => 'toolu_9', 'name' => 'lookup', 'input' => ['q' => 'napa']]], $res->toolCalls);
        $this->assertSame(120, $res->inputTokens);
        $this->assertSame(30, $res->outputTokens);
    }

    public function test_an_api_error_becomes_a_clear_exception_without_leaking_the_key(): void
    {
        config(['agents.provider.api_key' => 'sk-test-not-real', 'agents.provider.model' => 'm', 'agents.provider.base_url' => 'https://ai.example.test']);
        Http::fake(['ai.example.test/*' => Http::response(['error' => ['message' => 'overloaded']], 529)]);
        try {
            (new AiProviderClient)->complete('s', [['role' => 'user', 'content' => 'hi']]);
            $this->fail('An API error must throw.');
        } catch (\RuntimeException $e) {
            $this->assertStringContainsString('529', $e->getMessage());
            $this->assertStringNotContainsString('sk-test-not-real', $e->getMessage());
        }
    }
}
