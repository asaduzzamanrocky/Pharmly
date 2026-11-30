"use client";

import Link from "next/link";
import { useEffect, useState } from "react";
import { Loader2, Plus, Trash2 } from "lucide-react";
import { toast } from "sonner";
import { Button } from "@/components/ui/button";
import { Dialog, DialogContent, DialogDescription, DialogHeader, DialogTitle } from "@/components/ui/dialog";
import { Pagination, SearchBox, TableState, selectClass, thClass } from "@/components/ui/data-table-parts";
import MedicinePicker from "@/components/purchasing/MedicinePicker";
import { useAuth } from "@/components/providers/AuthProvider";
import { api } from "@/lib/api";
import { PO_STATUS, UNIT_LABEL, today, unitSizes, type PoDetail, type PoRow, type PoStatus, type PurchaseUnit } from "@/lib/purchasing";
import { breakdown, medicineLabel, type StockMedicine } from "@/lib/stock";
import { describeError, useOptions, usePaginated } from "@/lib/useResource";
import { cn, formatCurrency } from "@/lib/utils";
import { useLang } from "@/lib/i18n";

const TABS: { key: "" | PoStatus; label: string }[] = [
  { key: "", label: "All" },
  { key: "draft", label: "Draft" },
  { key: "sent", label: "Sent" },
  { key: "partially_received", label: "Partly received" },
  { key: "received", label: "Received" },
  { key: "cancelled", label: "Cancelled" },
];

function StatusBadge({ status }: { status: PoStatus }) {
  const s = PO_STATUS[status];
  return <span className={cn("inline-flex px-2 py-0.5 rounded-full text-xs font-medium border", s.color)}>{s.label}</span>;
}

interface FormLine {
  medicine: StockMedicine;
  purchase_unit: PurchaseUnit;
  quantity: string;
  pack_cost: string;
}

