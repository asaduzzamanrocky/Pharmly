"use client";

import { useLang } from "@/lib/i18n";
import DescriptionDialog from "@/components/pos/DescriptionDialog";
import { useCallback, useEffect, useMemo, useRef, useState } from "react";
import { toast } from "sonner";
import {
  Search, ShoppingCart, Plus, Minus, Trash2, X, Printer, ScanBarcode, Package,
  CheckCircle, Layers, AlertTriangle, ShieldAlert, Loader2, Info,
} from "lucide-react";
import { cn, formatCurrency } from "@/lib/utils";
import { ApiError, type Customer, type Doctor } from "@/lib/api";
import {
  Alternatives, PosMedicine, SaleMethod, SaleResponse, SaleUnit, SaleUnitKey,
  createSale, describeStock, getAlternatives, searchMedicines, suggestedMedicines,
} from "@/lib/pos";
import { printReceipt } from "@/lib/receipt";
import { currentShift, openShift, type Shift } from "@/lib/shifts";
import { getBusinessSettings } from "@/lib/settings";
import { useAuth } from "@/components/providers/AuthProvider";
import { Dialog, DialogContent, DialogDescription, DialogHeader, DialogTitle } from "@/components/ui/dialog";
import CustomerPicker from "@/components/pos/CustomerPicker";
import DoctorPicker from "@/components/pos/DoctorPicker";
import ReceiptOptionsControl, { useReceiptOptions } from "@/components/pos/ReceiptOptions";

// ---------- money (whole paisa, never floats) ----------

const toPaisa = (v: string | number) => Math.round(Number(v) * 100);
const fromPaisa = (p: number) => p / 100;

// ---------- cart ----------

interface CartLine {
  id: string; // medicine + unit, so the same medicine can be sold by tablet and by strip
  med: PosMedicine;
  unit: SaleUnitKey;
  qty: number;
  confirmed: boolean; // pharmacist confirmed the prescription (Rx / controlled only)
}

const unitOf = (line: CartLine): SaleUnit =>
  line.med.sale_units.find((u) => u.key === line.unit) ?? line.med.sale_units[0];

const needsPharmacist = (m: PosMedicine) => m.requires_prescription || m.is_controlled;

/** Smallest units of a medicine already used by other cart lines. */
function usedByOthers(cart: CartLine[], line: CartLine): number {
  return cart
    .filter((l) => l.med.id === line.med.id && l.id !== line.id)
    .reduce((sum, l) => sum + l.qty * unitOf(l).size, 0);
}

function lineMax(cart: CartLine[], line: CartLine): number {
  return Math.max(0, Math.floor((line.med.stock_qty - usedByOthers(cart, line)) / unitOf(line).size));
}

const PAYMENT_METHODS: { key: SaleMethod; label: string }[] = [
  { key: "cash", label: "Cash" },
  { key: "card", label: "Card" },
  { key: "bkash", label: "bKash" },
  { key: "nagad", label: "Nagad" },
];

const REFERENCE_HINT: Record<SaleMethod, string> = {
  due: "",
  cash: "Receipt no. (optional)",
  card: "Card approval code / last 4 digits",
  bkash: "bKash transaction ID (TrxID)",
  nagad: "Nagad transaction ID",
};

/** One payment toward the bill. A bill can be paid with several (split payment). */
interface PayRow {
  id: number;
  method: SaleMethod;
  amount: string;
  reference: string;
}

let payRowSeq = 0;
const newPayRow = (method: SaleMethod = "cash", amount = ""): PayRow => ({
  id: ++payRowSeq,
  method,
  amount,
  reference: "",
});

function errorText(e: unknown): string {
  if (e instanceof ApiError) {
    const first = Object.values(e.errors)[0]?.[0];
    if (e.status === 403) return "You don't have permission to do that.";
    return first ?? e.message;
  }
  return "Something went wrong.";
}

// ---------- small pieces ----------

function Badges({ m }: { m: PosMedicine }) {
  const { t } = useLang();
  return (
    <>
      {m.requires_prescription && (
        <span className="px-1.5 py-0.5 rounded text-[10px] font-semibold bg-warning/15 text-warning border border-warning/20">{t("Rx")}</span>
      )}
      {m.is_controlled && (
        <span className="px-1.5 py-0.5 rounded text-[10px] font-semibold bg-destructive/10 text-destructive border border-destructive/20">{t("Controlled")}</span>
      )}
    </>
  );
}

/** One button per way of selling this medicine: Tablet / Strip / Box. */
function AddButtons({ m, onAdd }: { m: PosMedicine; onAdd: (m: PosMedicine, unit: SaleUnitKey) => void }) {
  return (
    <div className="flex flex-wrap gap-1.5">
      {m.sale_units.map((u) => (
        <button
          key={u.key}
          disabled={u.max_qty < 1}
          onClick={() => onAdd(m, u.key)}
          title={u.size > 1 ? `${u.size} ${m.sale_units[0].label.toLowerCase()}s` : undefined}
          className="flex items-center gap-1 px-2.5 py-1.5 rounded-lg border border-border bg-background text-xs font-semibold hover:border-accent hover:bg-accent/5 disabled:opacity-40 disabled:cursor-not-allowed transition-colors"
        >
          <Plus className="h-3 w-3 text-accent" />
          {u.label}
          <span className="text-accent">{formatCurrency(u.price)}</span>
        </button>
      ))}
    </div>
  );
}

