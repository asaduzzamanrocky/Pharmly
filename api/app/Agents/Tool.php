<?php

namespace App\Agents;

use Closure;

/**
 * A function an agent's model may call. Tools only READ data or create PROPOSALS (agent_tasks); none of
 * them changes stock, money or orders. That only happens when a person approves a proposal.
 */
final class Tool
{
    /**
     * @param  array<string,mixed>  $schema  JSON schema of the input (type object)
     * @param  string|null  $hint  regex on the customer's message: the fake model uses it to decide to call this tool
     * @param  Closure|null  $fakeInput  builds the tool input from that message (fake model only)
     */
    public function __construct(
        public readonly string $name,
        public readonly string $description,
        public readonly array $schema,
        private readonly Closure $handler,
        public readonly ?string $hint = null,
        public readonly ?Closure $fakeInput = null,
    ) {}

    /** @param array<string,mixed> $input */
    public function run(array $input): mixed
    {
        return ($this->handler)($input);
    }

    /** @return array{name:string,description:string,input_schema:array<string,mixed>} */
    public function definition(): array
    {
        return ['name' => $this->name, 'description' => $this->description, 'input_schema' => $this->schema + ['type' => 'object']];
    }
}