/** Create or edit a draft purchase order. */
function EditorDialog({ open, existing, onClose, onSaved }: { open: boolean; existing: PoDetail | null; onClose: () => void; onSaved: (po: PoDetail) => void }) {
  const suppliers = useOptions<{ id: number; name: string }>("/api/suppliers");
  const [supplierId, setSupplierId] = useState("");
  const [orderDate, setOrderDate] = useState(today());
  const [expected, setExpected] = useState("");
  const [notes, setNotes] = useState("");
  const [lines, setLines] = useState<FormLine[]>([]);
  const [saving, setSaving] = useState(false);
  const [error, setError] = useState<string | null>(null);

  useEffect(() => {
    if (!open) return;
    const t = setTimeout(() => {
      setError(null);
      setSupplierId(existing ? String(existing.supplier.id) : "");
      setOrderDate(existing?.order_date ?? today());
      setExpected(existing?.expected_date ?? "");
      setNotes(existing?.notes ?? "");
      setLines(existing ? existing.items.map((i) => ({ medicine: i.medicine, purchase_unit: i.purchase_unit, quantity: String(i.quantity), pack_cost: i.pack_cost })) : []);
    }, 0);
    return () => clearTimeout(t);
  }, [open, existing]);

  const setLine = (i: number, patch: Partial<FormLine>) => setLines((ls) => ls.map((l, k) => (k === i ? { ...l, ...patch } : l)));
  const total = lines.reduce((n, l) => n + Math.round(Number(l.pack_cost || 0) * 100) * (parseInt(l.quantity, 10) || 0), 0) / 100;

  const save = async () => {
    setSaving(true);
    setError(null);
    const body = {
      supplier_id: Number(supplierId),
      order_date: orderDate,
      expected_date: expected || null,
      notes: notes || null,
      items: lines.map((l) => ({ medicine_id: l.medicine.id, purchase_unit: l.purchase_unit, quantity: parseInt(l.quantity, 10) || 0, pack_cost: Number(l.pack_cost || 0) })),
    };
    try {
      const po = existing ? await api.put<PoDetail>(`/api/purchase-orders/${existing.id}`, body) : await api.post<PoDetail>("/api/purchase-orders", body);
      toast.success(`Saved ${po.po_no}`);
      onSaved(po);
    } catch (e) {
      setError(describeError(e).message);
    } finally {
      setSaving(false);
    }
  };

  const valid = supplierId !== "" && lines.length > 0 && lines.every((l) => (parseInt(l.quantity, 10) || 0) > 0 && l.pack_cost !== "");

  return (
    <Dialog open={open} onOpenChange={(o) => !o && !saving && onClose()}>
      <DialogContent className="max-w-3xl max-h-[90vh] overflow-y-auto">
        <DialogHeader>
          <DialogTitle>{existing ? `Edit ${existing.po_no}` : "New purchase order"}</DialogTitle>
          <DialogDescription>Order in boxes, strips or tablets. The cost is what the supplier charges for one pack of that size.</DialogDescription>
        </DialogHeader>
        <div className="space-y-4 text-sm">
          <div className="grid sm:grid-cols-3 gap-3">
            <label className="block">Supplier
              <select className={cn(selectClass, "mt-1 w-full")} value={supplierId} onChange={(e) => setSupplierId(e.target.value)}>
                <option value="">Choose...</option>
                {suppliers.options.map((s) => <option key={s.id} value={s.id}>{s.name}</option>)}
              </select>
            </label>
            <label className="block">Order date
              <input type="date" className={cn(selectClass, "mt-1 w-full")} value={orderDate} onChange={(e) => setOrderDate(e.target.value)} />
            </label>
            <label className="block">Expected delivery
              <input type="date" className={cn(selectClass, "mt-1 w-full")} value={expected} min={orderDate} onChange={(e) => setExpected(e.target.value)} />
            </label>
          </div>

          <MedicinePicker onPick={(m) => setLines((ls) => [...ls, { medicine: m, purchase_unit: unitSizes(m).box ? "box" : unitSizes(m).strip ? "strip" : "unit", quantity: "1", pack_cost: "" }])} />

          {lines.length === 0 ? (
            <p className="text-muted-foreground">Search for a medicine above to add it.</p>
          ) : (
            <div className="space-y-2">
              {lines.map((l, i) => {
                const sizes = unitSizes(l.medicine);
                const size = sizes[l.purchase_unit] ?? 1;
                return (
                  <div key={`${l.medicine.id}-${i}`} className="grid grid-cols-12 gap-2 items-center rounded-lg border border-border p-2">
                    <p className="col-span-12 sm:col-span-4 font-medium">{medicineLabel(l.medicine)}</p>
                    <select className={cn(selectClass, "col-span-4 sm:col-span-2")} value={l.purchase_unit} onChange={(e) => setLine(i, { purchase_unit: e.target.value as PurchaseUnit })} aria-label="Unit">
                      {(Object.keys(sizes) as PurchaseUnit[]).map((u) => <option key={u} value={u}>{UNIT_LABEL[u]}{sizes[u]! > 1 ? ` (${sizes[u]})` : ""}</option>)}
                    </select>
                    <input type="number" min={1} className={cn(selectClass, "col-span-3 sm:col-span-2")} value={l.quantity} onChange={(e) => setLine(i, { quantity: e.target.value })} aria-label="Quantity" />
                    <input type="number" min={0} step="0.01" placeholder="Cost per pack" className={cn(selectClass, "col-span-4 sm:col-span-2")} value={l.pack_cost} onChange={(e) => setLine(i, { pack_cost: e.target.value })} aria-label="Cost per pack" />
                    <button type="button" className="col-span-1 text-destructive justify-self-end" onClick={() => setLines((ls) => ls.filter((_, k) => k !== i))} aria-label="Remove line"><Trash2 className="h-4 w-4" /></button>
                    <p className="col-span-12 text-[11px] text-muted-foreground">{(parseInt(l.quantity, 10) || 0) * size} in the smallest unit · line {formatCurrency(Math.round(Number(l.pack_cost || 0) * 100) * (parseInt(l.quantity, 10) || 0) / 100)}</p>
                  </div>
                );
              })}
            </div>
          )}

          <textarea className={cn(selectClass, "w-full")} rows={2} placeholder="Notes for the supplier (optional)" value={notes} onChange={(e) => setNotes(e.target.value)} maxLength={1000} />
          {error && <p role="alert" className="text-destructive">{error}</p>}
          <div className="flex items-center justify-between">
            <p className="font-semibold">Total {formatCurrency(total)}</p>
            <Button disabled={!valid || saving} onClick={save}>{saving && <Loader2 className="h-4 w-4 mr-2 animate-spin" />}Save draft</Button>
          </div>
        </div>
      </DialogContent>
    </Dialog>
  );
}

