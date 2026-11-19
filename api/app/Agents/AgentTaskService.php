<?php

namespace App\Agents;

use App\Models\AgentTask;
use App\Models\User;
use App\Services\AuditLogger;
use App\Support\BranchContext;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/** Creates proposals and carries out the decision of a person. The only way an agent's idea becomes an action. */
class AgentTaskService
{
    public function __construct(private AuditLogger $audit) {}

    /**
     * @param  array<string,mixed>  $proposal  what will run on approval
     * @param  array<string,mixed>  $input  what the agent looked at
     * @param  string|null  $dedupeKey  when an open (proposed) task with the same key exists, nothing new is made
     */
    public function propose(string $agent, string $type, string $title, ?string $summary, array $proposal, array $input = [], ?Model $subject = null, ?string $dedupeKey = null): ?AgentTask
    {
        if ($dedupeKey && AgentTask::where('agent', $agent)->where('dedupe_key', $dedupeKey)->where('status', AgentTask::PROPOSED)->exists()) {
            return null;
        }

        $task = AgentTask::create([
            'agent' => $agent, 'type' => $type, 'status' => AgentTask::PROPOSED, 'title' => mb_substr($title, 0, 255), 'summary' => $summary,
            'input' => $input ?: null, 'proposal' => $proposal ?: null, 'dedupe_key' => $dedupeKey,
            'subject_type' => $subject?->getMorphClass(), 'subject_id' => $subject?->getKey(),
        ]);
        $this->audit->record('agent.proposed', null, $task, $this->auditTitle($task), ['agent' => $agent, 'type' => $type], 'agent', $agent);

        return $task;
    }

    /** A read-only agent's output (a report): nothing to approve, so it is stored as done. */
    public function complete(string $agent, string $type, string $title, ?string $summary, array $result): AgentTask
    {
        $task = AgentTask::create([
            'agent' => $agent, 'type' => $type, 'status' => AgentTask::DONE, 'title' => mb_substr($title, 0, 255), 'summary' => $summary,
            'result' => $result ?: null, 'executed_at' => now(),
        ]);
        $this->audit->record('agent.report', null, $task, $title, ['agent' => $agent], 'agent', $agent);

        return $task;
    }

    public function canDecide(User $user, AgentTask $task): bool
    {
        $agent = app(AgentRegistry::class)->get($task->agent);

        return $user->hasRole('Admin') || ($agent !== null && $user->hasAnyRole($agent->approverRoles()));
    }

    /** A person approves: the action runs now. If it cannot run, the task is marked failed with the reason. */
    public function approve(AgentTask $task, User $user, ?string $note = null): AgentTask
    {
        $task = DB::transaction(function () use ($task, $user, $note) {
            $task = AgentTask::whereKey($task->id)->lockForUpdate()->firstOrFail();
            $this->requireProposed($task);
            $task->update(['status' => AgentTask::APPROVED, 'decided_by' => $user->id, 'decided_at' => now(), 'decision_note' => $note]);

            return $task;
        });

        $agent = app(AgentRegistry::class)->get($task->agent);

        try {
            if (! $agent) {
                throw new \RuntimeException("The {$task->agent} agent no longer exists.");
            }
            // A proposal can concern any branch's stock, whichever branch the approver works in.
            $result = app(BranchContext::class)->withAll(fn () => DB::transaction(fn () => $agent->execute($task->fresh(), $user)));
            $task->update(['status' => AgentTask::DONE, 'result' => $result ?: null, 'executed_at' => now(), 'error' => null]);
            $this->audit->record('agent.approved', $user, $task, $this->auditTitle($task), ['agent' => $task->agent, 'type' => $task->type, 'result' => $result]);
        } catch (\Throwable $e) {
            $message = $e instanceof ValidationException ? collect($e->errors())->flatten()->first() : $e->getMessage();
            $task->update(['status' => AgentTask::FAILED, 'error' => $message, 'executed_at' => now()]);
            $this->audit->record('agent.failed', $user, $task, $this->auditTitle($task), ['agent' => $task->agent, 'error' => $message]);

            throw ValidationException::withMessages(['task' => __('Could not carry this out: :message', ['message' => $message])]);
        }

        return $task->fresh();
    }

    public function reject(AgentTask $task, User $user, string $reason): AgentTask
    {
        return DB::transaction(function () use ($task, $user, $reason) {
            $task = AgentTask::whereKey($task->id)->lockForUpdate()->firstOrFail();
            $this->requireProposed($task);
            $task->update(['status' => AgentTask::REJECTED, 'decided_by' => $user->id, 'decided_at' => now(), 'decision_note' => $reason]);
            $this->audit->record('agent.rejected', $user, $task, $this->auditTitle($task), ['agent' => $task->agent, 'reason' => $reason]);

            return $task;
        });
    }

    /** What the audit log says about a task. A chat request's title names the customer, so its audit entry only says what kind of request it was. */
    private function auditTitle(AgentTask $task): string
    {
        return str_starts_with((string) $task->type, 'chat_') ? "Chat request ({$task->type})" : (string) $task->title;
    }

    private function requireProposed(AgentTask $task): void
    {
        if ($task->status !== AgentTask::PROPOSED) {
            throw ValidationException::withMessages(['task' => __('This proposal is already :status.', ['status' => $task->status])]);
        }
    }
}
