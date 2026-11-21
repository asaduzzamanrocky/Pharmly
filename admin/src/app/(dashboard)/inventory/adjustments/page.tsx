"use client";

import { useEffect, useState } from "react";
import { Loader2, Plus, Search } from "lucide-react";
import { toast } from "sonner";
import { Button } from "@/components/ui/button";
import { Dialog, DialogContent, DialogDescription, DialogHeader, DialogTitle } from "@/components/ui/dialog";
import { Pagination, TableState, selectClass, thClass } from "@/components/ui/data-table-parts";
import PackConfirmDialog, { type PackAnswer, type PackQuestion } from "@/components/purchasing/PackConfirmDialog";
import { effectiveUnit } from "@/lib/packSummary";
import { useAuth } from "@/components/providers/AuthProvider";
import { api, type Paginated } from "@/lib/api";
import { UNIT_LABEL, unitSizes, type PurchaseUnit } from "@/lib/purchasing";
import { breakdown, medicineLabel, type BatchRow, type StockMedicine } from "@/lib/stock";
import { describeError, usePaginated } from "@/lib/useResource";
import { cn, formatDhakaTime } from "@/lib/utils";

import { useLang } from "@/lib/i18n";
import CatalogueSearch from "@/components/stock/CatalogueSearch";
import Link from "next/link";
interface AdjustmentRow {
  id: number;
  at: string;
  quantity: number;
  reason: string;
  by: string | null;
  batch_no: string | null;
  medicine: StockMedicine;
}

const REASONS = ["Damaged", "Lost or stolen", "Counted wrong earlier", "Stock found", "Other"];

