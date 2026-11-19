"use client";

import { useEffect, useMemo, useState } from "react";
import Link from "next/link";
import { CheckCircle, Loader2, PackagePlus, Search, X } from "lucide-react";
import { toast } from "sonner";
import { Button } from "@/components/ui/button";
import { Input } from "@/components/ui/input";
import { Label } from "@/components/ui/label";
import { FieldError, selectClass } from "@/components/ui/data-table-parts";
import PackConfirmDialog, { type PackAnswer, type PackQuestion } from "@/components/purchasing/PackConfirmDialog";
import { useAuth } from "@/components/providers/AuthProvider";
import { api, type Medicine, type Paginated } from "@/lib/api";
import { describeStock, packOptions, plural, receiveBatch, searchMedicines, type SaleUnitKey } from "@/lib/pos";
import { describeError } from "@/lib/useResource";
import { cn, formatCurrency } from "@/lib/utils";

interface Received {
  medicineName: string;
  batchNo: string;
  expiry: string;
  baseQty: number;
  unitLabel: string;
  /** Stock now, as the POS sees it (best effort). */
  stockNow: string | null;
  searchText: string;
}

const today = () => new Date().toISOString().slice(0, 10);

export default function ReceiveStockPage() {
  const { hasRole } = useAuth();
  const canReceive = hasRole("Admin", "Manager", "Pharmacist");

  // ----- medicine picker -----
  const [term, setTerm] = useState("");
  const [matches, setMatches] = useState<Medicine[]>([]);
  const [searching, setSearching] = useState(false);
  const [medicine, setMedicine] = useState<Medicine | null>(null);

  useEffect(() => {
    const q = term.trim();
    if (!q || medicine) return;
    let current = true;
    const t = setTimeout(async () => {
      setSearching(true);
      try {
        const res = await api.get<Paginated<Medicine>>("/api/medicines", { search: q, per_page: 8, is_active: true });
        if (current) setMatches(res.data);
      } catch {
        if (current) setMatches([]);
      } finally {
        if (current) setSearching(false);
      }
    }, 250);
    return () => {
      current = false;
      clearTimeout(t);
    };
  }, [term, medicine]);

  // ----- form -----
  const [batchNo, setBatchNo] = useState("");
  const [mfgDate, setMfgDate] = useState("");
  const [expiryDate, setExpiryDate] = useState("");
  const [price, setPrice] = useState("");
  const [qty, setQty] = useState("");
  const [packKey, setPackKey] = useState<SaleUnitKey>("unit");
  const [errors, setErrors] = useState<Record<string, string>>({});
  const [saving, setSaving] = useState(false);
  const [received, setReceived] = useState<Received | null>(null);
  // First time a medicine marked "may be a box of strips" / "pack sizes not worked out" gets stock: ask before saving (same as goods receipt).
  const [question, setQuestion] = useState<PackQuestion | null>(null);
  const [pending, setPending] = useState<PackAnswer | null>(null);   // an answer kept while the receiver re-checks the pack and quantity

  const packs = useMemo(() => (medicine ? packOptions(medicine) : []), [medicine]);
  const pack = packs.find((p) => p.key === packKey) ?? packs[0];
  const smallest = packs[0];
  const quantity = Number(qty);
  const baseQty = pack && Number.isInteger(quantity) && quantity > 0 ? quantity * pack.size : 0;

  const choose = (m: Medicine) => {
    const options = packOptions(m);
    setMedicine(m);
    setMatches([]);
    setTerm("");
    setPackKey(options[options.length - 1].key); // stock usually arrives in the biggest pack
    setErrors({});
  };

  const clearMedicine = () => {
    setMedicine(null);
    setTerm("");
    setMatches([]);
  };

  const clientErrors = (): Record<string, string> => {
    const e: Record<string, string> = {};
    if (!medicine) e.medicine_id = "Choose a medicine.";
    if (!batchNo.trim()) e.batch_no = "Enter the batch number.";
    if (!expiryDate) e.expiry_date = "Enter the expiry date.";
    else if (expiryDate <= today()) e.expiry_date = "Expiry date must be in the future.";
    if (mfgDate && expiryDate && mfgDate >= expiryDate) e.mfg_date = "Manufacture date must be before expiry.";
    if (price.trim() === "" || Number(price) < 0) e.purchase_price = "Enter the purchase price.";
    if (!Number.isInteger(quantity) || quantity < 1) e.qty = "Enter a whole number, 1 or more.";
    return e;
  };

  const submit = async (ev: React.FormEvent) => {
    ev.preventDefault();
    if (!medicine || !pack) return;
    const found = clientErrors();
    setErrors(found);
    if (Object.keys(found).length > 0) return;

    // Step 1: does this medicine need its pack size confirmed first? (A kept answer from a re-check is used as it is.)
    if (!pending) {
      setSaving(true);
      try {
        const check = await api.post<{ needs_confirmation: PackQuestion[] }>("/api/batches/pack-check", { medicine_ids: [medicine.id] });
        if (check.needs_confirmation.length > 0) {
          setQuestion(check.needs_confirmation[0]);
          setSaving(false);
          return;
        }
      } catch (err) {
        toast.error(describeError(err).message);
        setSaving(false);
        return;
      }
    }
    await doReceive(pending ?? undefined);
  };

  /** The receiver answered the pack-size question: the quantity is worked out again with the confirmed sizes. */
  const answered = (answers: Record<number, PackAnswer>) => {
    if (!medicine) return;
    const a = answers[medicine.id];
    setQuestion(null);
    const corrected = { ...medicine, units_per_strip: a.units_per_strip, strips_per_box: a.strips_per_box };
    const options = packOptions(corrected);
    setMedicine(corrected);
    if (options.some((o) => o.key === packKey)) {
      void doReceive(a, corrected, packKey);
      return;
    }
    // The pack the receiver chose (for example a box) no longer exists with the confirmed sizes: check the pack and quantity first.
    setPending(a);
    setPackKey(options[options.length - 1].key);
    setQty("");
    setErrors({ qty: "The pack size was confirmed, but the pack you chose no longer exists. Choose the pack and enter the quantity again, then press Receive (you will not be asked again)." });
  };

  const doReceive = async (answer?: PackAnswer, med: Medicine | null = medicine, key: SaleUnitKey = packKey) => {
    if (!med) return;
    const size = packOptions(med).find((o) => o.key === key)?.size ?? 1;
    const qtyBase = Number.isInteger(quantity) && quantity > 0 ? quantity * size : 0;
    if (qtyBase < 1) return;
    setSaving(true);
    try {
      const batch = await receiveBatch({
        medicine_id: med.id,
        batch_no: batchNo.trim(),
        mfg_date: mfgDate || null,
        expiry_date: expiryDate,
        purchase_price: Number(price),
        qty: qtyBase, // always the smallest unit
        ...(answer ? { pack_confirm: answer } : {}),
      });
      setPending(null);

      // Look the medicine up the way the POS does, to show what a cashier will now see.
      let stockNow: string | null = null;
      try {
        const hit = (await searchMedicines(med.name)).find((m) => m.id === med.id);
        if (hit) stockNow = describeStock(hit);
      } catch {
        /* the stock was saved; the extra check is only a courtesy */
      }

      toast.success(`Received ${qtyBase} ${plural(smallest.label, qtyBase)} of ${med.name}`);
      setReceived({
        medicineName: `${med.name} ${med.strength}`,
        batchNo: batch.batch_no,
        expiry: batch.expiry_date,
        baseQty: qtyBase,
        unitLabel: smallest.label,
        stockNow,
        searchText: med.name,
      });
      setMedicine(null);
      setBatchNo("");
      setMfgDate("");
      setExpiryDate("");
      setPrice("");
      setQty("");
      setErrors({});
    } catch (err) {
      const { message, fields } = describeError(err);
      setErrors(fields);
      toast.error(message);
    } finally {
      setSaving(false);
    }
  };

  if (!canReceive) {
    return (
      <div className="space-y-2">
        <h1 className="text-2xl font-bold text-foreground">Receive Stock</h1>
        <p className="text-muted-foreground">Only an Admin, Manager or Pharmacist can receive stock.</p>
      </div>
    );
  }

  return (
    <div className="space-y-6 max-w-3xl">
      <div>
        <h1 className="text-2xl font-bold text-foreground">Receive Stock</h1>
        <p className="text-muted-foreground mt-1">Add a new batch to a medicine. It can be sold in the POS straight away.</p>
      </div>

      {received && (
        <div className="rounded-xl border border-success/30 bg-success/5 p-4 flex items-start gap-3">
          <CheckCircle className="h-5 w-5 text-success shrink-0 mt-0.5" />
          <div className="flex-1 text-sm">
            <p className="font-semibold text-foreground">
              Received {received.baseQty} {plural(received.unitLabel, received.baseQty)} of {received.medicineName}
            </p>
            <p className="text-muted-foreground">
              Batch {received.batchNo} &middot; expires {received.expiry}
              {received.stockNow && <> &middot; stock now: <b className="text-foreground">{received.stockNow}</b></>}
            </p>
            <Link
              href={`/sales/pos?q=${encodeURIComponent(received.searchText)}`}
              className="inline-block mt-1.5 text-xs font-semibold text-accent hover:underline"
            >
              Check it in the POS
            </Link>
          </div>
          <button onClick={() => setReceived(null)} aria-label="Dismiss" className="text-muted-foreground hover:text-foreground">
            <X className="h-4 w-4" />
          </button>
        </div>
      )}

      <form onSubmit={submit} className="bg-card rounded-xl border border-border p-5 space-y-5">
        {/* Medicine */}
        <div>
          <Label htmlFor="medicine-search">
            Medicine <span className="text-destructive">*</span>
          </Label>
          {medicine ? (
            <div className="mt-1.5 flex items-center justify-between gap-3 rounded-lg border border-border bg-muted/30 px-3 py-2.5">
              <div className="min-w-0">
                <p className="text-sm font-semibold truncate">
                  {medicine.name} <span className="font-normal text-muted-foreground">{medicine.strength}</span>
                </p>
                <p className="text-[11px] text-muted-foreground">
                  {[medicine.dosage_form, medicine.generic_name, medicine.brand?.name].filter(Boolean).join(" · ")}
                  {packs.length > 1 && <> &middot; {packs.slice(1).map((p) => `1 ${p.label.toLowerCase()} = ${p.size} ${plural(smallest.label, p.size)}`).join(", ")}</>}
                </p>
              </div>
              <button type="button" onClick={clearMedicine} className="text-xs font-semibold text-accent hover:underline shrink-0">
                Change
              </button>
            </div>
          ) : (
            <div className="relative mt-1.5">
              <Search className="absolute left-3 top-1/2 -translate-y-1/2 h-4 w-4 text-muted-foreground" />
              <input
                id="medicine-search"
                type="text"
                value={term}
                onChange={(e) => setTerm(e.target.value)}
                placeholder="Search by brand name, generic name or barcode..."
                autoComplete="off"
                className="w-full pl-9 pr-9 py-2.5 rounded-lg border border-border bg-background text-sm focus:outline-none focus:ring-2 focus:ring-accent/30 focus:border-accent"
              />
              {searching && <Loader2 className="absolute right-3 top-1/2 -translate-y-1/2 h-4 w-4 animate-spin text-muted-foreground" />}
              {term.trim() !== "" && matches.length > 0 && (
                <ul className="absolute z-20 mt-1 w-full rounded-lg border border-border bg-card shadow-lg overflow-hidden">
                  {matches.map((m) => (
                    <li key={m.id}>
                      <button type="button" onClick={() => choose(m)} className="w-full text-left px-3 py-2 hover:bg-muted transition-colors">
                        <span className="text-sm font-medium">{m.name}</span>{" "}
                        <span className="text-sm text-muted-foreground">{m.strength}</span>
                        <span className="block text-[11px] text-muted-foreground">
                          {[m.dosage_form, m.generic_name, m.brand?.name].filter(Boolean).join(" · ")}
                        </span>
                      </button>
                    </li>
                  ))}
                </ul>
              )}
              {term.trim() && !searching && matches.length === 0 && (
                <p className="mt-1 text-[11px] text-muted-foreground">No medicine found. Add it under Inventory &rarr; Medicines first.</p>
              )}
            </div>
          )}
          <FieldError message={errors.medicine_id} />
        </div>

        <div className="grid grid-cols-1 sm:grid-cols-2 gap-4">
          <div>
            <Label htmlFor="batch_no">Batch number <span className="text-destructive">*</span></Label>
            <Input id="batch_no" value={batchNo} onChange={(e) => setBatchNo(e.target.value)} placeholder="e.g. NAPA-24C" maxLength={100} />
            <FieldError message={errors.batch_no} />
          </div>
          <div>
            <Label htmlFor="expiry_date">Expiry date <span className="text-destructive">*</span></Label>
            <Input id="expiry_date" type="date" min={today()} value={expiryDate} onChange={(e) => setExpiryDate(e.target.value)} />
            <FieldError message={errors.expiry_date} />
          </div>
          <div>
            <Label htmlFor="mfg_date">Manufacture date</Label>
            <Input id="mfg_date" type="date" max={today()} value={mfgDate} onChange={(e) => setMfgDate(e.target.value)} />
            <FieldError message={errors.mfg_date} />
          </div>
          <div>
            <Label htmlFor="purchase_price">
              Purchase price per {smallest ? smallest.label.toLowerCase() : "unit"} (&#2547;) <span className="text-destructive">*</span>
            </Label>
            <Input
              id="purchase_price" type="number" step="0.01" min="0" value={price} onChange={(e) => setPrice(e.target.value)}
              placeholder={medicine ? `selling price ${formatCurrency(medicine.selling_price)}` : "0.00"}
            />
            {medicine && packs.length > 1 && Number(price) > 0 && (
              <p className="text-[11px] text-muted-foreground mt-1">
                {packs.slice(1).map((p) => `${formatCurrency(Number(price) * p.size)} per ${p.label.toLowerCase()}`).join(" · ")}
              </p>
            )}
            <FieldError message={errors.purchase_price} />
          </div>
        </div>

        {/* Quantity in boxes, strips or tablets */}
        <div>
          <Label htmlFor="qty">Quantity received <span className="text-destructive">*</span></Label>
          <div className="flex gap-2 mt-1.5">
            <Input id="qty" type="number" min="1" step="1" value={qty} onChange={(e) => setQty(e.target.value)} placeholder="e.g. 5" className="flex-1 min-w-0" />
            <select
              aria-label="Quantity unit"
              className={cn(selectClass, "w-44 shrink-0")}
              value={pack?.key ?? "unit"}
              onChange={(e) => setPackKey(e.target.value as SaleUnitKey)}
              disabled={!medicine}
            >
              {(packs.length ? packs : [{ key: "unit" as const, label: "Unit", size: 1 }]).map((p) => (
                <option key={p.key} value={p.key}>
                  {plural(p.label, 2)}
                </option>
              ))}
            </select>
          </div>
          {medicine && pack && baseQty > 0 && (
            <p className="text-[12px] text-muted-foreground mt-1.5">
              Adds <b className="text-foreground">{baseQty} {plural(smallest.label, baseQty)}</b> to stock
              {pack.size > 1 && <> ({quantity} {plural(pack.label, quantity)} &times; {pack.size})</>}
            </p>
          )}
          <FieldError message={errors.qty} />
        </div>

        <div className="flex justify-end">
          <Button type="submit" disabled={saving || !medicine}>
            {saving ? <Loader2 className="h-4 w-4 mr-2 animate-spin" /> : <PackagePlus className="h-4 w-4 mr-2" />}
            Receive stock
          </Button>
        </div>
      </form>
      {question && <PackConfirmDialog questions={[question]} onConfirm={answered} onCancel={() => setQuestion(null)} />}
    </div>
  );
}
