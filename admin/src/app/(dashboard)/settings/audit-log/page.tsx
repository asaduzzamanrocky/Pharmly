"use client";

import { useState } from "react";
import { Bot } from "lucide-react";
import { Pagination, SearchBox, TableState, selectClass, thClass } from "@/components/ui/data-table-parts";
import { useAuth } from "@/components/providers/AuthProvider";
import { usePaginated } from "@/lib/useResource";
import { cn, formatDhakaTime } from "@/lib/utils";
import { useLang } from "@/lib/i18n";

interface Entry {
  id: number;
  at: string;
  action: string;
  actor: "user" | "agent" | "system";
  who: string | null;
  description: string | null;
  meta: Record<string, unknown> | null;
  tokens_in: number | null;
  tokens_out: number | null;
  cost: string | null;
  ip: string | null;
}

/** Settings changes carry the old and the new value of every setting that changed. */
function changesOf(meta: Entry["meta"]): [string, { old: unknown; new: unknown }][] {
  const c = meta && (meta as { changes?: Record<string, { old: unknown; new: unknown }> }).changes;
  return c && typeof c === "object" ? Object.entries(c) : [];
}

const GROUPS = [
  ["", "Everything"],
  ["agent", "AI agents"],
  ["staff", "Staff and passwords"],
  ["stock", "Stock changes"],
  ["sale", "Sales, returns, discounts"],
  ["order", "Online orders and refunds"],
  ["medicine", "Price changes"],
  ["expense", "Expenses"],
  ["settings", "Settings changes"],
  ["branch", "Branch changes"],
  ["shift", "Cash shifts"],
  ["transfer", "Transfers"],
  ["auth", "Failed logins"],
] as const;

/** The audit trail: who did what, and what the AI agents did. Read-only, Admin only. */
export default function AuditLogPage() {
  const { t } = useLang();
  const { hasRole } = useAuth();
  const [action, setAction] = useState("");
  const [open, setOpen] = useState<number | null>(null);
  const list = usePaginated<Entry>("/api/audit-logs", 25, { action });

  if (!hasRole("Admin")) return <p className="text-muted-foreground">Only an Admin can read the audit log.</p>;

  return (
    <div className="space-y-6">
      <div>
        <h1 className="text-2xl font-bold text-foreground">{t("Audit Log")}</h1>
        <p className="text-muted-foreground mt-1">Important actions by staff, the system and the AI agents. Entries can never be changed or deleted.</p>
      </div>
      <div className="bg-card rounded-xl border border-border p-4 flex flex-col sm:flex-row gap-3">
        <SearchBox value={list.search} onChange={list.setSearch} placeholder="Search the description..." />
        <select className={cn(selectClass, "sm:w-56")} value={action} onChange={(e) => { setAction(e.target.value); list.setPage(1); }} aria-label="Kind of action">
          {GROUPS.map(([k, l]) => <option key={k} value={k}>{l}</option>)}
        </select>
      </div>
      <div className="bg-card rounded-xl border border-border overflow-hidden">
        <div className="overflow-x-auto">
          <table className="w-full">
            <thead>
              <tr className="border-b border-border">
                <th className={cn(thClass, "text-left")}>When</th>
                <th className={cn(thClass, "text-left")}>Who</th>
                <th className={cn(thClass, "text-left")}>What</th>
              </tr>
            </thead>
            <tbody className="divide-y divide-border">
              <TableState colSpan={3} loading={list.loading} error={list.error} empty={list.items.length === 0} emptyText="Nothing logged for this selection." onRetry={list.reload} />
              {!list.error && list.items.map((e) => (
                <tr key={e.id} className="align-top hover:bg-muted/30 cursor-pointer" onClick={() => setOpen(open === e.id ? null : e.id)}>
                  <td className="px-5 py-3 text-sm whitespace-nowrap">{formatDhakaTime(e.at)}</td>
                  <td className="px-5 py-3 text-sm">{e.actor === "agent" && <Bot className="h-3.5 w-3.5 inline mr-1 text-accent" />}{e.who ?? e.actor}{e.ip && <p className="text-[11px] text-muted-foreground">{e.ip}</p>}</td>
                  <td className="px-5 py-3 text-sm">
                    <span className="font-mono text-[11px] text-muted-foreground">{e.action}</span>
                    <p>{e.description}</p>
                    {changesOf(e.meta).map(([key, c]) => (
                      <p key={key} className="text-[12px]"><span className="font-medium">{key}</span>: <span className="text-muted-foreground line-through">{String(c.old ?? "(empty)")}</span> &rarr; <span className="font-medium">{String(c.new ?? "(empty)")}</span></p>
                    ))}
                    {e.cost !== null && <p className="text-[11px] text-muted-foreground">{e.tokens_in} in / {e.tokens_out} out tokens · cost {e.cost}</p>}
                    {open === e.id && e.meta && <pre className="mt-2 text-[11px] bg-muted/40 rounded p-2 whitespace-pre-wrap break-words">{JSON.stringify(e.meta, null, 2)}</pre>}
                  </td>
                </tr>
              ))}
            </tbody>
          </table>
        </div>
        <Pagination meta={list.meta} label="entries" onPage={list.setPage} />
      </div>
    </div>
  );
}
