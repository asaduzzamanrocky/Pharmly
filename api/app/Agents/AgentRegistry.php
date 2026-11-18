<?php

namespace App\Agents;

/** The agents that exist, by key. */
class AgentRegistry
{
    /** @var array<string,class-string<Agent>> */
    public const AGENTS = [
        // filled in by the agents themselves (Part D step 14)
    ];

    /** @return array<string,Agent> */
    public function all(): array
    {
        $out = [];
        foreach (self::AGENTS as $key => $class) {
            $out[$key] = app($class);
        }

        return $out;
    }

    public function get(string $key): ?Agent
    {
        $class = self::AGENTS[$key] ?? null;

        return $class ? app($class) : null;
    }
}
