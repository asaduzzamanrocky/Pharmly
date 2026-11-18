<?php

namespace App\Agents\Llm;

final class LlmResponse
{
    /**
     * @param  array<int,array{id:string,name:string,input:array<string,mixed>}>  $toolCalls
     * @param  array<int,array<string,mixed>>  $blocks  the assistant's content blocks, to send back in the next turn
     */
    public function __construct(
        public readonly string $text,
        public readonly array $toolCalls = [],
        public readonly array $blocks = [],
        public readonly int $inputTokens = 0,
        public readonly int $outputTokens = 0,
        public readonly string $model = 'fake',
    ) {}
}
