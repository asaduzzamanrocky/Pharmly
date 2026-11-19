"use client";

import { useEffect, useState } from "react";
import { MessageSquare } from "lucide-react";
import { toast } from "sonner";
import { Button } from "@/components/ui/button";
import { Pagination, SearchBox, TableState, selectClass, thClass } from "@/components/ui/data-table-parts";
import { useAuth } from "@/components/providers/AuthProvider";
import { api } from "@/lib/api";
import { describeError, usePaginated } from "@/lib/useResource";
import { cn, formatDhakaTime } from "@/lib/utils";

type Status = "new" | "contacted" | "available" | "cancelled" | "fulfilled";

interface RequestRow {
  id: number;
  medicine_id: number | null;
  name: string;
  in_catalogue: boolean;
  strength: string | null;
  dosage_form: string | null;
  quantity: number;
  customer: { name: string; phone: string };
  note: string | null;
  staff_note: string | null;
  status: Status;
  assigned_to: { id: number; name: string } | null;
  requested_at: string;
  available_at: string | null;
  notified_at: string | null;
}

interface Summary {
  counts: Record<Status, number>;
  demand: { medicine_id: number | null; name: string; requests: number; quantity: number }[];
}

const TABS: { key: "" | Status; label: string }[] = [
  { key: "", label: "All" },
  { key: "new", label: "New" },
  { key: "contacted", label: "Contacted" },
  { key: "available", label: "Available" },
  { key: "fulfilled", label: "Fulfilled" },
  { key: "cancelled", label: "Cancelled" },
];

const COLOR: Record<Status, string> = {
  new: "bg-info/10 text-info border-info/20",
  contacted: "bg-warning/10 text-warning border-warning/20",
  available: "bg-success/10 text-success border-success/20",
  fulfilled: "bg-muted text-muted-foreground border-border",
  cancelled: "bg-destructive/10 text-destructive border-destructive/20",
};

