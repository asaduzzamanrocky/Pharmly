"use client";

import { useEffect, useState } from "react";
import { Loader2, Plus, Search } from "lucide-react";
import { toast } from "sonner";
import { Button } from "@/components/ui/button";
import { Dialog, DialogContent, DialogDescription, DialogHeader, DialogTitle } from "@/components/ui/dialog";
import { Pagination, selectClass } from "@/components/ui/data-table-parts";
import { useAuth } from "@/components/providers/AuthProvider";
import { api, type Paginated } from "@/lib/api";
import { UNIT_LABEL, unitSizes, type PurchaseUnit } from "@/lib/purchasing";
import { breakdown, medicineLabel, type BatchRow, type StockMedicine } from "@/lib/stock";
import { describeError, usePaginated } from "@/lib/useResource";
import { cn, formatDhakaTime } from "@/lib/utils";
import { useLang } from "@/lib/i18n";

interface Transfer {
  id: number;
  transfer_no: string;
  status: "pending" | "completed" | "rejected";
  from: { id: number; name: string };
  to: { id: number; name: string };
  note: string | null;
  requested_by: string | null;
  requested_at: string;
  decided_by: string | null;
  decided_at: string | null;
  decision_note: string | null;
  can_decide: boolean;
  items: { id: number; medicine: StockMedicine; batch_no: string; expiry_date: string; base_qty: number }[];
}

interface BranchList {
  my_branch_id: number;
  current_branch_id: number | null;
  branches: { id: number; name: string; is_active: boolean }[];
}

const STATUS = {
  pending: "bg-warning/10 text-warning border-warning/20",
  completed: "bg-success/10 text-success border-success/20",
  rejected: "bg-muted text-muted-foreground border-border",
} as const;

interface Line {
  batch: BatchRow;
  unit: PurchaseUnit;
  qty: string;
}

