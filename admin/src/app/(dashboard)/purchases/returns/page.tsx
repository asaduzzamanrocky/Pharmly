"use client";

import { useEffect, useState } from "react";
import { Loader2, Plus, Search } from "lucide-react";
import { toast } from "sonner";
import { Button } from "@/components/ui/button";
import { Dialog, DialogContent, DialogDescription, DialogHeader, DialogTitle } from "@/components/ui/dialog";
import { Pagination, SearchBox, TableState, selectClass, thClass } from "@/components/ui/data-table-parts";
import { useAuth } from "@/components/providers/AuthProvider";
import { api, type Paginated } from "@/lib/api";
import { UNIT_LABEL, unitSizes, type PurchaseUnit } from "@/lib/purchasing";
import { breakdown, medicineLabel, type BatchRow, type StockMedicine } from "@/lib/stock";
import { describeError, useOptions, usePaginated } from "@/lib/useResource";
import { cn, formatCurrency, formatDhakaTime } from "@/lib/utils";
import { useLang } from "@/lib/i18n";

interface ReturnRow {
  id: number;
  return_no: string;
  returned_at: string;
  supplier: string;
  medicine: StockMedicine;
  batch_no: string;
  base_qty: number;
  credit_amount: string;
  reason: string;
  returned_by: string | null;
}

/** Pick a batch to send back, then say how much, why, and what the supplier credits. */
function ReturnDialog({ open, onClose, onSaved }: { open: boolean; onClose: () => void; onSaved: () => void }) {
  const { t } = useLang();
  const suppliers = useOptions<{ id: number; name: string }>("/api/suppliers");
  const [term, setTerm] = useState("");
  const [found, setFound] = useState<BatchRow[]>([]);
  const [batch, setBatch] = useState<BatchRow | null>(null);
  const [supplierId, setSupplierId] = useState("");
  const [unit, setUnit] = useState<PurchaseUnit>("unit");
  const [qty, setQty] = useState("1");
  const [reason, setReason] = useState("");
  const [credit, setCredit] = useState("");
  const [saving, setSaving] = useState(false);
  const [error, setError] = useState<string | null>(null);

  useEffect(() => {
    if (!open) return;
    const t = setTimeout(() => {
      setTerm("");
      setFound([]);
      setBatch(null);
      setSupplierId("");
      setUnit("unit");
      setQty("1");
      setReason("");
      setCredit("");
      setError(null);
    }, 0);
    return () => clearTimeout(t);
  }, [open]);

  useEffect(() => {
    const q = term.trim();
    if (q.length < 2) return;
    let current = true;
    const t = setTimeout(() => {
      api
        .get<Paginated<BatchRow>>("/api/batches", { search: q, per_page: 8 })
        .then((r) => current && setFound(r.data.filter((b) => b.qty_available > 0)))
        .catch(() => current && setFound([]));
    }, 300);
    return () => {
      current = false;
      clearTimeout(t);
    };
  }, [term]);

  const sizes = batch ? unitSizes(batch.medicine) : {};
  const size = sizes[unit] ?? 1;
  const baseQty = (parseInt(qty, 10) || 0) * size;
  const suggested = batch ? (Number(batch.purchase_price) * baseQty).toFixed(2) : "0.00";
  const tooMany = batch ? baseQty > batch.qty_available : false;

  const save = async () => {
    if (!batch) return;
    setSaving(true);
    setError(null);
    try {
      await api.post("/api/supplier-returns", {
        supplier_id: Number(supplierId),
        batch_id: batch.id,
        purchase_unit: unit,
        quantity: parseInt(qty, 10) || 0,
        reason: reason.trim(),
        credit_amount: credit === "" ? undefined : Number(credit),
      });
      toast.success("Return recorded");
      onSaved();
    } catch (e) {
      setError(describeError(e).message);
    } finally {
      setSaving(false);
    }
  };

  return (
    <Dialog open={open} onOpenChange={(o) => !o && !saving && onClose()}>
      <DialogContent className="max-w-xl max-h-[90vh] overflow-y-auto">
        <DialogHeader>
          <DialogTitle>Return stock to a supplier</DialogTitle>
          <DialogDescription>Choose the batch the stock is taken from. The stock leaves immediately and the credit lowers what you owe the supplier.</DialogDescription>
        </DialogHeader>
        <div className="space-y-3 text-sm">
          {!batch ? (
            <div className="relative">
              <Search className="absolute left-3 top-1/2 -translate-y-1/2 h-4 w-4 text-muted-foreground" />
              <input className="w-full pl-9 pr-3 py-2.5 rounded-lg border border-border bg-background" placeholder="Search medicine or batch number..." value={term} onChange={(e) => setTerm(e.target.value)} aria-label="Search batch" />
              {found.length > 0 && (
                <ul className="mt-1 rounded-lg border border-border bg-card max-h-56 overflow-auto">
                  {found.map((b) => (
                    <li key={b.id}>
                      <button type="button" className="w-full text-left px-3 py-2 hover:bg-muted" onClick={() => { setBatch(b); setUnit(unitSizes(b.medicine).box ? "box" : unitSizes(b.medicine).strip ? "strip" : "unit"); setFound([]); }}>
                        {medicineLabel(b.medicine)} · batch <span className="font-mono">{b.batch_no}</span>
                        <span className="block text-[11px] text-muted-foreground">{breakdown(b.qty_available, b.medicine)} left · exp {b.expiry_date}{b.status === "expired" ? " (expired)" : ""}</span>
                      </button>
                    </li>
                  ))}
                </ul>
              )}
            </div>
          ) : (
            <div className="rounded-lg bg-muted/40 p-3 flex justify-between gap-3">
              <p><b>{medicineLabel(batch.medicine)}</b> · batch <span className="font-mono">{batch.batch_no}</span><span className="block text-[11px] text-muted-foreground">{breakdown(batch.qty_available, batch.medicine)} left · cost {batch.purchase_price} each</span></p>
              <button type="button" className="text-xs underline" onClick={() => setBatch(null)}>{t("Change")}</button>
            </div>
          )}

          {batch && (
            <>
              <label className="block">Supplier
                <select className={cn(selectClass, "mt-1 w-full")} value={supplierId} onChange={(e) => setSupplierId(e.target.value)}>
                  <option value="">Choose...</option>
                  {suppliers.options.map((s) => <option key={s.id} value={s.id}>{s.name}</option>)}
                </select>
              </label>
              <div className="grid grid-cols-2 gap-3">
                <label className="block">Unit
                  <select className={cn(selectClass, "mt-1 w-full")} value={unit} onChange={(e) => setUnit(e.target.value as PurchaseUnit)}>
                    {(Object.keys(sizes) as PurchaseUnit[]).map((u) => <option key={u} value={u}>{UNIT_LABEL[u]}</option>)}
                  </select>
                </label>
                <label className="block">Quantity
                  <input type="number" min={1} className={cn(selectClass, "mt-1 w-full")} value={qty} onChange={(e) => setQty(e.target.value)} />
                </label>
              </div>
              {tooMany && <p className="text-destructive text-xs">More than is left in this batch.</p>}
              <label className="block">Reason
                <input className={cn(selectClass, "mt-1 w-full")} value={reason} onChange={(e) => setReason(e.target.value)} placeholder="Damaged, expired, wrong item..." maxLength={255} />
              </label>
              <label className="block">Credit from the supplier (BDT)
                <input type="number" min={0} step="0.01" className={cn(selectClass, "mt-1 w-full")} value={credit} onChange={(e) => setCredit(e.target.value)} placeholder={`${suggested} (at cost)`} />
              </label>
            </>
          )}
          {error && <p role="alert" className="text-destructive">{error}</p>}
          <div className="flex justify-end">
            <Button disabled={!batch || supplierId === "" || reason.trim().length < 3 || baseQty < 1 || tooMany || saving} onClick={save}>
              {saving && <Loader2 className="h-4 w-4 mr-2 animate-spin" />}Return to supplier
            </Button>
          </div>
        </div>
      </DialogContent>
    </Dialog>
  );
}