function MedicineCard({
  m, onAdd, onSimilar,
}: {
  m: PosMedicine;
  onAdd: (m: PosMedicine, unit: SaleUnitKey) => void;
  onSimilar: (m: PosMedicine) => void;
}) {
  const { t } = useLang();
  const [showInfo, setShowInfo] = useState(false);
  return (
    <div className={cn("bg-card rounded-2xl border border-border p-3.5 flex flex-col gap-2.5", !m.in_stock && "bg-muted/30")}>
      <div className="flex items-start justify-between gap-2">
        <div className="min-w-0">
          <p className="text-sm font-semibold text-foreground truncate">
            {m.name} <span className="font-normal text-muted-foreground">{m.strength}</span>
          </p>
          <p className="text-[11px] text-muted-foreground truncate">
            {[m.dosage_form, m.generic_name, m.brand].filter(Boolean).join(" · ")}
          </p>
        </div>
        <div className="flex gap-1 shrink-0"><Badges m={m} /></div>
      </div>
      <button type="button" onClick={() => setShowInfo(true)} className="self-start text-[11px] font-semibold text-accent hover:underline" data-testid="pos-info">{t("Description")}</button>
      <DescriptionDialog medicine={showInfo ? m : null} onClose={() => setShowInfo(false)} />

      {m.in_stock ? (
        <>
          <div className="text-[11px] text-muted-foreground">
            <span className="font-medium text-success">{describeStock(m)}</span>
            {m.batches[0] && (
              <span> · next expiry {m.batches[0].expiry_date} (batch {m.batches[0].batch_no})</span>
            )}
          </div>
          <AddButtons m={m} onAdd={onAdd} />
        </>
      ) : (
        <div className="flex items-center justify-between gap-2">
          <span className="text-xs font-semibold text-destructive">{t("Out of stock")}</span>
          <button
            onClick={() => onSimilar(m)}
            className="flex items-center gap-1.5 px-3 py-1.5 rounded-lg bg-accent text-accent-foreground text-xs font-semibold hover:opacity-90 transition-opacity"
          >
            <Layers className="h-3.5 w-3.5" /> {t("Similar products")}
          </button>
        </div>
      )}
    </div>
  );
}

// ---------- page ----------