function DetailDialog({ id, canManage, onClose, onChanged, onEdit }: { id: number | null; canManage: boolean; onClose: () => void; onChanged: () => void; onEdit: (po: PoDetail) => void }) {
  const { t } = useLang();
  const [po, setPo] = useState<PoDetail | null>(null);
  const [busy, setBusy] = useState(false);

  useEffect(() => {
    const t = setTimeout(() => setPo(null), 0);
    if (id === null) return () => clearTimeout(t);
    let current = true;
    api.get<PoDetail>(`/api/purchase-orders/${id}`).then((p) => current && setPo(p)).catch((e) => toast.error(describeError(e).message));
    return () => {
      current = false;
      clearTimeout(t);
    };
  }, [id]);

  const act = async (action: "send" | "cancel") => {
    if (!po) return;
    setBusy(true);
    try {
      setPo(await api.post<PoDetail>(`/api/purchase-orders/${po.id}/${action}`));
      toast.success(action === "send" ? "Marked as sent" : "Cancelled");
      onChanged();
    } catch (e) {
      toast.error(describeError(e).message);
    } finally {
      setBusy(false);
    }
  };

  return (
    <Dialog open={id !== null} onOpenChange={(o) => !o && !busy && onClose()}>
      <DialogContent className="max-w-3xl max-h-[90vh] overflow-y-auto">
        <DialogHeader>
          <DialogTitle>{po?.po_no ?? "Purchase order"}</DialogTitle>
          <DialogDescription>{po ? `${po.supplier.name} · ordered ${po.order_date}${po.expected_date ? ` · expected ${po.expected_date}` : ""}` : "Loading..."}</DialogDescription>
        </DialogHeader>
        {!po ? (
          <div className="py-8 flex justify-center"><Loader2 className="h-5 w-5 animate-spin text-muted-foreground" /></div>
        ) : (
          <div className="space-y-3 text-sm">
            <StatusBadge status={po.status} />
            <table className="w-full">
              <thead><tr className="text-xs text-muted-foreground text-left"><th className="py-1">Medicine</th><th>Ordered</th><th>Received</th><th className="text-right">Cost</th></tr></thead>
              <tbody className="divide-y divide-border">
                {po.items.map((i) => (
                  <tr key={i.id}>
                    <td className="py-2">{medicineLabel(i.medicine)}</td>
                    <td>{i.quantity} {UNIT_LABEL[i.purchase_unit].toLowerCase()}{i.quantity === 1 ? "" : "s"}</td>
                    <td>{i.received_base_qty > 0 ? breakdown(i.received_base_qty, i.medicine) : "-"}</td>
                    <td className="text-right">{formatCurrency(i.line_total)}<p className="text-[11px] text-muted-foreground">{formatCurrency(i.pack_cost)} / {i.purchase_unit}</p></td>
                  </tr>
                ))}
                <tr className="font-semibold"><td className="py-2" colSpan={3}>{t("Total")}</td><td className="text-right">{formatCurrency(po.total)}</td></tr>
              </tbody>
            </table>
            {po.notes && <p className="text-muted-foreground">Notes: {po.notes}</p>}
            {canManage && (
              <div className="flex flex-wrap gap-2 justify-end">
                {po.status === "draft" && <Button variant="outline" onClick={() => onEdit(po)}>Edit</Button>}
                {po.status === "draft" && <Button disabled={busy} onClick={() => act("send")}>Mark as sent</Button>}
                {(po.status === "sent" || po.status === "partially_received") && (
                  <Link href={`/purchases/goods-received?po=${po.id}`} className="inline-flex items-center rounded-md bg-accent text-accent-foreground px-4 py-2 text-sm font-medium">Receive goods</Link>
                )}
                {(po.status === "draft" || po.status === "sent") && <Button variant="outline" disabled={busy} onClick={() => act("cancel")}>Cancel order</Button>}
              </div>
            )}
          </div>
        )}
      </DialogContent>
    </Dialog>
  );
}