export default function PurchaseReturnsPage() {
  const { t } = useLang();
  const { hasRole } = useAuth();
  const allowed = hasRole("Admin", "Manager", "Pharmacist");
  const canManage = hasRole("Admin", "Manager");
  const [open, setOpen] = useState(false);
  const list = usePaginated<ReturnRow>("/api/supplier-returns", 10);

  if (!allowed) return <p className="text-muted-foreground">Only the pharmacy team can see purchase returns.</p>;

  return (
    <div className="space-y-6">
      <div className="flex flex-col sm:flex-row sm:items-center sm:justify-between gap-3">
        <div>
          <h1 className="text-2xl font-bold text-foreground">{t("Purchase Returns")}</h1>
          <p className="text-muted-foreground mt-1">Stock sent back to a supplier, taken from a specific batch.</p>
        </div>
        {canManage && <Button onClick={() => setOpen(true)}><Plus className="h-4 w-4 mr-2" />New return</Button>}
      </div>
      <div className="bg-card rounded-xl border border-border p-4">
        <SearchBox value={list.search} onChange={list.setSearch} placeholder="Search return number, supplier, medicine or batch..." />
      </div>
      <div className="bg-card rounded-xl border border-border overflow-hidden">
        <div className="overflow-x-auto">
          <table className="w-full">
            <thead>
              <tr className="border-b border-border">
                <th className={cn(thClass, "text-left")}>Return</th>
                <th className={cn(thClass, "text-left")}>Medicine</th>
                <th className={cn(thClass, "text-left hidden md:table-cell")}>Supplier</th>
                <th className={cn(thClass, "text-right")}>Credit</th>
              </tr>
            </thead>
            <tbody className="divide-y divide-border">
              <TableState colSpan={4} loading={list.loading} error={list.error} empty={list.items.length === 0} emptyText="No returns yet." onRetry={list.reload} />
              {!list.error && list.items.map((r) => (
                <tr key={r.id}>
                  <td className="px-5 py-3.5 text-sm"><span className="font-mono">{r.return_no}</span><p className="text-[11px] text-muted-foreground">{formatDhakaTime(r.returned_at)}{r.returned_by ? ` · ${r.returned_by}` : ""}</p></td>
                  <td className="px-5 py-3.5 text-sm">{medicineLabel(r.medicine)}<p className="text-[11px] text-muted-foreground">batch {r.batch_no} · {breakdown(r.base_qty, r.medicine)} · {r.reason}</p></td>
                  <td className="px-5 py-3.5 text-sm hidden md:table-cell">{r.supplier}</td>
                  <td className="px-5 py-3.5 text-sm text-right">{formatCurrency(r.credit_amount)}</td>
                </tr>
              ))}
            </tbody>
          </table>
        </div>
        <Pagination meta={list.meta} label="returns" onPage={list.setPage} />
      </div>
      <ReturnDialog open={open} onClose={() => setOpen(false)} onSaved={() => { setOpen(false); list.reload(); }} />
    </div>
  );
}
