"use client";

import Link from "next/link";
import { useRouter, useSearchParams } from "next/navigation";
import { Suspense, useEffect, useState } from "react";
import { CheckCircle2, Loader2, Trash2 } from "lucide-react";
import { toast } from "sonner";
import { Button } from "@/components/ui/button";
import { selectClass } from "@/components/ui/data-table-parts";
import CatalogueSearch from "@/components/stock/CatalogueSearch";
import PriceFields from "@/components/stock/PriceFields";
import PhotoStep from "@/components/stock/PhotoStep";
import { newPriceState, pricePayload, type CatalogueItem, type PriceState } from "@/lib/catalogue";
import PackConfirmDialog, { type PackAnswer, type PackLines, type PackQuestion } from "@/components/purchasing/PackConfirmDialog";
import { effectiveUnit } from "@/lib/packSummary";
import { useAuth } from "@/components/providers/AuthProvider";
import { api } from "@/lib/api";
import { UNIT_LABEL, today, unitSizes, type PoDetail, type PurchaseUnit } from "@/lib/purchasing";
import { medicineLabel, type StockMedicine } from "@/lib/stock";
import { describeError, useOptions } from "@/lib/useResource";
import { cn, formatCurrency } from "@/lib/utils";

import { useLang } from "@/lib/i18n";
interface Line {
  medicine: StockMedicine;
  purchase_order_item_id: number | null;
  purchase_unit: PurchaseUnit;
  quantity: string;
  pack_cost: string;
  batch_no: string;
  mfg_date: string;
  expiry_date: string;
  /** From the catalogue search: suggested price, last purchase price. Lines made from a purchase order have none. */
  item?: CatalogueItem;
  price: PriceState;
}

interface Receipt {
  id: number;
  grn_no: string;
  total: string;
}