function RequestDialog({ open, branches, onClose, onSaved }: { open: boolean; branches: BranchList | null; onClose: () => void; onSaved: () => void }) {
  const { hasRole } = useAuth();
  const [toId, setToId] = useState("");
  const [note, setNote] = useState("");
  const [term, setTerm] = useState("");
  const [found, setFound] = useState<BatchRow[]>([]);
  const [lines, setLines] = useState<Line[]>([]);
  const [saving, setSaving] = useState(false);
  const [error, setError] = useState<string | null>(null);

  const from = branches?.current_branch_id ?? branches?.my_branch_id;

  useEffect(() => {
    if (!open) return;
    const t = setTimeout(() => {
      setToId("");
      setNote("");
      setTerm("");
      setFound([]);
      setLines([]);
      setError(null);
    }, 0);
    return () => clearTimeout(t);
  }, [open]);

  useEffect(() => {
    const q = term.trim();
    if (q.length < 2) return;
    let current = true;
    const t = setTimeout(() => {
      api.get<Paginated<BatchRow>>("/api/batches", { search: q, per_page: 8 }).then((r) => current && setFound(r.data.filter((b) => b.qty_available > 0 && b.status === "active"))).catch(() => current && setFound([]));
    }, 300);
    return () => {
      current = false;
      clearTimeout(t);
    };
  }, [term]);

  const save = async () => {
    setSaving(true);
    setError(null);
    try {
      await api.post("/api/stock-transfers", {
        from_branch_id: hasRole("Admin") ? from : undefined,
        to_branch_id: Number(toId),
        note: note || null,
        items: lines.map((l) => ({ batch_id: l.batch.id, purchase_unit: l.unit, quantity: parseInt(l.qty, 10) || 0 })),
      });
      toast.success("Transfer requested");
      onSaved();
    } catch (e) {
      setError(describeError(e).message);
    } finally {
      setSaving(false);
    }
  };

  const setLine = (i: number, patch: Partial<Line>) => setLines((ls) => ls.map((l, k) => (k === i ? { ...l, ...patch } : l)));

  return (
    <Dialog open={open} onOpenChange={(o) => !o && !saving && onClose()}>
      <DialogContent className="max-w-2xl max-h-[90vh] overflow-y-auto">
        <DialogHeader>
          <DialogTitle>Request a stock transfer</DialogTitle>
          <DialogDescription>Stock leaves {branches?.branches.find((b) => b.id === from)?.name ?? "your branch"} only after the sending branch&apos;s manager approves.</DialogDescription>
        </DialogHeader>
        <div className="space-y-3 text-sm">
          <label className="block">Send to
            <select className={cn(selectClass, "mt-1 w-full")} value={toId} onChange={(e) => setToId(e.target.value)}>
              <option value="">Choose a branch...</option>
              {branches?.branches.filter((b) => b.is_active && b.id !== from).map((b) => <option key={b.id} value={b.id}>{b.name}</option>)}
            </select>
          </label>
          <div className="relative">
            <Search className="absolute left-3 top-1/2 -translate-y-1/2 h-4 w-4 text-muted-foreground" />
            <input className="w-full pl-9 pr-3 py-2.5 rounded-lg border border-border bg-background" placeholder="Search a batch to send (medicine or batch no)..." value={term} onChange={(e) => setTerm(e.target.value)} aria-label="Search batch" />
            {found.length > 0 && (
              <ul className="mt-1 rounded-lg border border-border bg-card max-h-48 overflow-auto">
                {found.map((b) => (
                  <li key={b.id}>
                    <button type="button" className="w-full text-left px-3 py-2 hover:bg-muted" onClick={() => { setLines((ls) => ls.some((l) => l.batch.id === b.id) ? ls : [...ls, { batch: b, unit: "unit", qty: "1" }]); setFound([]); setTerm(""); }}>
                      {medicineLabel(b.medicine)} · batch <span className="font-mono">{b.batch_no}</span>
                      <span className="block text-[11px] text-muted-foreground">{breakdown(b.qty_available, b.medicine)} · exp {b.expiry_date}</span>
                    </button>
                  </li>
                ))}
              </ul>
            )}
          </div>
          {lines.map((l, i) => {
            const sizes = unitSizes(l.batch.medicine);
            const size = sizes[l.unit] ?? 1;
            const base = (parseInt(l.qty, 10) || 0) * size;
            return (
              <div key={l.batch.id} className="grid grid-cols-12 gap-2 items-center rounded-lg border border-border p-2">
                <p className="col-span-12 sm:col-span-5">{medicineLabel(l.batch.medicine)} <span className="font-mono text-xs">{l.batch.batch_no}</span></p>
                <select className={cn(selectClass, "col-span-5 sm:col-span-3")} value={l.unit} onChange={(e) => setLine(i, { unit: e.target.value as PurchaseUnit })} aria-label="Unit">
                  {(Object.keys(sizes) as PurchaseUnit[]).map((u) => <option key={u} value={u}>{UNIT_LABEL[u]}</option>)}
                </select>
                <input type="number" min={1} className={cn(selectClass, "col-span-4 sm:col-span-2")} value={l.qty} onChange={(e) => setLine(i, { qty: e.target.value })} aria-label="Quantity" />
                <button type="button" className="col-span-3 sm:col-span-2 text-xs text-destructive text-right" onClick={() => setLines((ls) => ls.filter((_, k) => k !== i))}>Remove</button>
                <p className={cn("col-span-12 text-[11px]", base > l.batch.qty_available ? "text-destructive" : "text-muted-foreground")}>{base} in the smallest unit · {breakdown(l.batch.qty_available, l.batch.medicine)} available</p>
              </div>
            );
          })}
          <input className={cn(selectClass, "w-full")} placeholder="Note (optional)" value={note} onChange={(e) => setNote(e.target.value)} maxLength={255} />
          {error && <p role="alert" className="text-destructive">{error}</p>}
          <div className="flex justify-end"><Button disabled={saving || !toId || lines.length === 0} onClick={save}>{saving && <Loader2 className="h-4 w-4 mr-2 animate-spin" />}Request transfer</Button></div>
        </div>
      </DialogContent>
    </Dialog>
  );
}