function AdjustDialog({ open, onClose, onSaved }: { open: boolean; onClose: () => void; onSaved: () => void }) {
  const { t } = useLang();
  const [term, setTerm] = useState("");
  const [found, setFound] = useState<BatchRow[]>([]);
  const [batch, setBatch] = useState<BatchRow | null>(null);
  const [direction, setDirection] = useState<"decrease" | "increase">("decrease");
  const [unit, setUnit] = useState<PurchaseUnit>("unit");
  const [qty, setQty] = useState("1");
  const [reason, setReason] = useState(REASONS[0]);
  const [detail, setDetail] = useState("");
  const [saving, setSaving] = useState(false);
  const [error, setError] = useState<string | null>(null);
  // Adding stock to a medicine marked "may be a box of strips" / "pack sizes not worked out" asks the pack-size question first.
  const [question, setQuestion] = useState<PackQuestion | null>(null);

  useEffect(() => {
    if (!open) return;
    const t = setTimeout(() => {
      setTerm("");
      setFound([]);
      setBatch(null);
      setDirection("decrease");
      setUnit("unit");
      setQty("1");
      setReason(REASONS[0]);
      setDetail("");
      setError(null);
      setQuestion(null);
    }, 0);
    return () => clearTimeout(t);
  }, [open]);

  useEffect(() => {
    const q = term.trim();
    if (q.length < 2) return;
    let current = true;
    const t = setTimeout(() => {
      api.get<Paginated<BatchRow>>("/api/batches", { search: q, per_page: 8 }).then((r) => current && setFound(r.data)).catch(() => current && setFound([]));
    }, 300);
    return () => {
      current = false;
      clearTimeout(t);
    };
  }, [term]);

  const sizes = batch ? unitSizes(batch.medicine) : {};
  const base = (parseInt(qty, 10) || 0) * (sizes[unit] ?? 1);
  const after = batch ? batch.qty_available + (direction === "increase" ? base : -base) : 0;

  const post = async (answer?: PackAnswer, useUnit: PurchaseUnit = unit) => {
    if (!batch) return;
    setSaving(true);
    setError(null);
    try {
      await api.post("/api/stock-adjustments", {
        batch_id: batch.id, direction, purchase_unit: useUnit, quantity: parseInt(qty, 10) || 0,
        reason: detail.trim() ? `${reason}: ${detail.trim()}` : reason,
        ...(answer ? { pack_confirm: answer } : {}),
      });
      toast.success(t("Stock adjusted"));
      onSaved();
    } catch (e) {
      setError(describeError(e).message);
    } finally {
      setSaving(false);
    }
  };

  const save = async () => {
    if (!batch) return;
    if (direction === "increase") {
      setSaving(true);
      try {
        const check = await api.post<{ needs_confirmation: PackQuestion[] }>("/api/batches/pack-check", { medicine_ids: [batch.medicine.id] });
        if (check.needs_confirmation.length > 0) {
          setQuestion(check.needs_confirmation[0]);
          setSaving(false);
          return;
        }
      } catch (e) {
        setError(describeError(e).message);
        setSaving(false);
        return;
      }
    }
    await post();
  };

  /** The receiver confirmed the answer (and, for a correction, the summary line): the typed count is kept and counted with the confirmed sizes. */
  const answered = (answers: Record<number, PackAnswer>) => {
    if (!batch) return;
    const a = answers[batch.medicine.id];
    setQuestion(null);
    const medicine = { ...batch.medicine, units_per_strip: a.units_per_strip, strips_per_box: a.strips_per_box };
    const useUnit = effectiveUnit(unit, a) as PurchaseUnit;
    setBatch({ ...batch, medicine });
    setUnit(useUnit);
    void post(a, useUnit);
  };

  return (
    <>
    <Dialog open={open} onOpenChange={(o) => !o && !saving && !question && onClose()}>
      <DialogContent className="max-w-lg max-h-[90vh] overflow-y-auto">
        <DialogHeader>
          <DialogTitle>{t("Adjust stock")}</DialogTitle>
          <DialogDescription>{t("Correct the quantity of one batch. It is recorded as a stock movement with your name and the reason, and it is written to the audit log.")}</DialogDescription>
        </DialogHeader>
        <div className="space-y-3 text-sm">
          {!batch ? (
            <div className="relative space-y-2">
              {/* A positive adjustment starts from the whole catalogue: pick the medicine, then one of its batches (no batch yet: receive it as new stock) */}
              <CatalogueSearch testId="adjust-catalogue" onPick={(m) => setTerm(m.name)} />
              <p className="text-[11px] text-muted-foreground">{t("No batch of it yet?")} <Link href="/inventory/receive-stock" className="underline text-accent">{t("Receive it as new stock")}</Link></p>
              <Search className="absolute left-3 top-1/2 -translate-y-1/2 h-4 w-4 text-muted-foreground" />
              <input className="w-full pl-9 pr-3 py-2.5 rounded-lg border border-border bg-background" placeholder={t("Search medicine or batch number...")} value={term} onChange={(e) => setTerm(e.target.value)} aria-label={t("Search batch")} />
              {found.length > 0 && (
                <ul className="mt-1 rounded-lg border border-border bg-card max-h-56 overflow-auto">
                  {found.map((b) => (
                    <li key={b.id}><button type="button" className="w-full text-left px-3 py-2 hover:bg-muted" onClick={() => { setBatch(b); setFound([]); }}>{medicineLabel(b.medicine)} · batch <span className="font-mono">{b.batch_no}</span><span className="block text-[11px] text-muted-foreground">{breakdown(b.qty_available, b.medicine)} · exp {b.expiry_date}</span></button></li>
                  ))}
                </ul>
              )}
            </div>
          ) : (
            <div className="rounded-lg bg-muted/40 p-3 flex justify-between gap-3">
              <p><b>{medicineLabel(batch.medicine)}</b> {t("· batch")} <span className="font-mono">{batch.batch_no}</span><span className="block text-[11px] text-muted-foreground">Now {breakdown(batch.qty_available, batch.medicine)} ({batch.qty_available} in the smallest unit)</span></p>
              <button type="button" className="text-xs underline" onClick={() => setBatch(null)}>{t("Change")}</button>
            </div>
          )}
          {batch && (
            <>
              <div className="grid grid-cols-3 gap-3">
                <label className="block">{t("Change")}
                  <select className={cn(selectClass, "mt-1 w-full")} value={direction} onChange={(e) => setDirection(e.target.value as "decrease" | "increase")}>
                    <option value="decrease">{t("Take out")}</option>
                    <option value="increase">{t("Add")}</option>
                  </select>
                </label>
                <label className="block">{t("Unit")}
                  <select className={cn(selectClass, "mt-1 w-full")} value={unit} onChange={(e) => setUnit(e.target.value as PurchaseUnit)}>
                    {(Object.keys(sizes) as PurchaseUnit[]).map((u) => <option key={u} value={u}>{UNIT_LABEL[u]}</option>)}
                  </select>
                </label>
                <label className="block">{t("Quantity")}<input type="number" min={1} className={cn(selectClass, "mt-1 w-full")} value={qty} onChange={(e) => setQty(e.target.value)} /></label>
              </div>
              <p className={cn("text-xs", after < 0 ? "text-destructive" : "text-muted-foreground")}>After this: {after < 0 ? "not enough in the batch" : `${breakdown(after, batch.medicine)} (${after} in the smallest unit)`}</p>
              <label className="block">{t("Reason")}
                <select className={cn(selectClass, "mt-1 w-full")} value={reason} onChange={(e) => setReason(e.target.value)}>{REASONS.map((r) => <option key={r}>{r}</option>)}</select>
              </label>
              <input className={cn(selectClass, "w-full")} placeholder={t("More detail (optional)")} value={detail} onChange={(e) => setDetail(e.target.value)} maxLength={150} />
            </>
          )}
          {error && <p role="alert" className="text-destructive">{error}</p>}
          <div className="flex justify-end"><Button disabled={!batch || base < 1 || after < 0 || saving} onClick={save}>{saving && <Loader2 className="h-4 w-4 mr-2 animate-spin" />}Save adjustment</Button></div>
        </div>
      </DialogContent>
    </Dialog>
    {question && batch && (
      <PackConfirmDialog questions={[question]} lines={{ [batch.medicine.id]: [{ unit, quantity: parseInt(qty, 10) || 0 }] }} verb="adding" onConfirm={answered} onCancel={() => setQuestion(null)} />
    )}
    </>
  );
}

