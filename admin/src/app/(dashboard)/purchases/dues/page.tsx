"use client";

import { useCallback, useEffect, useState } from "react";
import { Loader2 } from "lucide-react";
import { toast } from "sonner";
import { Button } from "@/components/ui/button";
import { Dialog, DialogContent, DialogDescription, DialogHeader, DialogTitle } from "@/components/ui/dialog";
import { selectClass, thClass } from "@/components/ui/data-table-parts";
import { useAuth } from "@/components/providers/AuthProvider";
import { api } from "@/lib/api";
import { today } from "@/lib/purchasing";
import { describeError } from "@/lib/useResource";
import { cn, formatCurrency } from "@/lib/utils";
import { useLang } from "@/lib/i18n";

interface DueRow {
  supplier_id: number;
  supplier: string;
  purchased: string;
  credits: string;
  paid: string;
  balance: string;
}

interface Ledger {
  supplier: { id: number; name: string };
  balance: string;
  entries: { date: string; type: "purchase" | "return" | "payment"; ref: string; note: string | null; amount: string; balance: string }[];
}

const TYPE_LABEL = { purchase: "Delivery", return: "Return credit", payment: "Payment" } as const;

function LedgerDialog({ supplierId, canManage, onClose, onChanged }: { supplierId: number | null; canManage: boolean; onClose: () => void; onChanged: () => void }) {
  const [ledger, setLedger] = useState<Ledger | null>(null);
  const [amount, setAmount] = useState("");
  const [method, setMethod] = useState("bank");
  const [reference, setReference] = useState("");
  const [paidDate, setPaidDate] = useState(today());
  const [note, setNote] = useState("");
  const [saving, setSaving] = useState(false);
  const [error, setError] = useState<string | null>(null);

  const load = useCallback((id: number) => api.get<Ledger>(`/api/supplier-dues/${id}`).then(setLedger).catch((e) => toast.error(describeError(e).message)), []);

  useEffect(() => {
    const t = setTimeout(() => {
      setLedger(null);
      setAmount("");
      setReference("");
      setNote("");
      setError(null);
      if (supplierId !== null) load(supplierId);
    }, 0);
    return () => clearTimeout(t);
  }, [supplierId, load]);

  const pay = async () => {
    if (!ledger) return;
    setSaving(true);
    setError(null);
    try {
      await api.post("/api/supplier-payments", { supplier_id: ledger.supplier.id, amount: Number(amount), method, reference: reference || null, paid_date: paidDate, note: note || null });
      toast.success("Payment recorded");
      setAmount("");
      setReference("");
      setNote("");
      await load(ledger.supplier.id);
      onChanged();
    } catch (e) {
      setError(describeError(e).message);
    } finally {
      setSaving(false);
    }
  };

  return (
    <Dialog open={supplierId !== null} onOpenChange={(o) => !o && !saving && onClose()}>
      <DialogContent className="max-w-3xl max-h-[90vh] overflow-y-auto">
        <DialogHeader>
          <DialogTitle>{ledger?.supplier.name ?? "Supplier"}</DialogTitle>
          <DialogDescription>{ledger ? `Owed now: ${formatCurrency(ledger.balance)}` : "Loading..."}</DialogDescription>
        </DialogHeader>
        {!ledger ? (
          <div className="py-8 flex justify-center"><Loader2 className="h-5 w-5 animate-spin text-muted-foreground" /></div>
        ) : (
          <div className="space-y-4 text-sm">
            {canManage && Number(ledger.balance) > 0 && (
              <div className="rounded-lg border border-border p-3 space-y-2">
                <p className="font-semibold">Record a payment</p>
                <div className="grid sm:grid-cols-4 gap-2">
                  <input type="number" min={0} step="0.01" className={selectClass} placeholder="Amount" value={amount} onChange={(e) => setAmount(e.target.value)} aria-label="Amount" />
                  <select className={selectClass} value={method} onChange={(e) => setMethod(e.target.value)} aria-label="Method">
                    <option value="bank">Bank</option>
                    <option value="cash">Cash</option>
                    <option value="bkash">bKash</option>
                    <option value="nagad">Nagad</option>
                  </select>
                  <input className={selectClass} placeholder={method === "cash" ? "Reference (optional)" : "Slip / transaction ID"} value={reference} onChange={(e) => setReference(e.target.value)} aria-label="Reference" />
                  <input type="date" className={selectClass} value={paidDate} max={today()} onChange={(e) => setPaidDate(e.target.value)} aria-label="Date" />
                </div>
                <input className={cn(selectClass, "w-full")} placeholder="Note (optional)" value={note} onChange={(e) => setNote(e.target.value)} maxLength={255} />
                {error && <p role="alert" className="text-destructive">{error}</p>}
                <Button disabled={saving || !(Number(amount) > 0) || (method !== "cash" && !reference.trim())} onClick={pay}>{saving && <Loader2 className="h-4 w-4 mr-2 animate-spin" />}Record payment</Button>
              </div>
            )}
            <table className="w-full">
              <thead><tr className="text-xs text-muted-foreground text-left"><th className="py-1">Date</th><th>What</th><th className="text-right">Amount</th><th className="text-right">Balance</th></tr></thead>
              <tbody className="divide-y divide-border">
                {ledger.entries.length === 0 && <tr><td colSpan={4} className="py-4 text-muted-foreground">No activity yet.</td></tr>}
                {[...ledger.entries].reverse().map((e, i) => (
                  <tr key={i}>
                    <td className="py-2">{e.date}</td>
                    <td>{TYPE_LABEL[e.type]} <span className="font-mono text-xs">{e.ref}</span>{e.note && <p className="text-[11px] text-muted-foreground">{e.note}</p>}</td>
                    <td className={cn("text-right", e.type === "purchase" ? "" : "text-success")}>{e.type === "purchase" ? "" : "-"}{formatCurrency(e.amount)}</td>
                    <td className="text-right">{formatCurrency(e.balance)}</td>
                  </tr>
                ))}
              </tbody>
            </table>
          </div>
        )}
      </DialogContent>
    </Dialog>
  );
}

