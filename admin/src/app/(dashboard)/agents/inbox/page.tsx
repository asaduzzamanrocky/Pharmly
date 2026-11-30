"use client";

import { useCallback, useEffect, useState } from "react";
import { Bot, Loader2, Play } from "lucide-react";
import { toast } from "sonner";
import { Button } from "@/components/ui/button";
import { Pagination, selectClass } from "@/components/ui/data-table-parts";
import { useAuth } from "@/components/providers/AuthProvider";
import { api } from "@/lib/api";
import { describeError, usePaginated } from "@/lib/useResource";
import { cn, formatDhakaTime } from "@/lib/utils";
import { useLang } from "@/lib/i18n";

interface AgentInfo {
  key: string;
  label: string;
  description: string;
  schedule: string | null;
  approver_roles: string[];
  waiting: number;
  can_run: boolean;
}

interface Task {
  id: number;
  agent: string;
  agent_label: string;
  type: string;
  status: "proposed" | "approved" | "rejected" | "done" | "failed";
  title: string;
  summary: string | null;
  proposal: { display?: string[] } & Record<string, unknown> | null;
  result: Record<string, unknown> | null;
  error: string | null;
  created_at: string;
  decided_by: string | null;
  decided_at: string | null;
  decision_note: string | null;
  can_decide: boolean;
}

const STATUS_STYLE: Record<Task["status"], string> = {
  proposed: "bg-warning/10 text-warning border-warning/20",
  approved: "bg-info/10 text-info border-info/20",
  done: "bg-success/10 text-success border-success/20",
  rejected: "bg-muted text-muted-foreground border-border",
  failed: "bg-destructive/10 text-destructive border-destructive/20",
};

const TABS = [
  ["proposed", "Waiting for you"],
  ["done", "Done"],
  ["rejected", "Rejected"],
  ["failed", "Failed"],
  ["", "All"],
] as const;

function TaskCard({ task, onChanged }: { task: Task; onChanged: () => void }) {
  const [busy, setBusy] = useState(false);
  const [rejecting, setRejecting] = useState(false);
  const [reason, setReason] = useState("");

  const act = async (action: "approve" | "reject") => {
    setBusy(true);
    try {
      await api.post(`/api/agent-tasks/${task.id}/${action}`, action === "reject" ? { reason: reason.trim() } : undefined);
      toast.success(action === "approve" ? "Approved and carried out" : "Rejected");
      setRejecting(false);
      setReason("");
    } catch (e) {
      toast.error(describeError(e).message);
    } finally {
      setBusy(false);
      onChanged();
    }
  };

  const lines = task.proposal?.display ?? [];

  return (
    <div className="bg-card rounded-xl border border-border p-4 space-y-2">
      <div className="flex flex-wrap items-center gap-2">
        <span className="text-xs font-medium text-muted-foreground">{task.agent_label}</span>
        <span className={cn("inline-flex px-2 py-0.5 rounded-full text-xs font-medium border capitalize", STATUS_STYLE[task.status])}>{task.status}</span>
        <span className="text-xs text-muted-foreground ml-auto">{formatDhakaTime(task.created_at)}</span>
      </div>
      <h3 className="font-semibold text-foreground">{task.title}</h3>
      {task.summary && <p className="text-sm text-muted-foreground whitespace-pre-line">{task.summary}</p>}
      {lines.length > 0 && (
        <div className="rounded-lg bg-muted/40 p-3 text-sm">
          <p className="text-xs font-semibold text-muted-foreground mb-1">{task.status === "proposed" ? "If you approve, this will happen:" : "What was proposed:"}</p>
          <ul className="list-disc list-inside space-y-0.5">{lines.map((l, i) => <li key={i}>{l}</li>)}</ul>
        </div>
      )}
      {task.error && <p className="text-sm text-destructive">Could not be carried out: {task.error}</p>}
      {task.decided_by && <p className="text-xs text-muted-foreground">{task.status === "rejected" ? "Rejected" : "Approved"} by {task.decided_by}{task.decided_at ? ` · ${formatDhakaTime(task.decided_at)}` : ""}{task.decision_note ? ` · ${task.decision_note}` : ""}</p>}
      {task.can_decide && (
        <div className="space-y-2 pt-1">
          {rejecting && <input className={cn(selectClass, "w-full")} placeholder="Why? (required)" value={reason} onChange={(e) => setReason(e.target.value)} maxLength={200} />}
          <div className="flex gap-2 justify-end">
            {rejecting
              ? <Button variant="destructive" disabled={busy || !reason.trim()} onClick={() => act("reject")}>Reject</Button>
              : <Button variant="outline" disabled={busy} onClick={() => setRejecting(true)}>Reject&hellip;</Button>}
            <Button disabled={busy} onClick={() => act("approve")}>{busy && <Loader2 className="h-4 w-4 mr-2 animate-spin" />}Approve</Button>
          </div>
        </div>
      )}
    </div>
  );
}

