<?php

namespace App\Http\Controllers\Api;

use App\Agents\AgentRegistry;
use App\Agents\AgentTaskService;
use App\Http\Controllers\Controller;
use App\Models\AgentTask;
use App\Models\User;
use App\Services\AuditLogger;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\ValidationException;

/** The Agent Inbox: what the agents propose, and the decision of a person. */
class AgentController extends Controller
{
    public function __construct(private AgentRegistry $registry, private AgentTaskService $tasks)
    {
        $this->middleware('auth:sanctum');
    }

    private function present(AgentTask $t, ?User $user = null): array
    {
        $agent = $this->registry->get($t->agent);

        return [
            'id' => $t->id,
            'agent' => $t->agent,
            'agent_label' => $agent?->label() ?? $t->agent,
            'type' => $t->type,
            'status' => $t->status,
            'title' => $t->title,
            'summary' => $t->summary,
            'input' => $t->input,
            'proposal' => $t->proposal,
            'result' => $t->result,
            'error' => $t->error,
            'created_at' => $t->created_at->toIso8601String(),
            'decided_by' => $t->decider?->name,
            'decided_at' => $t->decided_at?->toIso8601String(),
            'decision_note' => $t->decision_note,
            'can_decide' => $user && $t->status === AgentTask::PROPOSED && $this->tasks->canDecide($user, $t),
        ];
    }

    /** GET /api/agents - the agents, their schedule and how many proposals wait. */
    public function agents(Request $request): JsonResponse
    {
        $this->authorize('viewAny', AgentTask::class);

        $waiting = AgentTask::where('status', AgentTask::PROPOSED)->selectRaw('agent, COUNT(*) AS n')->groupBy('agent')->pluck('n', 'agent');
        $can = $request->user()->hasAnyRole(['Admin', 'Manager']);

        return response()->json(collect($this->registry->all())->map(fn ($a, $key) => [
            'key' => $key, 'label' => $a->label(), 'description' => $a->description(), 'schedule' => $a->schedule(),
            'approver_roles' => $a->approverRoles(), 'waiting' => (int) ($waiting[$key] ?? 0),
            'can_run' => $can && $a->schedule() !== null,
        ])->values());
    }

    /** GET /api/agent-tasks?status=&agent= */
    public function index(Request $request): JsonResponse
    {
        $this->authorize('viewAny', AgentTask::class);

        $f = $request->validate([
            'status' => ['nullable', 'in:proposed,approved,rejected,done,failed'],
            'agent' => ['nullable', 'string', 'max:40'],
            'per_page' => ['nullable', 'integer', 'min:1', 'max:100'],
        ]);

        $page = AgentTask::query()->with('decider:id,name')
            ->when($f['status'] ?? null, fn ($q, $s) => $q->where('status', $s))
            ->when($f['agent'] ?? null, fn ($q, $a) => $q->where('agent', $a))
            ->latest('id')->paginate((int) ($f['per_page'] ?? 15))->withQueryString();
        $page->getCollection()->transform(fn (AgentTask $t) => $this->present($t, $request->user()));

        return response()->json($page);
    }

    public function show(Request $request, AgentTask $agentTask): JsonResponse
    {
        $this->authorize('viewAny', AgentTask::class);

        return response()->json($this->present($agentTask->load('decider:id,name'), $request->user()));
    }

    public function approve(Request $request, AgentTask $agentTask): JsonResponse
    {
        $this->authorize('viewAny', AgentTask::class);
        $this->mustBeAbleToDecide($request, $agentTask);
        $data = $request->validate(['note' => ['nullable', 'string', 'max:200']]);

        return response()->json($this->present($this->tasks->approve($agentTask, $request->user(), $data['note'] ?? null)->load('decider:id,name'), $request->user()));
    }

    public function reject(Request $request, AgentTask $agentTask): JsonResponse
    {
        $this->authorize('viewAny', AgentTask::class);
        $this->mustBeAbleToDecide($request, $agentTask);
        $data = $request->validate(['reason' => ['required', 'string', 'max:200']]);

        return response()->json($this->present($this->tasks->reject($agentTask, $request->user(), $data['reason'])->load('decider:id,name'), $request->user()));
    }

    /** POST /api/agents/{agent}/run - run a scheduled agent now (Admin, Manager). */
    public function run(Request $request, string $agent, AuditLogger $audit): JsonResponse
    {
        abort_unless($request->user()->hasAnyRole(['Admin', 'Manager']), 403, 'Only a Manager or Admin can run an agent.');
        $instance = $this->registry->get($agent);
        abort_unless($instance, 404, 'Unknown agent.');

        if ($instance->schedule() === null) {
            throw ValidationException::withMessages(['agent' => __('This agent runs when something happens, not on request.')]);
        }

        $n = $instance->run();
        $audit->record('agent.run', $request->user(), null, "{$instance->label()} run by hand", ['agent' => $agent, 'created' => $n], 'user');

        return response()->json(['created' => $n]);
    }

    private function mustBeAbleToDecide(Request $request, AgentTask $task): void
    {
        abort_unless($this->tasks->canDecide($request->user(), $task), 403, 'You cannot decide this proposal.');
    }
}