export default function SupplierDuesPage() {
  const { t } = useLang();
  const { hasRole } = useAuth();
  const allowed = hasRole("Admin", "Manager", "Pharmacist");
  const canManage = hasRole("Admin", "Manager");
  const [rows, setRows] = useState<DueRow[] | null>(null);
  const [totalOwed, setTotalOwed] = useState("0.00");
  const [error, setError] = useState<string | null>(null);
  const [openId, setOpenId] = useState<number | null>(null);

  const load = useCallback(() => {
    api
      .get<{ total_owed: string; data: DueRow[] }>("/api/supplier-dues")
      .then((r) => {
        setRows(r.data);
        setTotalOwed(r.total_owed);
      })
      .catch((e) => setError(describeError(e).message));
  }, []);

  useEffect(() => {
    const t = setTimeout(load, 0);
    return () => clearTimeout(t);
  }, [load]);

  if (!allowed) return <p className="text-muted-foreground">Only the pharmacy team can see supplier dues.</p>;

  return (
    <div className="space-y-6">
      <div>
        <h1 className="text-2xl font-bold text-foreground">{t("Supplier Dues")}</h1>
        <p className="text-muted-foreground mt-1">What the shop owes each supplier: deliveries, minus credits for returned stock, minus payments.</p>
      </div>
      <div className="bg-card rounded-xl border border-border p-4"><p className="text-sm text-muted-foreground">Total owed</p><p className="text-2xl font-bold">{formatCurrency(totalOwed)}</p></div>
      <div className="bg-card rounded-xl border border-border overflow-hidden">
        <div className="overflow-x-auto">
          <table className="w-full">
            <thead>
              <tr className="border-b border-border">
                <th className={cn(thClass, "text-left")}>Supplier</th>
                <th className={cn(thClass, "text-right hidden md:table-cell")}>Delivered</th>
                <th className={cn(thClass, "text-right hidden md:table-cell")}>Credits</th>
                <th className={cn(thClass, "text-right hidden md:table-cell")}>{t("Paid")}</th>
                <th className={cn(thClass, "text-right")}>Owed</th>
              </tr>
            </thead>
            <tbody className="divide-y divide-border">
              {error && <tr><td colSpan={5} className="px-5 py-6 text-destructive">{error}</td></tr>}
              {!error && rows === null && <tr><td colSpan={5} className="px-5 py-6 text-muted-foreground">Loading...</td></tr>}
              {rows?.length === 0 && <tr><td colSpan={5} className="px-5 py-6 text-muted-foreground">No supplier activity yet.</td></tr>}
              {rows?.map((r) => (
                <tr key={r.supplier_id} className="hover:bg-muted/30 cursor-pointer" onClick={() => setOpenId(r.supplier_id)}>
                  <td className="px-5 py-3.5 text-sm font-medium">{r.supplier}</td>
                  <td className="px-5 py-3.5 text-sm text-right hidden md:table-cell">{formatCurrency(r.purchased)}</td>
                  <td className="px-5 py-3.5 text-sm text-right hidden md:table-cell">{formatCurrency(r.credits)}</td>
                  <td className="px-5 py-3.5 text-sm text-right hidden md:table-cell">{formatCurrency(r.paid)}</td>
                  <td className={cn("px-5 py-3.5 text-sm text-right font-semibold", Number(r.balance) > 0 && "text-destructive")}>{formatCurrency(r.balance)}</td>
                </tr>
              ))}
            </tbody>
          </table>
        </div>
      </div>
      <LedgerDialog supplierId={openId} canManage={canManage} onClose={() => setOpenId(null)} onChanged={load} />
    </div>
  );
}