export default function MedicineRequestsPage() {
  const { hasRole, user } = useAuth();
  const allowed = hasRole("Admin", "Manager", "Pharmacist");
  const [tab, setTab] = useState<"" | Status>("");
  const [medicineId, setMedicineId] = useState("");
  const [from, setFrom] = useState("");
  const [to, setTo] = useState("");
  const [busy, setBusy] = useState<number | null>(null);
  const [summary, setSummary] = useState<Summary | null>(null);
  const list = usePaginated<RequestRow>("/api/medicine-requests", 10, { status: tab, medicine_id: medicineId, from, to });

  const loadSummary = () => api.get<Summary>("/api/medicine-requests/summary").then(setSummary).catch(() => {});
  useEffect(() => {
    if (!allowed) return;
    const t = setTimeout(loadSummary, 0);
    return () => clearTimeout(t);
  }, [allowed]);

  if (!allowed) return <p className="text-muted-foreground">Only the pharmacy team can see medicine requests.</p>;

  const act = async (r: RequestRow, body: Record<string, unknown> | "notify") => {
    setBusy(r.id);
    try {
      if (body === "notify") {
        await api.post(`/api/medicine-requests/${r.id}/notify`);
        toast.success("Message sent (the fake SMS driver only writes it to the log)");
      } else {
        await api.put(`/api/medicine-requests/${r.id}`, body);
        toast.success("Request updated");
      }
      await Promise.all([list.reload(), loadSummary()]);
    } catch (e) {
      toast.error(describeError(e).message);
    } finally {
      setBusy(null);
    }
  };

  return (
    <div className="space-y-6">
      <div>
        <h1 className="text-2xl font-bold text-foreground">Medicine Requests</h1>
        <p className="text-muted-foreground mt-1">
          Customers asking for medicines you do not stock. A request reserves nothing and takes no money. When the medicine is received into stock, its requests turn to &quot;Available&quot;.
        </p>
      </div>

      {summary && (
        <div className="grid lg:grid-cols-3 gap-4">
          <div className="bg-card rounded-xl border border-border p-4 lg:col-span-2">
            <h3 className="font-semibold mb-2">Most requested missing medicines</h3>
            {summary.demand.length === 0 ? (
              <p className="text-sm text-muted-foreground">No open requests.</p>
            ) : (
              <ol className="space-y-1 text-sm">
                {summary.demand.map((d, i) => (
                  <li key={`${d.medicine_id}-${d.name}`} className="flex items-center justify-between gap-2">
                    <span>
                      <span className="text-muted-foreground mr-1.5">{i + 1}.</span>
                      {d.name}
                    </span>
                    <span className="flex items-center gap-3">
                      <span className="text-muted-foreground">
                        {d.requests} request{d.requests === 1 ? "" : "s"} · {d.quantity} units
                      </span>
                      {d.medicine_id && (
                        <button className="text-xs text-accent underline" onClick={() => { setMedicineId(String(d.medicine_id)); list.setPage(1); }}>
                          Show
                        </button>
                      )}
                    </span>
                  </li>
                ))}
              </ol>
            )}
          </div>
          <div className="bg-card rounded-xl border border-border p-4 text-sm space-y-1">
            <h3 className="font-semibold mb-2">Open now</h3>
            <p>New: <b>{summary.counts.new}</b></p>
            <p>Contacted: <b>{summary.counts.contacted}</b></p>
            <p>Available (stock arrived): <b>{summary.counts.available}</b></p>
          </div>
        </div>
      )}

      <div className="bg-card rounded-xl border border-border p-4 space-y-3">
        <SearchBox value={list.search} onChange={list.setSearch} placeholder="Search medicine, customer name or phone..." />
        <div className="flex flex-wrap gap-1.5">
          {TABS.map((t) => (
            <button
              key={t.key}
              onClick={() => { setTab(t.key); list.setPage(1); }}
              className={cn("px-3 py-1.5 rounded-lg text-xs font-medium border", tab === t.key ? "bg-accent text-accent-foreground border-accent" : "border-border text-muted-foreground hover:bg-muted")}
            >
              {t.label}
            </button>
          ))}
        </div>
        <div className="flex flex-wrap items-end gap-3 text-xs">
          <label>
            <span className="block text-muted-foreground mb-1">From</span>
            <input type="date" className={selectClass} value={from} onChange={(e) => { setFrom(e.target.value); list.setPage(1); }} />
          </label>
          <label>
            <span className="block text-muted-foreground mb-1">To</span>
            <input type="date" className={selectClass} value={to} onChange={(e) => { setTo(e.target.value); list.setPage(1); }} />
          </label>
          {(medicineId || from || to) && (
            <button className="text-accent underline pb-2" onClick={() => { setMedicineId(""); setFrom(""); setTo(""); }}>
              Clear medicine and dates
            </button>
          )}
        </div>
      </div>

      <div className="bg-card rounded-xl border border-border overflow-hidden">
        <div className="overflow-x-auto">
          <table className="w-full">
            <thead>
              <tr className="border-b border-border">
                <th className={cn(thClass, "text-left")}>Medicine</th>
                <th className={cn(thClass, "text-left")}>Customer</th>
                <th className={cn(thClass, "text-left")}>Status</th>
                <th className={cn(thClass, "text-right")}>Actions</th>
              </tr>
            </thead>
            <tbody className={cn("divide-y divide-border", list.loading && list.items.length > 0 && "opacity-60")}>
              <TableState colSpan={4} loading={list.loading} error={list.error} empty={list.items.length === 0} emptyText="No requests here." onRetry={list.reload} />
              {!list.error &&
                list.items.map((r) => (
                  <tr key={r.id} data-testid={`request-${r.id}`}>
                    <td className="px-5 py-3.5 text-sm">
                      <span className="font-medium">{r.name}</span>
                      <p className="text-[11px] text-muted-foreground">
                        {[r.strength, r.dosage_form].filter(Boolean).join(" · ")}
                        {r.strength || r.dosage_form ? " · " : ""}qty {r.quantity}
                        {!r.in_catalogue ? " · not in catalogue" : ""}
                      </p>
                      {r.note && <p className="text-[11px] text-muted-foreground">Note: {r.note}</p>}
                    </td>
                    <td className="px-5 py-3.5 text-sm">
                      {r.customer.name}
                      <p className="text-[11px] text-muted-foreground">{r.customer.phone} · {formatDhakaTime(r.requested_at)}</p>
                      {r.assigned_to && <p className="text-[11px] text-muted-foreground">Handled by {r.assigned_to.name}</p>}
                    </td>
                    <td className="px-5 py-3.5 text-sm">
                      <span className={cn("inline-flex px-2 py-0.5 rounded-full text-xs font-medium border capitalize", COLOR[r.status])}>{r.status}</span>
                      {r.notified_at && <p className="text-[11px] text-muted-foreground">SMS sent {formatDhakaTime(r.notified_at)}</p>}
                    </td>
                    <td className="px-5 py-3.5 text-right">
                      <div className="flex flex-wrap gap-1.5 justify-end">
                        {r.status === "new" && (
                          <Button size="sm" variant="outline" disabled={busy === r.id} onClick={() => act(r, { status: "contacted", assigned_to: user.id })}>
                            Mark contacted
                          </Button>
                        )}
                        {(r.status === "new" || r.status === "contacted") && (
                          <Button size="sm" variant="outline" disabled={busy === r.id} onClick={() => act(r, { status: "available" })}>
                            Mark available
                          </Button>
                        )}
                        {r.status === "available" && (
                          <Button size="sm" variant="outline" disabled={busy === r.id} onClick={() => act(r, "notify")}>
                            <MessageSquare className="h-3.5 w-3.5 mr-1" />
                            {r.notified_at ? "Send SMS again" : "Send SMS"}
                          </Button>
                        )}
                        {(r.status === "contacted" || r.status === "available") && (
                          <Button size="sm" disabled={busy === r.id} onClick={() => act(r, { status: "fulfilled" })}>
                            Mark fulfilled
                          </Button>
                        )}
                        {r.status !== "cancelled" && r.status !== "fulfilled" && (
                          <Button size="sm" variant="outline" disabled={busy === r.id} onClick={() => act(r, { status: "cancelled" })}>
                            Cancel
                          </Button>
                        )}
                      </div>
                    </td>
                  </tr>
                ))}
            </tbody>
          </table>
        </div>
        <Pagination meta={list.meta} label="requests" onPage={list.setPage} />
      </div>
    </div>
  );
}