export default function AgentInboxPage() {
  const { t } = useLang();
  const { hasRole } = useAuth();
  const allowed = hasRole("Admin", "Manager", "Pharmacist");
  const [agents, setAgents] = useState<AgentInfo[]>([]);
  const [status, setStatus] = useState<string>("proposed");
  const [agent, setAgent] = useState("");
  const [running, setRunning] = useState<string | null>(null);
  const list = usePaginated<Task>("/api/agent-tasks", 10, { status, agent });

  const loadAgents = useCallback(() => api.get<AgentInfo[]>("/api/agents").then(setAgents).catch(() => {}), []);
  useEffect(() => {
    const t = setTimeout(loadAgents, 0);
    return () => clearTimeout(t);
  }, [loadAgents]);

  const run = async (key: string) => {
    setRunning(key);
    try {
      const r = await api.post<{ created: number }>(`/api/agents/${key}/run`);
      toast.success(`${r.created} new`);
      list.reload();
      loadAgents();
    } catch (e) {
      toast.error(describeError(e).message);
    } finally {
      setRunning(null);
    }
  };

  if (!allowed) return <p className="text-muted-foreground">Only the pharmacy team can see the Agent Inbox.</p>;

  return (
    <div className="space-y-6">
      <div>
        <h1 className="text-2xl font-bold text-foreground">{t("Agent Inbox")}</h1>
        <p className="text-muted-foreground mt-1">The AI agents only suggest. Nothing changes stock, money or orders until a person approves it here.</p>
      </div>

      <div className="grid sm:grid-cols-2 lg:grid-cols-3 gap-3">
        {agents.map((a) => (
          <div key={a.key} className="bg-card rounded-xl border border-border p-4 space-y-1">
            <div className="flex items-center gap-2"><Bot className="h-4 w-4 text-accent" /><p className="font-semibold">{a.label}</p>{a.waiting > 0 && <span className="ml-auto rounded-full bg-warning/15 text-warning text-xs px-2 py-0.5">{a.waiting} waiting</span>}</div>
            <p className="text-xs text-muted-foreground">{a.description}</p>
            <p className="text-[11px] text-muted-foreground">{a.schedule ? `Runs on a schedule (${a.schedule})` : "Runs when something happens"} · approved by {a.approver_roles.join(" / ") || "nobody needed"}</p>
            {a.can_run && <Button size="sm" variant="outline" disabled={running === a.key} onClick={() => run(a.key)}>{running === a.key ? <Loader2 className="h-3.5 w-3.5 mr-1.5 animate-spin" /> : <Play className="h-3.5 w-3.5 mr-1.5" />}Run now</Button>}
          </div>
        ))}
      </div>

      <div className="flex flex-wrap items-center gap-2">
        {TABS.map(([key, label]) => (
          <button key={key} onClick={() => { setStatus(key); list.setPage(1); }}
            className={cn("px-3 py-1.5 rounded-lg text-xs font-medium border", status === key ? "bg-accent text-accent-foreground border-accent" : "border-border text-muted-foreground hover:bg-muted")}>{label}</button>
        ))}
        <select className={cn(selectClass, "ml-auto")} value={agent} onChange={(e) => { setAgent(e.target.value); list.setPage(1); }} aria-label="Agent">
          <option value="">All agents</option>
          {agents.map((a) => <option key={a.key} value={a.key}>{a.label}</option>)}
        </select>
      </div>

      {list.error && <p role="alert" className="text-destructive">{list.error}</p>}
      {list.loading && list.items.length === 0 && <div className="py-8 flex justify-center"><Loader2 className="h-5 w-5 animate-spin text-muted-foreground" /></div>}
      {!list.loading && !list.error && list.items.length === 0 && <p className="text-muted-foreground">Nothing here.</p>}
      <div className="space-y-3">
        {list.items.map((t) => <TaskCard key={t.id} task={t} onChanged={() => { list.reload(); loadAgents(); }} />)}
      </div>
      <div className="bg-card rounded-xl border border-border"><Pagination meta={list.meta} label="proposals" onPage={list.setPage} /></div>
    </div>
  );
}