export default function StockAdjustmentsPage() {
  const { t } = useLang();
  const { hasRole } = useAuth();
  const [open, setOpen] = useState(false);
  const list = usePaginated<AdjustmentRow>("/api/stock-adjustments", 15);

  if (!hasRole("Admin", "Manager")) return <p className="text-muted-foreground">{t("Only a Manager or Admin can adjust stock.")}</p>;

  return (
    <div className="space-y-6">
      <div className="flex flex-col sm:flex-row sm:items-center sm:justify-between gap-3">
        <div>
          <h1 className="text-2xl font-bold text-foreground">{t("Stock Adjustments")}</h1>
          <p className="text-muted-foreground mt-1">{t("Corrections for damage, loss, a miscount or stock found. Expired stock is written off from Expiry Management.")}</p>
        </div>
        <Button onClick={() => setOpen(true)}><Plus className="h-4 w-4 mr-2" />{t("New adjustment")}</Button>
      </div>
      <div className="bg-card rounded-xl border border-border overflow-hidden">
        <div className="overflow-x-auto">
          <table className="w-full">
            <thead>
              <tr className="border-b border-border">
                <th className={cn(thClass, "text-left")}>{t("When")}</th>
                <th className={cn(thClass, "text-left")}>{t("Medicine")}</th>
                <th className={cn(thClass, "text-right")}>{t("Change")}</th>
                <th className={cn(thClass, "text-left hidden md:table-cell")}>{t("Reason")}</th>
              </tr>
            </thead>
            <tbody className="divide-y divide-border">
              <TableState colSpan={4} loading={list.loading} error={list.error} empty={list.items.length === 0} emptyText="No adjustments yet." onRetry={list.reload} />
              {!list.error && list.items.map((a) => (
                <tr key={a.id}>
                  <td className="px-5 py-3.5 text-sm">{formatDhakaTime(a.at)}<p className="text-[11px] text-muted-foreground">{a.by}</p></td>
                  <td className="px-5 py-3.5 text-sm">{medicineLabel(a.medicine)}<p className="text-[11px] text-muted-foreground">{t("batch {batch_no}", { batch_no: a.batch_no })}</p></td>
                  <td className={cn("px-5 py-3.5 text-sm text-right font-medium", a.quantity < 0 ? "text-destructive" : "text-success")}>{a.quantity > 0 ? "+" : "-"}{breakdown(Math.abs(a.quantity), a.medicine)}</td>
                  <td className="px-5 py-3.5 text-sm hidden md:table-cell">{a.reason}</td>
                </tr>
              ))}
            </tbody>
          </table>
        </div>
        <Pagination meta={list.meta} label={t("adjustments")} onPage={list.setPage} />
      </div>
      <AdjustDialog open={open} onClose={() => setOpen(false)} onSaved={() => { setOpen(false); list.reload(); }} />
    </div>
  );
}