function ReceiveForm() {
  const { t } = useLang();
  const { hasRole } = useAuth();
  const canManage = hasRole("Admin", "Manager");
  const router = useRouter();
  const poId = useSearchParams().get("po");
  const suppliers = useOptions<{ id: number; name: string }>("/api/suppliers");

  const [po, setPo] = useState<PoDetail | null>(null);
  const [supplierId, setSupplierId] = useState("");
  const [receivedDate, setReceivedDate] = useState(today());
  const [invoiceNo, setInvoiceNo] = useState("");
  const [notes, setNotes] = useState("");
  const [lines, setLines] = useState<Line[]>([]);
  const [saving, setSaving] = useState(false);
  const [error, setError] = useState<string | null>(null);
  const [done, setDone] = useState<Receipt | null>(null);
  // First time a medicine marked "may be a box of strips" / "pack sizes not worked out" is received: ask before saving.
  const [questions, setQuestions] = useState<PackQuestion[] | null>(null);

  // Receiving against a purchase order: fill the lines with what is still outstanding.
  useEffect(() => {
    if (!poId) return;
    let current = true;
    api
      .get<PoDetail>(`/api/purchase-orders/${poId}`)
      .then((p) => {
        if (!current) return;
        setPo(p);
        setSupplierId(String(p.supplier.id));
        setLines(
          p.items
            .filter((i) => i.remaining_base_qty >= i.unit_size)
            .map((i) => ({
              medicine: i.medicine,
              purchase_order_item_id: i.id,
              purchase_unit: i.purchase_unit,
              quantity: String(Math.floor(i.remaining_base_qty / i.unit_size)),
              pack_cost: i.pack_cost,
              batch_no: "",
              mfg_date: "",
              expiry_date: "",
              price: newPriceState(),
            })),
        );
      })
      .catch((e) => toast.error(describeError(e).message));
    return () => {
      current = false;
    };
  }, [poId]);

  const setLine = (i: number, patch: Partial<Line>) => setLines((ls) => ls.map((l, k) => (k === i ? { ...l, ...patch } : l)));
  const lineTotal = (l: Line) => (Math.round(Number(l.pack_cost || 0) * 100) * (parseInt(l.quantity, 10) || 0)) / 100;
  const total = lines.reduce((n, l) => n + lineTotal(l), 0);
  const valid =
    supplierId !== "" && lines.length > 0 &&
    lines.every((l) => l.batch_no.trim() !== "" && l.expiry_date !== "" && (parseInt(l.quantity, 10) || 0) > 0 && l.pack_cost !== "");

  /** What the receiver already typed for each medicine that is asked about: the dialog shows what a correction means for these lines. */
  const packLines = (qs: PackQuestion[]): PackLines =>
    Object.fromEntries(qs.map((q) => [q.medicine_id, lines.filter((l) => l.medicine.id === q.medicine_id).map((l) => ({ unit: l.purchase_unit, quantity: parseInt(l.quantity, 10) || 0 }))]));

  /** Step 1 of receiving: ask the API which medicines need their pack size confirmed. None: save at once. */
  const save = async () => {
    setSaving(true);
    setError(null);
    try {
      const ids = Array.from(new Set(lines.map((l) => l.medicine.id)));
      const check = await api.post<{ needs_confirmation: PackQuestion[] }>("/api/goods-receipts/pack-check", { medicine_ids: ids });
      if (check.needs_confirmation.length > 0) {
        setQuestions(check.needs_confirmation);
        setSaving(false);
        return;
      }
    } catch (e) {
      setError(describeError(e).message);
      setSaving(false);
      return;
    }
    await submit({}, lines);
  };

  /** Step 2: save the receipt, with the receiver's answers for the medicines that were asked about. */
  const submit = async (answers: Record<number, PackAnswer>, use: Line[]) => {
    setSaving(true);
    setError(null);
    try {
      const r = await api.post<Receipt>("/api/goods-receipts", {
        supplier_id: Number(supplierId),
        purchase_order_id: po?.id ?? null,
        received_date: receivedDate,
        supplier_invoice_no: invoiceNo || null,
        notes: notes || null,
        items: use.map((l) => ({
          medicine_id: l.medicine.id,
          purchase_order_item_id: l.purchase_order_item_id,
          batch_no: l.batch_no.trim(),
          mfg_date: l.mfg_date || null,
          expiry_date: l.expiry_date,
          purchase_unit: l.purchase_unit,
          quantity: parseInt(l.quantity, 10) || 0,
          pack_cost: Number(l.pack_cost || 0),
          ...(l.item ? pricePayload(l.item, l.price) : {}),
          ...(answers[l.medicine.id] ? { pack_confirm: answers[l.medicine.id] } : {}),
        })),
      });
      setDone(r);
      toast.success(`Received ${r.grn_no}`);
    } catch (e) {
      setError(describeError(e).message);
    } finally {
      setSaving(false);
    }
  };

  /**
   * The receiver confirmed the answer (and, for a correction, the summary line). The lines now use the confirmed sizes. The count the receiver typed is
   * kept; a unit that no longer exists (a box that is no longer bigger than a strip) steps down to the next pack. Then the receipt is saved.
   */
  const answered = (answers: Record<number, PackAnswer>) => {
    setQuestions(null);
    const next = lines.map((l) => {
      const a = answers[l.medicine.id];
      if (!a) return l;
      const medicine = { ...l.medicine, units_per_strip: a.units_per_strip, strips_per_box: a.strips_per_box };
      return { ...l, medicine, purchase_unit: effectiveUnit(l.purchase_unit, a) as PurchaseUnit };
    });
    setLines(next);
    void submit(answers, next);
  };

  const reset = () => {
    setDone(null);
    setPo(null);
    setLines([]);
    setSupplierId("");
    setInvoiceNo("");
    setNotes("");
    router.push("/purchases/goods-received");
  };

  if (!canManage) return <p className="text-muted-foreground">{t("Only a Manager or Admin can receive goods.")}</p>;

  if (done) {
    return (
      <div className="card bg-card rounded-xl border border-border p-8 text-center space-y-3 max-w-lg mx-auto">
        <CheckCircle2 className="h-10 w-10 text-success mx-auto" />
        <h1 className="text-xl font-bold">{t("{grn_no} received", { grn_no: done.grn_no })}</h1>
        <p className="text-muted-foreground">Stock was added and {formatCurrency(done.total)} is owed to the supplier.</p>
        <div className="flex justify-center gap-2">
          <Link href="/purchases/all" className="inline-flex items-center rounded-md bg-accent text-accent-foreground px-4 py-2 text-sm font-medium">{t("All purchases")}</Link>
          <button type="button" onClick={reset} className="inline-flex items-center rounded-md border border-border px-4 py-2 text-sm">{t("Receive another")}</button>
        </div>
      </div>
    );
  }

  return (
    <div className="space-y-6">
      <div>
        <h1 className="text-2xl font-bold text-foreground">{t("Goods Received")}</h1>
        <p className="text-muted-foreground mt-1">
          {po ? <>{t("Receiving against")} <b>{po.po_no}</b> {t("({name}). Only what is still outstanding is listed.", { name: po.supplier.name })}</> : "Receive a delivery from a supplier. Each line becomes a batch in stock."}
        </p>
      </div>

      <div className="bg-card rounded-xl border border-border p-4 grid sm:grid-cols-3 gap-3 text-sm">
        <label className="block">{t("Supplier")}
          <select className={cn(selectClass, "mt-1 w-full")} value={supplierId} disabled={!!po} onChange={(e) => setSupplierId(e.target.value)}>
            <option value="">{t("Choose...")}</option>
            {suppliers.options.map((s) => <option key={s.id} value={s.id}>{s.name}</option>)}
          </select>
        </label>
        <label className="block">{t("Received on")}
          <input type="date" className={cn(selectClass, "mt-1 w-full")} value={receivedDate} max={today()} onChange={(e) => setReceivedDate(e.target.value)} />
        </label>
        <label className="block">{t("Supplier invoice no (optional)")}
          <input className={cn(selectClass, "mt-1 w-full")} value={invoiceNo} onChange={(e) => setInvoiceNo(e.target.value)} maxLength={60} />
        </label>
      </div>

      {!po && (
        <div className="bg-card rounded-xl border border-border p-4">
          <CatalogueSearch
            supplierId={supplierId ? Number(supplierId) : null}
            onPick={(m) => {
              const sizes = unitSizes(m);
              const unit: PurchaseUnit = sizes.box ? "box" : sizes.strip ? "strip" : "unit";
              // the cost per pack starts from the last purchase price (this supplier's when there is one)
              const cost = m.last_purchase_price ? (Number(m.last_purchase_price) * (sizes[unit] ?? 1)).toFixed(2) : "";
              setLines((ls) => [...ls, { medicine: m, item: m, price: newPriceState(), purchase_order_item_id: null, purchase_unit: unit, quantity: "1", pack_cost: cost, batch_no: "", mfg_date: "", expiry_date: "" }]);
            }}
          />
        </div>
      )}

      <div className="space-y-3">
        {lines.length === 0 && <p className="text-muted-foreground text-sm">{po ? "Nothing is outstanding on this order." : "Search for a medicine above to add a line."}</p>}
        {lines.map((l, i) => {
          const sizes = unitSizes(l.medicine);
          const size = sizes[l.purchase_unit] ?? 1;
          return (
            <div key={`${l.medicine.id}-${i}`} className="bg-card rounded-xl border border-border p-3 grid grid-cols-12 gap-2 items-end text-sm">
              <p className="col-span-12 font-medium">{medicineLabel(l.medicine)}</p>
              <label className="col-span-6 sm:col-span-2">{t("Batch no")}
                <input className={cn(selectClass, "mt-1 w-full")} value={l.batch_no} onChange={(e) => setLine(i, { batch_no: e.target.value })} maxLength={100} />
              </label>
              <label className="col-span-6 sm:col-span-2">{t("Mfg date")}
                <input type="date" className={cn(selectClass, "mt-1 w-full")} value={l.mfg_date} max={today()} onChange={(e) => setLine(i, { mfg_date: e.target.value })} />
              </label>
              <label className="col-span-6 sm:col-span-2">{t("Expiry date")}
                <input type="date" className={cn(selectClass, "mt-1 w-full")} value={l.expiry_date} min={today()} onChange={(e) => setLine(i, { expiry_date: e.target.value })} />
              </label>
              <label className="col-span-3 sm:col-span-2">{t("Unit")}
                <select className={cn(selectClass, "mt-1 w-full")} value={l.purchase_unit} disabled={l.purchase_order_item_id !== null} onChange={(e) => setLine(i, { purchase_unit: e.target.value as PurchaseUnit })}>
                  {(Object.keys(sizes) as PurchaseUnit[]).map((u) => <option key={u} value={u}>{UNIT_LABEL[u]}</option>)}
                </select>
              </label>
              <label className="col-span-3 sm:col-span-1">{t("Qty")}
                <input type="number" min={1} className={cn(selectClass, "mt-1 w-full")} value={l.quantity} onChange={(e) => setLine(i, { quantity: e.target.value })} />
              </label>
              <label className="col-span-5 sm:col-span-2">{t("Cost per pack")}
                <input type="number" min={0} step="0.01" className={cn(selectClass, "mt-1 w-full")} value={l.pack_cost} onChange={(e) => setLine(i, { pack_cost: e.target.value })} />
              </label>
              {!po && <button type="button" className="col-span-1 text-destructive justify-self-end pb-2" onClick={() => setLines((ls) => ls.filter((_, k) => k !== i))} aria-label={t("Remove line")}><Trash2 className="h-4 w-4" /></button>}
              {l.item && (
                <div className="col-span-12 space-y-2">
                  <PhotoStep medicineId={l.medicine.id} name={l.medicine.name} />
                  <PriceFields item={l.item} value={l.price} onChange={(price) => setLine(i, { price })} purchasePerUnit={Number(l.pack_cost) > 0 ? Number(l.pack_cost) / size : null} />
                </div>
              )}
              <p className="col-span-12 text-[11px] text-muted-foreground">{(parseInt(l.quantity, 10) || 0) * size} in the smallest unit · {formatCurrency(lineTotal(l))}</p>
            </div>
          );
        })}
      </div>

      <textarea className={cn(selectClass, "w-full")} rows={2} placeholder={t("Notes (optional)")} value={notes} onChange={(e) => setNotes(e.target.value)} maxLength={1000} />
      {error && <p role="alert" className="text-destructive text-sm">{error}</p>}
      {questions && <PackConfirmDialog questions={questions} lines={packLines(questions)} verb="receiving" onConfirm={answered} onCancel={() => setQuestions(null)} />}
      <div className="flex items-center justify-between">
        <p className="font-semibold">Total {formatCurrency(total)}</p>
        <Button disabled={!valid || saving} onClick={save}>{saving && <Loader2 className="h-4 w-4 mr-2 animate-spin" />}Receive goods</Button>
      </div>
    </div>
  );
}

export default function GoodsReceivedPage() {
  const { t } = useLang();
  return (
    <Suspense fallback={<p className="text-muted-foreground">{t("Loading...")}</p>}>
      <ReceiveForm />
    </Suspense>
  );
}
