<?php

namespace App\Agents;

use App\Models\AgentTask;
use App\Models\User;

/**
 * Base class of every agent: a system prompt, a list of tools, and a schedule or trigger.
 *
 * Agents PROPOSE (rows in agent_tasks); they never change stock, money or orders themselves. What a
 * proposal does is written in execute(), and it only runs after a person with one of approverRoles() approves it.
 */
abstract class Agent
{
    public function __construct(protected AgentTaskService $tasks, protected AgentRunner $runner) {}

    /** Short machine name, also stored in agent_tasks.agent. */
    abstract public function key(): string;

    abstract public function label(): string;

    abstract public function description(): string;

    abstract public function systemPrompt(): string;

    /** @return array<int,Tool> read-only tools, or tools that only create proposals */
    public function tools(): array
    {
        return [];
    }

    /** Cron expression (shop timezone) when the agent runs on a schedule; null when something triggers it. */
    public function schedule(): ?string
    {
        return null;
    }

    /**
     * Whether the audit log may keep the text of this agent's prompts and answers. An agent that talks to customers says no:
     * its audit rows keep only the length of the text, the tools used, tokens and cost (the conversation itself is in chat_messages).
     */
    public function auditsText(): bool
    {
        return true;
    }

    /** Roles that may approve or reject this agent's proposals (Admin always can). */
    public function approverRoles(): array
    {
        return ['Admin', 'Manager'];
    }

    /** Scheduled / manual run. @return int how many new proposals (or reports) it made */
    public function run(): int
    {
        return 0;
    }

    /**
     * What approval does. Runs once, after a person approved. Return a small result to store on the task.
     *
     * @return array<string,mixed>
     */
    public function execute(AgentTask $task, User $by): array
    {
        return [];
    }
}
