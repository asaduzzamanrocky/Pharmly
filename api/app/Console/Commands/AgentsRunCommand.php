<?php

namespace App\Console\Commands;

use App\Agents\AgentRegistry;
use App\Services\AuditLogger;
use Illuminate\Console\Command;

class AgentsRunCommand extends Command
{
    protected $signature = 'agents:run {agent? : one agent key (default: every enabled agent that runs on a schedule)}';

    protected $description = 'Run the AI agents once. They only propose; people approve in the Agent Inbox.';

    public function handle(AgentRegistry $registry, AuditLogger $audit): int
    {
        $agents = $registry->all();
        if ($key = $this->argument('agent')) {
            if (! isset($agents[$key])) {
                $this->components->error("Unknown agent: $key (known: ".implode(', ', array_keys($agents)).')');

                return self::FAILURE;
            }
            $agents = [$key => $agents[$key]];
        } else {
            $agents = array_filter($agents, fn ($a) => $a->schedule() !== null && config("agents.enabled.{$a->key()}", true));
        }

        foreach ($agents as $key => $agent) {
            try {
                $n = $agent->run();
                $this->components->info("{$agent->label()}: $n new");
                $audit->record('agent.run', null, null, "{$agent->label()} ran", ['agent' => $key, 'created' => $n], 'agent', $key);
            } catch (\Throwable $e) {
                report($e);
                $this->components->error("{$agent->label()} failed: {$e->getMessage()}");
            }
        }

        return self::SUCCESS;
    }
}