function TransferCard({ t, onChanged }: { t: Transfer; onChanged: () => void }) {
  const [busy, setBusy] = useState(false);
  const [rejecting, setRejecting] = useState(false);
  const [reason, setReason] = useState("");

  const act = async (action: "approve" | "reject") => {
    setBusy(true);
    try {
      await api.post(`/api/stock-transfers/${t.id}/${action}`, action === "reject" ? { reason: reason.trim() } : undefined);
      toast.success(action === "approve" ? "Approved: the stock has moved" : "Rejected");
    } catch (e) {
      toast.error(describeError(e).message);
    } finally {
      setBusy(false);
      onChanged();
    }
  };

  return (
    <div className="bg-card rounded-xl border border-border p-4 space-y-2">
      <div className="flex flex-wrap items-center gap-2">
        <span className="font-mono text-sm">{t.transfer_no}</span>
        <span className={cn("inline-flex px-2 py-0.5 rounded-full text-xs font-medium border capitalize", STATUS[t.status])}>{t.status}</span>
        <span className="text-xs text-muted-foreground ml-auto">{formatDhakaTime(t.requested_at)}{t.requested_by ? ` · ${t.requested_by}` : ""}</span>
      </div>
      <p className="font-semibold">{t.from.name} &rarr; {t.to.name}</p>
      <ul className="text-sm list-disc list-inside">
        {t.items.map((i) => <li key={i.id}>{medicineLabel(i.medicine)} · batch {i.batch_no} (exp {i.expiry_date}): {breakdown(i.base_qty, i.medicine)}</li>)}
      </ul>
      {t.note && <p className="text-sm text-muted-foreground">Note: {t.note}</p>}
      {t.decided_by && <p className="text-xs text-muted-foreground">{t.status === "rejected" ? "Rejected" : "Approved"} by {t.decided_by}{t.decision_note ? ` · ${t.decision_note}` : ""}</p>}
      {t.can_decide && (
        <div className="space-y-2">
          {rejecting && <input className={cn(selectClass, "w-full")} placeholder="Why? (required)" value={reason} onChange={(e) => setReason(e.target.value)} maxLength={200} />}
          <div className="flex gap-2 justify-end">
            {rejecting ? <Button variant="destructive" disabled={busy || !reason.trim()} onClick={() => act("reject")}>Reject</Button> : <Button variant="outline" disabled={busy} onClick={() => setRejecting(true)}>Reject&hellip;</Button>}
            <Button disabled={busy} onClick={() => act("approve")}>Approve and move the stock</Button>
          </div>
        </div>
      )}
    </div>
  );
}

export default function TransfersPage() {
  const { t } = useLang();
  const { hasRole } = useAuth();
  const allowed = hasRole("Admin", "Manager", "Pharmacist");
  const [status, setStatus] = useState("pending");
  const [branches, setBranches] = useState<BranchList | null>(null);
  const [open, setOpen] = useState(false);
  const list = usePaginated<Transfer>("/api/stock-transfers", 10, { status });

  useEffect(() => {
    const t = setTimeout(() => {
      api.get<BranchList>("/api/branches").then(setBranches).catch(() => {});
    }, 0);
    return () => clearTimeout(t);
  }, []);

  if (!allowed) return <p className="text-muted-foreground">Only the pharmacy team can use stock transfers.</p>;

  return (
    <div className="space-y-6">
      <div className="flex flex-col sm:flex-row sm:items-center sm:justify-between gap-3">
        <div>
          <h1 className="text-2xl font-bold text-foreground">{t("Stock Transfers")}</h1>
          <p className="text-muted-foreground mt-1">Move stock between branches. The sending branch&apos;s manager approves; the stock moves batch by batch with its expiry date and cost.</p>
        </div>
        {(branches?.branches.length ?? 0) > 1 && <Button onClick={() => setOpen(true)}><Plus className="h-4 w-4 mr-2" />Request a transfer</Button>}
      </div>
      {branches && branches.branches.length <= 1 && <p className="rounded-lg bg-muted/40 p-3 text-sm text-muted-foreground">There is only one branch. An Admin can add more under Settings &rarr; Branches.</p>}
      <div className="flex gap-1.5">
        {["pending", "completed", "rejected", ""].map((s) => (
          <button key={s} onClick={() => { setStatus(s); list.setPage(1); }} className={cn("px-3 py-1.5 rounded-lg text-xs font-medium border capitalize", status === s ? "bg-accent text-accent-foreground border-accent" : "border-border text-muted-foreground hover:bg-muted")}>{s || "All"}</button>
        ))}
      </div>
      {list.error && <p role="alert" className="text-destructive">{list.error}</p>}
      {!list.loading && !list.error && list.items.length === 0 && <p className="text-muted-foreground">No transfers here.</p>}
      <div className="space-y-3">{list.items.map((t) => <TransferCard key={t.id} t={t} onChanged={list.reload} />)}</div>
      <div className="bg-card rounded-xl border border-border"><Pagination meta={list.meta} label="transfers" onPage={list.setPage} /></div>
      <RequestDialog open={open} branches={branches} onClose={() => setOpen(false)} onSaved={() => { setOpen(false); list.reload(); }} />
    </div>
  );
}