export default function POSPage() {
  const { t } = useLang();
  const searchRef = useRef<HTMLInputElement>(null);
  const requestId = useRef(0);

  const [query, setQuery] = useState("");
  const [results, setResults] = useState<PosMedicine[]>([]);
  const [searching, setSearching] = useState(false);
  const [searchError, setSearchError] = useState<string | null>(null);
  const [searched, setSearched] = useState(false);
  const [showingSuggested, setShowingSuggested] = useState(false);
  const showingSuggestedRef = useRef(false);

  const [cart, setCart] = useState<CartLine[]>([]);
  const [customer, setCustomer] = useState<Customer | null>(null);
  // The seller's open cash register shift (undefined while loading). Selling needs one.
  const [shift, setShift] = useState<Shift | null | undefined>(undefined);
  const [openingCash, setOpeningCash] = useState("");
  const [openingShift, setOpeningShift] = useState(false);
  // Controlled medicines: who it is for and who prescribed it (goes into the register).
  const [patient, setPatient] = useState({ name: "", phone: "" });
  const [doctor, setDoctor] = useState<Doctor | null>(null);
  const [discount, setDiscount] = useState("");
  // The discount is typed as an amount (BDT) or a percentage; above the shop's cap only a Manager / Admin may go.
  const [discountMode, setDiscountMode] = useState<"amount" | "percent">("amount");
  const [maxDiscountPct, setMaxDiscountPct] = useState(10);
  const { hasRole } = useAuth();
  const canOverrideDiscount = hasRole("Admin", "Manager");
  const [payments, setPayments] = useState<PayRow[]>(() => [newPayRow()]);
  const [paying, setPaying] = useState(false);
  const [done, setDone] = useState<SaleResponse | null>(null);
  const [creditAsk, setCreditAsk] = useState<string | null>(null);   // the credit-limit message while a Manager / Admin decides
  const [creditReason, setCreditReason] = useState("");
  const [receiptOptions, setReceiptOptions] = useReceiptOptions();

  const [similarFor, setSimilarFor] = useState<PosMedicine | null>(null);
  const [similar, setSimilar] = useState<Alternatives | null>(null);
  const [similarLoading, setSimilarLoading] = useState(false);

  // VAT mode from the shop settings (default: prices include VAT). The server decides the real amounts.
  const [includeVat, setIncludeVat] = useState(true);
  useEffect(() => {
    getBusinessSettings()
      .then((s) => {
        setIncludeVat(s.prices_include_vat === "1");
        setMaxDiscountPct(Number(s.max_discount_percent));
      })
      .catch(() => {});
  }, []);

  useEffect(() => {
    const t = setTimeout(async () => {
      try {
        setShift(await currentShift());
      } catch {
        setShift(null);
      }
    }, 0);
    return () => clearTimeout(t);
  }, []);

  const startShift = async () => {
    setOpeningShift(true);
    try {
      setShift(await openShift(Number(openingCash || 0)));
      setOpeningCash("");
      toast.success(t("Shift opened. You can sell now."));
    } catch (e) {
      toast.error(errorText(e));
    } finally {
      setOpeningShift(false);
    }
  };

  // ----- search -----

  const runSearch = useCallback(async (text: string) => {
    const q = text.trim();
    const id = ++requestId.current;
    if (!q) {
      // nothing typed: the stocked medicines sold most often lately (never the whole catalogue)
      setSearched(false);
      setSearching(false);
      try {
        const list = await suggestedMedicines();
        if (id === requestId.current) {
          setResults(list);
          showingSuggestedRef.current = true;
          setShowingSuggested(true);
        }
      } catch {
        if (id === requestId.current) setResults([]);
      }
      return;
    }
    // the "often sold" list must not stay clickable while the search runs: a click would land on a card that is about to be replaced
    if (showingSuggestedRef.current) {
      showingSuggestedRef.current = false;
      setResults([]);
    }
    setShowingSuggested(false);
    setSearching(true);
    setSearchError(null);
    try {
      const data = await searchMedicines(q);
      if (id !== requestId.current) return; // a newer search finished first
      setResults(data);
      setSearched(true);
    } catch (e) {
      if (id === requestId.current) setSearchError(errorText(e));
    } finally {
      if (id === requestId.current) setSearching(false);
    }
  }, []);

  useEffect(() => {
    const t = setTimeout(() => runSearch(query), 250);
    return () => clearTimeout(t);
  }, [query, runSearch]);

  useEffect(() => {
    searchRef.current?.focus();
    // e.g. /sales/pos?q=napa, linked from Receive Stock.
    const q = new URLSearchParams(window.location.search).get("q");
    if (!q) return;
    const t = setTimeout(() => setQuery(q), 0);
    return () => clearTimeout(t);
  }, []);

  // ----- similar products -----

  const openSimilar = async (m: PosMedicine) => {
    setSimilarFor(m);
    setSimilar(null);
    setSimilarLoading(true);
    try {
      setSimilar(await getAlternatives(m.id));
    } catch (e) {
      toast.error(errorText(e));
      setSimilarFor(null);
    } finally {
      setSimilarLoading(false);
    }
  };

  // ----- cart actions -----

  const addToCart = (med: PosMedicine, unit: SaleUnitKey) => {
    const id = `${med.id}:${unit}`;
    const existing = cart.find((l) => l.id === id);
    const probe: CartLine = existing ?? { id, med, unit, qty: 0, confirmed: false };

    if (lineMax(cart, probe) < probe.qty + 1) {
      toast.error(`No more ${med.name} in stock to add.`);
      return;
    }
    setCart((prev) =>
      existing
        ? prev.map((l) => (l.id === id ? { ...l, qty: l.qty + 1 } : l))
        : [...prev, { id, med, unit, qty: 1, confirmed: false }],
    );
    setSimilarFor(null);
    searchRef.current?.focus();
  };

  const setQty = (line: CartLine, qty: number) => {
    const clamped = Math.min(Math.max(1, Math.floor(qty) || 1), Math.max(1, lineMax(cart, line)));
    setCart((prev) => prev.map((l) => (l.id === line.id ? { ...l, qty: clamped } : l)));
  };

  /** Switch a line between tablet / strip / box, merging with an existing line if there is one. */
  const changeUnit = (line: CartLine, unit: SaleUnitKey) => {
    if (unit === line.unit) return;
    setCart((prev) => {
      const newId = `${line.med.id}:${unit}`;
      const target = prev.find((l) => l.id === newId);
      const rest = prev.filter((l) => l.id !== line.id);
      if (target) return rest.map((l) => (l.id === newId ? { ...l, qty: l.qty + line.qty } : l));
      return prev.map((l) => (l.id === line.id ? { ...l, id: newId, unit } : l));
    });
  };

  const removeLine = (id: string) => setCart((prev) => prev.filter((l) => l.id !== id));

  // ----- totals (paisa) -----

  const totals = useMemo(() => {
    // What the customer pays for each cart line before the bill discount, and its tax rate.
    const rows = cart.map((l) => {
      const base = toPaisa(unitOf(l).price) * l.qty;
      const rate = Number(l.med.tax_rate);
      // Prices include VAT: the VAT is inside the price. Otherwise it is added on top.
      const gross = includeVat ? base : base + Math.round((base * rate) / 100);
      return { gross, rate };
    });
    const gross = rows.reduce((n, r) => n + r.gross, 0);
    const pct = Math.min(Math.max(Number(discount) || 0, 0), 100);
    const disc = Math.min(discountMode === "percent" ? Math.round((gross * pct) / 100) : toPaisa(discount || 0), gross);

    // The discount lowers what is taxed: share it over the lines and take the VAT out of what is left.
    let subtotal = 0;
    let tax = 0;
    for (const r of rows) {
      const after = gross > 0 ? r.gross - Math.round((r.gross * disc) / gross) : r.gross;
      const lineTax = Math.round((after * r.rate) / (100 + r.rate));
      subtotal += after - lineTax;
      tax += lineTax;
    }
    const overCap = disc > Math.round((gross * maxDiscountPct) / 100) && !canOverrideDiscount;
    return { subtotal, tax, discount: disc, total: gross - disc, overCap };
  }, [cart, discount, discountMode, includeVat, maxDiscountPct, canOverrideDiscount]);

  // Payments. A lone card / bKash / Nagad payment with no amount typed means "the full bill".
  const rowPaisa = (r: PayRow) =>
    r.amount.trim() !== "" ? toPaisa(r.amount) : payments.length === 1 && r.method !== "cash" ? totals.total : 0;
  const tendered = payments.reduce((sum, r) => sum + rowPaisa(r), 0);
  const nonCash = payments.filter((r) => r.method !== "cash").reduce((sum, r) => sum + rowPaisa(r), 0);
  const remaining = Math.max(0, totals.total - tendered);
  const change = Math.max(0, tendered - totals.total);
  const missingRef = payments.some((r) => r.method !== "cash" && r.method !== "due" && r.reference.trim() === "");
  const noAmount = payments.some((r) => rowPaisa(r) <= 0);
  const nonCashTooHigh = nonCash > totals.total;
  const overStock = cart.some((l) => l.qty > lineMax(cart, l));
  const unconfirmed = cart.some((l) => needsPharmacist(l.med) && !l.confirmed);
  const hasControlled = cart.some((l) => l.med.is_controlled);
  // The patient / doctor form sits below the cart lines: bring it into view when a controlled medicine is added.
  const controlledRef = useRef<HTMLDivElement>(null);
  useEffect(() => {
    if (hasControlled) controlledRef.current?.scrollIntoView({ block: "nearest", behavior: "smooth" });
  }, [hasControlled]);
  const controlledReady = !hasControlled || (patient.name.trim() !== "" && patient.phone.trim() !== "" && doctor !== null);
  const canCharge =
    shift != null && cart.length > 0 && !totals.overCap && !paying && !overStock && !unconfirmed && controlledReady && totals.total > 0 &&
    tendered >= totals.total && !missingRef && !noAmount && !nonCashTooHigh;

  const updatePay = (id: number, patch: Partial<PayRow>) =>
    setPayments((prev) => prev.map((r) => (r.id === id ? { ...r, ...patch } : r)));

  /** Add another payment, starting from whatever is still unpaid. */
  const addSplit = () => {
    if (payments.length >= 5) return;
    setPayments((prev) => {
      // Make an implied full-bill amount explicit before splitting it.
      const rows = prev.map((r) =>
        prev.length === 1 && r.amount.trim() === "" && r.method !== "cash" ? { ...r, amount: String(fromPaisa(totals.total)) } : r,
      );
      const paid = rows.reduce((sum, r) => sum + (r.amount.trim() !== "" ? toPaisa(r.amount) : 0), 0);
      const left = Math.max(0, totals.total - paid);
      const method: SaleMethod = rows.some((r) => r.method === "cash") ? "bkash" : "cash";
      return [...rows, newPayRow(method, left > 0 ? String(fromPaisa(left)) : "")];
    });
  };

  /** Put the unpaid amount (the bill minus the other rows) into this row. */
  const fillRemaining = (id: number) => {
    const others = payments.filter((r) => r.id !== id).reduce((sum, r) => sum + rowPaisa(r), 0);
    updatePay(id, { amount: String(fromPaisa(Math.max(0, totals.total - others))) });
  };

  // ----- checkout -----

  const charge = async (creditOverrideReason?: string) => {
    setPaying(true);
    try {
      const sale = await createSale({
        ...(customer ? { customer_id: customer.id } : {}),
        ...(creditOverrideReason ? { credit_override_reason: creditOverrideReason } : {}),
        ...(hasControlled && doctor
          ? { controlled: { patient_name: patient.name.trim(), patient_phone: patient.phone.trim(), doctor_id: doctor.id } }
          : {}),
        items: cart.map((l) => ({
          medicine_id: l.med.id,
          sale_unit: l.unit,
          quantity: l.qty,
          ...(needsPharmacist(l.med) ? { pharmacist_confirmed: l.confirmed } : {}),
        })),
        ...(discountMode === "percent" ? { discount_percent: Number(discount) || 0 } : { discount: fromPaisa(totals.discount) }),
        payments: payments.map((r) => ({
          method: r.method,
          amount: fromPaisa(rowPaisa(r)),
          ...(r.reference.trim() ? { reference: r.reference.trim() } : {}),
        })),
      });
      setDone(sale);
      setCart([]);
      setDiscount("");
      setCustomer(null);
      setPatient({ name: "", phone: "" });
      setDoctor(null);
      setPayments([newPayRow()]);
      setCreditAsk(null);
      setCreditReason("");
      runSearch(query); // stock changed: refresh what is on screen
    } catch (e) {
      // Over the customer's credit limit: a Manager or Admin can allow it with a reason; a Cashier is told to ask one.
      if (e instanceof ApiError && e.errors.credit_limit && hasRole("Admin", "Manager")) {
        setCreditAsk(e.errors.credit_limit[0]);
      } else {
        toast.error(errorText(e));
        setCreditAsk(null);
      }
      runSearch(query);
    } finally {
      setPaying(false);
    }
  };

  const newSale = () => {
    setDone(null);
    setQuery("");
    searchRef.current?.focus();
  };

  return (
    <div className="flex flex-col lg:flex-row gap-4 lg:gap-5 min-h-[calc(100vh-8rem)]">
      {/* Left: search and results */}
      <div className="flex-1 flex flex-col min-w-0">
        {shift === null && (
          <div className="rounded-2xl border border-warning/40 bg-warning/10 p-4 mb-4 flex flex-col sm:flex-row sm:items-end gap-3">
            <div className="flex-1">
              <p className="text-sm font-semibold">{t("No open cash register shift")}</p>
              <p className="text-xs text-muted-foreground">{t("Open a shift with the cash in the drawer to start selling.")}</p>
            </div>
            <input
              type="number" min={0} step="0.01" value={openingCash} onChange={(e) => setOpeningCash(e.target.value)}
              placeholder={t("Opening cash")} aria-label={t("Opening cash")}
              className="sm:w-36 py-2 px-3 rounded-lg border border-border bg-background text-sm"
            />
            <button
              onClick={startShift} disabled={openingShift}
              className="px-4 py-2 rounded-lg bg-accent text-accent-foreground text-sm font-semibold hover:opacity-90 disabled:opacity-50"
            >
              {openingShift ? "Opening..." : "Open shift"}
            </button>
          </div>
        )}
        <div className="bg-card rounded-2xl border border-border p-4 mb-4">
          <div className="relative">
            <Search className="absolute left-3.5 top-1/2 -translate-y-1/2 h-4 w-4 text-muted-foreground" />
            <input
              ref={searchRef}
              type="text"
              value={query}
              onChange={(e) => setQuery(e.target.value)}
              onKeyDown={(e) => e.key === "Enter" && runSearch(query)}
              placeholder={t("Search brand, generic name, strength or scan a barcode...")}
              className="w-full pl-10 pr-10 py-3 rounded-xl border border-border bg-background text-sm focus:outline-none focus:ring-2 focus:ring-accent/30 focus:border-accent"
            />
            <div className="absolute right-3 top-1/2 -translate-y-1/2">
              {searching ? (
                <Loader2 className="h-4 w-4 animate-spin text-muted-foreground" />
              ) : query ? (
                <button onClick={() => { setQuery(""); searchRef.current?.focus(); }} className="text-muted-foreground hover:text-foreground">
                  <X className="h-4 w-4" />
                </button>
              ) : null}
            </div>
          </div>
          <p className="flex items-center gap-1.5 mt-2 px-1 text-[11px] text-muted-foreground">
            <ScanBarcode className="h-3 w-3" /> {t("USB barcode scanners work here too: scan, and the product appears.")}
          </p>
        </div>

        <div className="flex-1 overflow-y-auto">
          {searchError && (
            <div className="rounded-xl border border-destructive/30 bg-destructive/5 p-4 text-sm text-destructive">{searchError}</div>
          )}

          {!searchError && results.length > 0 && showingSuggested && (
            <p className="text-xs font-semibold text-muted-foreground mb-2" data-testid="pos-suggested-title">{t("Often sold lately (in stock)")}</p>
          )}
          {!searchError && results.length > 0 && (
            <div className="grid grid-cols-1 xl:grid-cols-2 gap-3">
              {results.map((m) => (
                <MedicineCard key={m.id} m={m} onAdd={addToCart} onSimilar={openSimilar} />
              ))}
            </div>
          )}

          {!searchError && results.length === 0 && (
            <div className="flex flex-col items-center justify-center py-20 text-muted-foreground">
              <Package className="h-16 w-16 mb-4 opacity-20" />
              <p className="text-base font-medium">{searched ? "No medicines found" : "Search for a medicine"}</p>
              <p className="text-sm mt-1">
                {searched ? "Check the spelling or try the generic name." : "Sell by tablet, strip or box. Out of stock? We will show similar products."}
              </p>
            </div>
          )}
        </div>
      </div>

      {/* Right: cart */}
      <div className="w-full lg:w-[420px] shrink-0 flex flex-col bg-card rounded-2xl border border-border lg:sticky lg:top-20 lg:max-h-[calc(100vh-6rem)]">
        <div className="p-4 border-b border-border flex items-center gap-3">
          <div className="w-10 h-10 rounded-xl bg-accent/10 flex items-center justify-center">
            <ShoppingCart className="h-5 w-5 text-accent" />
          </div>
          <div className="flex-1">
            <h2 className="text-sm font-bold text-foreground">{t("Current Order")}</h2>
            <p className="text-[11px] text-muted-foreground">{cart.length} line{cart.length !== 1 ? "s" : ""}</p>
          </div>
          {cart.length > 0 && (
            <button onClick={() => setCart([])} className="flex items-center gap-1 px-2.5 py-1.5 rounded-lg text-xs font-medium text-destructive hover:bg-destructive/10">
              <Trash2 className="h-3.5 w-3.5" /> {t("Clear")}
            </button>
          )}
        </div>

        <div className="px-3 pt-3">
          <CustomerPicker
            value={customer}
            onChange={(c) => {
              setCustomer(c);
              // "On account" needs a customer: without one, those rows go back to cash.
              if (!c) setPayments((prev) => prev.map((r) => (r.method === "due" ? { ...r, method: "cash" } : r)));
            }}
          />
        </div>

        <div className="flex-1 overflow-y-auto p-3 space-y-2.5 min-h-40">
          {cart.length === 0 && (
            <p className="text-center text-sm text-muted-foreground py-10">{t("Cart is empty")}</p>
          )}

          {cart.map((line) => {
            const u = unitOf(line);
            const max = lineMax(cart, line);
            const lineTotal = toPaisa(u.price) * line.qty;
            return (
              <div key={line.id} className="rounded-xl border border-border p-3 space-y-2">
                <div className="flex items-start justify-between gap-2">
                  <div className="min-w-0">
                    <p className="text-sm font-semibold truncate">
                      {line.med.name} <span className="font-normal text-muted-foreground">{line.med.strength}</span>
                    </p>
                    <p className="text-[11px] text-muted-foreground">
                      {formatCurrency(u.price)} per {u.label.toLowerCase()}
                      {u.size > 1 && ` (${u.size} ${line.med.sale_units[0].label.toLowerCase()}s)`}
                    </p>
                  </div>
                  <button onClick={() => removeLine(line.id)} className="text-muted-foreground hover:text-destructive p-1">
                    <X className="h-4 w-4" />
                  </button>
                </div>

                {line.med.sale_units.length > 1 && (
                  <div className="flex gap-1 p-0.5 rounded-lg bg-muted w-fit">
                    {line.med.sale_units.map((opt) => (
                      <button
                        key={opt.key}
                        onClick={() => changeUnit(line, opt.key)}
                        className={cn(
                          "px-2.5 py-1 rounded-md text-[11px] font-semibold transition-colors",
                          opt.key === line.unit ? "bg-card text-accent shadow-sm" : "text-muted-foreground hover:text-foreground",
                        )}
                      >
                        {opt.label}
                      </button>
                    ))}
                  </div>
                )}

                <div className="flex items-center justify-between">
                  <div className="flex items-center gap-1">
                    <button onClick={() => setQty(line, line.qty - 1)} className="w-7 h-7 rounded-lg border border-border flex items-center justify-center hover:bg-muted">
                      <Minus className="h-3 w-3" />
                    </button>
                    <input
                      type="number"
                      min={1}
                      value={line.qty}
                      onChange={(e) => setQty(line, Number(e.target.value))}
                      className="w-14 text-center text-sm font-semibold py-1 rounded-lg border border-border bg-background"
                    />
                    <button onClick={() => setQty(line, line.qty + 1)} disabled={line.qty >= max} className="w-7 h-7 rounded-lg border border-border flex items-center justify-center hover:bg-muted disabled:opacity-40">
                      <Plus className="h-3 w-3" />
                    </button>
                    <span className="ml-1.5 text-[10px] text-muted-foreground">{t("max {max}", { max })}</span>
                  </div>
                  <span className="text-sm font-bold">{formatCurrency(fromPaisa(lineTotal))}</span>
                </div>

                {needsPharmacist(line.med) && (
                  <label className="flex items-start gap-2 rounded-lg bg-warning/10 border border-warning/20 p-2 text-[11px] text-warning cursor-pointer">
                    <input
                      type="checkbox"
                      checked={line.confirmed}
                      onChange={(e) => setCart((prev) => prev.map((l) => (l.id === line.id ? { ...l, confirmed: e.target.checked } : l)))}
                      className="mt-0.5"
                    />
                    <span>
                      <ShieldAlert className="inline h-3 w-3 mr-1" />
                      Pharmacist has checked the {line.med.is_controlled ? "controlled-drug" : "prescription"} for this item.
                    </span>
                  </label>
                )}
              </div>
            );
          })}

          {hasControlled && (
            <div ref={controlledRef} className="rounded-xl border border-destructive/30 bg-destructive/5 p-3 space-y-2.5">
              <p className="flex items-center gap-1.5 text-xs font-bold text-destructive">
                <ShieldAlert className="h-3.5 w-3.5" /> {t("Controlled medicine: patient and doctor are recorded in the register")}
              </p>
              <div className="grid grid-cols-2 gap-2">
                <input
                  type="text" value={patient.name} onChange={(e) => setPatient({ ...patient, name: e.target.value })}
                  placeholder={t("Patient name")} aria-label={t("Patient name")} maxLength={255}
                  className="min-w-0 py-2 px-3 rounded-lg border border-border bg-background text-sm"
                />
                <input
                  type="tel" value={patient.phone} onChange={(e) => setPatient({ ...patient, phone: e.target.value })}
                  placeholder={t("Patient phone")} aria-label={t("Patient phone")} maxLength={20}
                  className="min-w-0 py-2 px-3 rounded-lg border border-border bg-background text-sm"
                />
              </div>
              {customer && (patient.name !== customer.name || patient.phone !== customer.phone) && (
                <button
                  type="button" onClick={() => setPatient({ name: customer.name, phone: customer.phone })}
                  className="text-[11px] font-semibold text-accent hover:underline"
                >
                  {t("Patient is {name}", { name: customer.name })}
                </button>
              )}
              <DoctorPicker value={doctor} onChange={setDoctor} />
              {!controlledReady && <p className="text-[11px] text-destructive">{t("Enter the patient name, phone and choose the doctor.")}</p>}
            </div>
          )}
        </div>

        {/* Totals and payment */}
        <div className="p-4 border-t border-border space-y-3">
          <div className="space-y-1 text-sm">
            <div className="flex justify-between text-muted-foreground"><span>{t("Subtotal (excl. VAT)")}</span><span>{formatCurrency(fromPaisa(totals.subtotal))}</span></div>
            <div className="flex justify-between text-muted-foreground"><span>{includeVat ? "VAT (included)" : "VAT"}</span><span>{formatCurrency(fromPaisa(totals.tax))}</span></div>
            <div className="flex justify-between items-center text-muted-foreground">
              <span>{t("Discount")}</span>
              <span className="flex items-center gap-1">
                <select
                  value={discountMode} onChange={(e) => setDiscountMode(e.target.value as "amount" | "percent")}
                  className="text-sm py-1 px-1 rounded-lg border border-border bg-background" aria-label={t("Discount type")}
                >
                  <option value="amount">৳</option>
                  <option value="percent">%</option>
                </select>
                <input
                  type="number" min={0} value={discount} onChange={(e) => setDiscount(e.target.value)} placeholder="0"
                  className="w-20 text-right text-sm py-1 px-2 rounded-lg border border-border bg-background"
                />
              </span>
            </div>
            {totals.discount > 0 && <div className="flex justify-between text-muted-foreground"><span>{t("Discount given")}</span><span>-{formatCurrency(fromPaisa(totals.discount))}</span></div>}
            {totals.overCap && <p className="text-xs text-destructive">{t("More than {maxDiscountPct}% needs a Manager or Admin.", { maxDiscountPct })}</p>}
            <div className="flex justify-between text-lg font-bold pt-1 border-t border-border">
              <span>{t("Total")}</span><span className="text-accent">{formatCurrency(fromPaisa(totals.total))}</span>
            </div>
          </div>

          <div className="space-y-2">
            {payments.map((row) => (
              <div key={row.id} className="rounded-xl border border-border p-2 space-y-2">
                <div className="flex items-center gap-1.5">
                  <div className={cn("grid gap-1.5 flex-1", customer ? "grid-cols-5" : "grid-cols-4")}>
                    {(customer ? [...PAYMENT_METHODS, { key: "due" as SaleMethod, label: "Due" }] : PAYMENT_METHODS).map((p) => (
                      <button
                        key={p.key}
                        onClick={() => updatePay(row.id, { method: p.key })}
                        className={cn(
                          "py-1.5 rounded-lg border text-xs font-semibold transition-colors",
                          row.method === p.key ? "border-accent bg-accent/10 text-accent" : "border-border text-muted-foreground hover:bg-muted",
                        )}
                      >
                        {p.label}
                      </button>
                    ))}
                  </div>
                  {payments.length > 1 && (
                    <button
                      onClick={() => setPayments((prev) => prev.filter((r) => r.id !== row.id))}
                      aria-label={t("Remove payment")}
                      className="p-1 text-muted-foreground hover:text-destructive"
                    >
                      <X className="h-4 w-4" />
                    </button>
                  )}
                </div>
                <div className="flex items-center gap-2">
                  <input
                    type="number" min={0} value={row.amount} onChange={(e) => updatePay(row.id, { amount: e.target.value })}
                    placeholder={row.method === "cash" ? "Cash received" : payments.length === 1 ? String(fromPaisa(totals.total)) : "Amount"}
                    aria-label={t("Payment amount")}
                    className="flex-1 min-w-0 py-2 px-3 rounded-lg border border-border bg-background text-sm"
                  />
                  <button onClick={() => fillRemaining(row.id)} className="px-2.5 py-2 rounded-lg border border-border text-[11px] font-semibold text-muted-foreground hover:bg-muted">
                    {t("Exact")}
                  </button>
                </div>
                {((row.method !== "cash" && row.method !== "due") || row.reference !== "") && (
                  <input
                    type="text" maxLength={100} value={row.reference} onChange={(e) => updatePay(row.id, { reference: e.target.value })}
                    placeholder={REFERENCE_HINT[row.method]}
                    aria-label={t("Payment reference")}
                    className={cn(
                      "w-full py-2 px-3 rounded-lg border bg-background text-sm",
                      row.method !== "cash" && row.method !== "due" && row.reference.trim() === "" ? "border-warning/60" : "border-border",
                    )}
                  />
                )}
              </div>
            ))}

            <div className="flex items-center justify-between text-sm">
              {payments.length < 5 ? (
                <button onClick={addSplit} className="flex items-center gap-1 text-xs font-semibold text-accent hover:underline">
                  <Plus className="h-3.5 w-3.5" /> {t("Split payment")}
                </button>
              ) : <span />}
              {remaining > 0 && tendered > 0 ? (
                <span className="text-warning font-medium">Remaining {formatCurrency(fromPaisa(remaining))}</span>
              ) : (
                <span className="text-muted-foreground">{t("Change")} <b className="text-foreground">{formatCurrency(fromPaisa(change))}</b></span>
              )}
            </div>
          </div>

          {(missingRef || nonCashTooHigh) && cart.length > 0 && (
            <p className="flex items-center gap-1.5 text-[11px] text-warning">
              <AlertTriangle className="h-3.5 w-3.5" />
              {nonCashTooHigh
                ? "Card, bKash and Nagad cannot be more than the bill. Only cash gives change."
                : "Enter the transaction reference for card, bKash and Nagad."}
            </p>
          )}

          {(overStock || unconfirmed) && (
            <p className="flex items-center gap-1.5 text-[11px] text-warning">
              <AlertTriangle className="h-3.5 w-3.5" />
              {overStock ? "A line is more than the stock available." : "Confirm the prescription on restricted items."}
            </p>
          )}

          <button
            onClick={() => charge()}
            disabled={!canCharge}
            className="w-full py-3 rounded-xl bg-accent text-accent-foreground font-bold text-sm hover:opacity-90 disabled:opacity-40 disabled:cursor-not-allowed flex items-center justify-center gap-2"
          >
            {paying && <Loader2 className="h-4 w-4 animate-spin" />}
            Charge {formatCurrency(fromPaisa(totals.total))}
          </button>
        </div>
      </div>

      {/* Similar products */}
      <Dialog open={creditAsk !== null} onOpenChange={(open) => !open && !paying && setCreditAsk(null)}>
        <DialogContent className="max-w-md">
          <DialogHeader>
            <DialogTitle>{t("Over the credit limit")}</DialogTitle>
            <DialogDescription>{creditAsk}</DialogDescription>
          </DialogHeader>
          <label className="block text-sm">{t("Reason for allowing it (kept in the audit log)")}
            <textarea className="mt-1 w-full rounded-lg border border-border bg-background p-2.5 text-sm" rows={3} maxLength={255} value={creditReason} onChange={(e) => setCreditReason(e.target.value)} aria-label={t("Credit override reason")} />
          </label>
          <div className="flex justify-end gap-2">
            <button type="button" className="px-4 py-2 rounded-lg border border-border text-sm" onClick={() => setCreditAsk(null)} disabled={paying}>{t("Cancel")}</button>
            <button type="button" className="px-4 py-2 rounded-lg bg-accent text-accent-foreground text-sm font-semibold disabled:opacity-50" disabled={paying || creditReason.trim().length < 3} onClick={() => charge(creditReason.trim())}>{t("Allow and charge")}</button>
          </div>
        </DialogContent>
      </Dialog>

      <Dialog open={similarFor !== null} onOpenChange={(open) => !open && setSimilarFor(null)}>
        <DialogContent className="max-w-2xl max-h-[85vh] overflow-y-auto">
          <DialogHeader>
            <DialogTitle>{t("Similar to {name} {strength}", { name: similarFor?.name, strength: similarFor?.strength })}</DialogTitle>
            <DialogDescription>
              {t("Only products with unexpired stock are listed. You choose what to sell.")}
            </DialogDescription>
          </DialogHeader>

          {similarLoading && (
            <div className="flex justify-center py-10"><Loader2 className="h-5 w-5 animate-spin text-muted-foreground" /></div>
          )}

          {similar?.blocked && (
            <div className="rounded-xl border border-destructive/30 bg-destructive/5 p-4 text-sm text-destructive">
              {similar.blocked_reason}
            </div>
          )}

          {similar && !similar.blocked && similar.levels.every((l) => l.items.length === 0) && (
            <p className="text-sm text-muted-foreground py-6 text-center">{t("No similar product is in stock.")}</p>
          )}

          {similar?.levels.filter((l) => l.items.length > 0).map((level) => (
            <section key={level.level} className="space-y-2">
              <div>
                <h3 className="text-sm font-bold flex items-center gap-2">
                  <span className={cn(
                    "w-5 h-5 rounded-full text-[11px] flex items-center justify-center text-white",
                    level.level === 1 ? "bg-success" : level.level === 2 ? "bg-warning" : "bg-muted-foreground",
                  )}>{level.level}</span>
                  {level.label}
                </h3>
                {level.warning && (
                  <p className={cn("flex items-center gap-1 text-[11px] mt-1", level.level === 3 ? "text-muted-foreground" : "text-warning")}>
                    {level.level === 3 ? <Info className="h-3 w-3" /> : <AlertTriangle className="h-3 w-3" />}
                    {level.warning}
                  </p>
                )}
              </div>
              {level.items.map((m) => (
                <div key={m.id} className="rounded-xl border border-border p-3 space-y-2">
                  <div className="flex items-start justify-between gap-2">
                    <div className="min-w-0">
                      <p className="text-sm font-semibold">{m.name} <span className="font-normal text-muted-foreground">{m.strength}</span></p>
                      <p className="text-[11px] text-muted-foreground">
                        {[m.dosage_form, m.generic_name, m.brand].filter(Boolean).join(" · ")}
                      </p>
                      <p className="text-[11px] text-success font-medium">{describeStock(m)}</p>
                    </div>
                    <div className="flex gap-1"><Badges m={m} /></div>
                  </div>
                  {level.level === 3 ? (
                    <p className="text-[11px] text-muted-foreground">{t("Information only. Ask the pharmacist before offering this.")}</p>
                  ) : (
                    <AddButtons m={m} onAdd={addToCart} />
                  )}
                </div>
              ))}
            </section>
          ))}
        </DialogContent>
      </Dialog>

      {/* Sale complete */}
      <Dialog open={done !== null} onOpenChange={(open) => !open && newSale()}>
        <DialogContent className="max-w-sm">
          <DialogHeader>
            <DialogTitle className="flex items-center gap-2"><CheckCircle className="h-5 w-5 text-success" /> {t("Sale complete")}</DialogTitle>
            <DialogDescription>{t("Invoice {invoice_no}", { invoice_no: done?.invoice_no })}</DialogDescription>
          </DialogHeader>
          {done && (
            <div className="space-y-1 text-sm">
              <div className="flex justify-between"><span className="text-muted-foreground">{t("Total")}</span><b>{formatCurrency(done.total)}</b></div>
              <div className="flex justify-between"><span className="text-muted-foreground">{t("Paid")}</span><span>{formatCurrency(done.amount_paid)}</span></div>
              <div className="flex justify-between"><span className="text-muted-foreground">{t("Change")}</span><span>{formatCurrency(done.change_given)}</span></div>
            </div>
          )}
          <ReceiptOptionsControl options={receiptOptions} onChange={setReceiptOptions} />
          <div className="flex gap-2 pt-2">
            <button onClick={() => done && printReceipt(done, receiptOptions)} className="flex-1 flex items-center justify-center gap-2 py-2.5 rounded-xl border border-border text-sm font-semibold hover:bg-muted">
              <Printer className="h-4 w-4" /> {t("Print receipt")}
            </button>
            <button onClick={newSale} className="flex-1 py-2.5 rounded-xl bg-accent text-accent-foreground text-sm font-semibold hover:opacity-90">
              {t("New sale")}
            </button>
          </div>
        </DialogContent>
      </Dialog>
    </div>
  );
}
