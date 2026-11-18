<?php

namespace App\Agents;

/** The agents that exist, by key. */
class AgentRegistry
{
    /** @var array<string,class-string<Agent>> */
    public const AGENTS = [
        'reorder' => ReorderAgent::class,
        'expiry' => ExpiryAgent::class,
        'prescription_reader' => PrescriptionReaderAgent::class,
        'order_assistant' => OrderAssistantAgent::class,
        'customer_chat' => CustomerChatAgent::class,
        'weekly_report' => WeeklyReportAgent::class,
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