export default function PurchaseOrdersPage() {
  const { t } = useLang();
  const { hasRole } = useAuth();
  const allowed = hasRole("Admin", "Manager", "Pharmacist");
  const canManage = hasRole("Admin", "Manager");
  const [tab, setTab] = useState<"" | PoStatus>("");
  const [openId, setOpenId] = useState<number | null>(null);
  const [editor, setEditor] = useState<{ open: boolean; existing: PoDetail | null }>({ open: false, existing: null });
  const list = usePaginated<PoRow>("/api/purchase-orders", 10, { status: tab });

  if (!allowed) return <p className="text-muted-foreground">Only the pharmacy team can see purchase orders.</p>;

  return (
    <div className="space-y-6">
      <div className="flex flex-col sm:flex-row sm:items-center sm:justify-between gap-3">
        <div>
          <h1 className="text-2xl font-bold text-foreground">{t("Purchase Orders")}</h1>
          <p className="text-muted-foreground mt-1">Orders to suppliers. Goods are received against them under Goods Received.</p>
        </div>
        {canManage && <Button onClick={() => setEditor({ open: true, existing: null })}><Plus className="h-4 w-4 mr-2" />New purchase order</Button>}
      </div>

      <div className="bg-card rounded-xl border border-border p-4 space-y-3">
        <SearchBox value={list.search} onChange={list.setSearch} placeholder="Search PO number or supplier..." />
        <div className="flex flex-wrap gap-1.5">
          {TABS.map((t) => (
            <button key={t.key} onClick={() => { setTab(t.key); list.setPage(1); }}
              className={cn("px-3 py-1.5 rounded-lg text-xs font-medium border", tab === t.key ? "bg-accent text-accent-foreground border-accent" : "border-border text-muted-foreground hover:bg-muted")}>
              {t.label}
            </button>
          ))}
        </div>
      </div>

      <div className="bg-card rounded-xl border border-border overflow-hidden">
        <div className="overflow-x-auto">
          <table className="w-full">
            <thead>
              <tr className="border-b border-border">
                <th className={cn(thClass, "text-left")}>PO</th>
                <th className={cn(thClass, "text-left")}>Supplier</th>
                <th className={cn(thClass, "text-left hidden md:table-cell")}>Expected</th>
                <th className={cn(thClass, "text-right")}>{t("Total")}</th>
                <th className={cn(thClass, "text-left")}>Status</th>
              </tr>
            </thead>
            <tbody className="divide-y divide-border">
              <TableState colSpan={5} loading={list.loading} error={list.error} empty={list.items.length === 0} emptyText="No purchase orders here." onRetry={list.reload} />
              {!list.error && list.items.map((o) => (
                <tr key={o.id} className="hover:bg-muted/30 cursor-pointer" onClick={() => setOpenId(o.id)}>
                  <td className="px-5 py-3.5 text-sm"><span className="font-mono">{o.po_no}</span><p className="text-[11px] text-muted-foreground">{o.order_date} · {o.items_count} items</p></td>
                  <td className="px-5 py-3.5 text-sm">{o.supplier}</td>
                  <td className="px-5 py-3.5 text-sm hidden md:table-cell">{o.expected_date ?? "-"}</td>
                  <td className="px-5 py-3.5 text-sm text-right">{formatCurrency(o.total)}</td>
                  <td className="px-5 py-3.5 text-sm"><StatusBadge status={o.status} /></td>
                </tr>
              ))}
            </tbody>
          </table>
        </div>
        <Pagination meta={list.meta} label="orders" onPage={list.setPage} />
      </div>

      <DetailDialog id={openId} canManage={canManage} onClose={() => setOpenId(null)} onChanged={list.reload} onEdit={(po) => { setOpenId(null); setEditor({ open: true, existing: po }); }} />
      <EditorDialog open={editor.open} existing={editor.existing} onClose={() => setEditor({ open: false, existing: null })} onSaved={(po) => { setEditor({ open: false, existing: null }); list.reload(); setOpenId(po.id); }} />
    </div>
  );
}
