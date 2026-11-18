<?php

namespace App\Jobs;

use App\Agents\AgentRegistry;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Queue\SerializesModels;

/** Runs one method of an agent for one record (an order, a prescription). Used for the agents that wait for something to happen. */
class RunAgentJob implements ShouldQueue
{
    use Dispatchable, InteractsWithQueue, Queueable, SerializesModels;

    public int $tries = 1;

    public function __construct(public string $agent, public string $method, public int $id) {}

    public function handle(AgentRegistry $registry): void
    {
        $agent = $registry->get($this->agent);

        if ($agent && method_exists($agent, $this->method)) {
            $agent->{$this->method}($this->id);
        }
    }
}
