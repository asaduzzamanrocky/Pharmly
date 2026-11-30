"use client";

import { useCallback, useEffect, useState } from "react";
import { Loader2 } from "lucide-react";
import { toast } from "sonner";
import { Button } from "@/components/ui/button";
import { Dialog, DialogContent, DialogDescription, DialogHeader, DialogTitle } from "@/components/ui/dialog";
import { SearchBox, selectClass, thClass } from "@/components/ui/data-table-parts";
import { useAuth } from "@/components/providers/AuthProvider";
import { api } from "@/lib/api";
import { describeError } from "@/lib/useResource";
import { cn, formatCurrency, formatDhakaTime } from "@/lib/utils";
import { useLang } from "@/lib/i18n";

interface DueRow {
  customer_id: number;
  name: string;
  phone: string;
  charged: string;
  paid: string;
  credits: string;
  balance: string;
}

interface Ledger {
  customer: { id: number; name: string; phone: string };
  balance: string;
  entries: { id: number; at: string; type: "charge" | "payment" | "credit"; amount: string; method: string | null; reference: string | null; note: string | null; invoice_no: string | null; balance: string }[];
}

const TYPE_LABEL = { charge: "Sold on account", payment: "Payment", credit: "Goods returned" } as const;

function LedgerDialog({ customerId, onClose, onChanged }: { customerId: number | null; onClose: () => void; onChanged: () => void }) {
  const [ledger, setLedger] = useState<Ledger | null>(null);
  const [amount, setAmount] = useState("");
  const [method, setMethod] = useState("cash");
  const [reference, setReference] = useState("");
  const [note, setNote] = useState("");
  const [saving, setSaving] = useState(false);
  const [error, setError] = useState<string | null>(null);

  const load = useCallback((id: number) => api.get<Ledger>(`/api/customers/${id}/dues`).then(setLedger).catch((e) => toast.error(describeError(e).message)), []);

  useEffect(() => {
    const t = setTimeout(() => {
      setLedger(null);
      setAmount("");
      setReference("");
      setNote("");
      setError(null);
      if (customerId !== null) load(customerId);
    }, 0);
    return () => clearTimeout(t);
  }, [customerId, load]);

  const pay = async () => {
    if (!ledger) return;
    setSaving(true);
    setError(null);
    try {
      await api.post(`/api/customers/${ledger.customer.id}/due-payments`, { amount: Number(amount), method, reference: reference || null, note: note || null });
      toast.success("Payment recorded");
      setAmount("");
      setReference("");
      setNote("");
      await load(ledger.customer.id);
      onChanged();
    } catch (e) {
      setError(describeError(e).message);
    } finally {
      setSaving(false);
    }
  };

  const owed = ledger ? Number(ledger.balance) : 0;

  return (
    <Dialog open={customerId !== null} onOpenChange={(o) => !o && !saving && onClose()}>
      <DialogContent className="max-w-3xl max-h-[90vh] overflow-y-auto">
        <DialogHeader>
          <DialogTitle>{ledger ? `${ledger.customer.name} · ${ledger.customer.phone}` : "Customer"}</DialogTitle>
          <DialogDescription>{ledger ? (owed >= 0 ? `Owes ${formatCurrency(owed)}` : `The shop owes the customer ${formatCurrency(-owed)} (goods returned after part payment)`) : "Loading..."}</DialogDescription>
        </DialogHeader>
        {!ledger ? (
          <div className="py-8 flex justify-center"><Loader2 className="h-5 w-5 animate-spin text-muted-foreground" /></div>
        ) : (
          <div className="space-y-4 text-sm">
            {owed > 0 && (
              <div className="rounded-lg border border-border p-3 space-y-2">
                <p className="font-semibold">Take a payment</p>
                <div className="grid sm:grid-cols-3 gap-2">
                  <input type="number" min={0} step="0.01" className={selectClass} placeholder="Amount" value={amount} onChange={(e) => setAmount(e.target.value)} aria-label="Amount" />
                  <select className={selectClass} value={method} onChange={(e) => setMethod(e.target.value)} aria-label="Method">
                    <option value="cash">Cash</option>
                    <option value="card">Card</option>
                    <option value="bkash">bKash</option>
                    <option value="nagad">Nagad</option>
                  </select>
                  {method !== "cash" && <input className={selectClass} placeholder="Transaction ID" value={reference} onChange={(e) => setReference(e.target.value)} aria-label="Reference" />}
                </div>
                <input className={cn(selectClass, "w-full")} placeholder="Note (optional)" value={note} onChange={(e) => setNote(e.target.value)} maxLength={255} />
                {method === "cash" && <p className="text-[11px] text-muted-foreground">Cash goes into your open cash register shift.</p>}
                {error && <p role="alert" className="text-destructive">{error}</p>}
                <Button disabled={saving || !(Number(amount) > 0) || (method !== "cash" && !reference.trim())} onClick={pay}>{saving && <Loader2 className="h-4 w-4 mr-2 animate-spin" />}Record payment</Button>
              </div>
            )}
            <table className="w-full">
              <thead><tr className="text-xs text-muted-foreground text-left"><th className="py-1">When</th><th>What</th><th className="text-right">Amount</th><th className="text-right">Balance</th></tr></thead>
              <tbody className="divide-y divide-border">
                {ledger.entries.length === 0 && <tr><td colSpan={4} className="py-4 text-muted-foreground">No activity yet.</td></tr>}
                {[...ledger.entries].reverse().map((e) => (
                  <tr key={e.id}>
                    <td className="py-2">{formatDhakaTime(e.at)}</td>
                    <td>
                      {TYPE_LABEL[e.type]} {e.invoice_no && <span className="font-mono text-xs">{e.invoice_no}</span>}
                      {e.method && <span className="text-[11px] text-muted-foreground"> · {e.method}{e.reference ? ` ${e.reference}` : ""}</span>}
                      {e.note && e.note !== e.invoice_no && <p className="text-[11px] text-muted-foreground">{e.note}</p>}
                    </td>
                    <td className={cn("text-right", e.type !== "charge" && "text-success")}>{e.type === "charge" ? "" : "-"}{formatCurrency(e.amount)}</td>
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

export default function CustomerDuesPage() {
  const { t } = useLang();
  const { hasRole } = useAuth();
  const allowed = hasRole("Admin", "Manager", "Pharmacist", "Cashier");
  const [rows, setRows] = useState<DueRow[] | null>(null);
  const [totalOwed, setTotalOwed] = useState("0.00");
  const [error, setError] = useState<string | null>(null);
  const [search, setSearch] = useState("");
  const [openId, setOpenId] = useState<number | null>(null);

  const load = useCallback((q: string) => {
    api
      .get<{ total_owed: string; data: DueRow[] }>("/api/customer-dues", { search: q })
      .then((r) => {
        setRows(r.data);
        setTotalOwed(r.total_owed);
        setError(null);
      })
      .catch((e) => setError(describeError(e).message));
  }, []);

  useEffect(() => {
    const t = setTimeout(() => load(search.trim()), 300);
    return () => clearTimeout(t);
  }, [search, load]);

  if (!allowed) return <p className="text-muted-foreground">You cannot see customer dues.</p>;

  return (
    <div className="space-y-6">
      <div>
        <h1 className="text-2xl font-bold text-foreground">Customer Dues (Baki Khata)</h1>
        <p className="text-muted-foreground mt-1">Customers who bought on account. Sell on account from the POS by choosing a customer and the &quot;Due&quot; payment.</p>
      </div>
      <div className="bg-card rounded-xl border border-border p-4 space-y-3">
        <p className="text-sm text-muted-foreground">Total owed to the shop</p>
        <p className="text-2xl font-bold">{formatCurrency(totalOwed)}</p>
        <SearchBox value={search} onChange={setSearch} placeholder="Search customer name or phone..." />
      </div>
      <div className="bg-card rounded-xl border border-border overflow-hidden">
        <div className="overflow-x-auto">
          <table className="w-full">
            <thead>
              <tr className="border-b border-border">
                <th className={cn(thClass, "text-left")}>Customer</th>
                <th className={cn(thClass, "text-right hidden md:table-cell")}>On account</th>
                <th className={cn(thClass, "text-right hidden md:table-cell")}>{t("Paid")}</th>
                <th className={cn(thClass, "text-right")}>Owes</th>
              </tr>
            </thead>
            <tbody className="divide-y divide-border">
              {error && <tr><td colSpan={4} className="px-5 py-6 text-destructive">{error}</td></tr>}
              {!error && rows === null && <tr><td colSpan={4} className="px-5 py-6 text-muted-foreground">Loading...</td></tr>}
              {rows?.length === 0 && <tr><td colSpan={4} className="px-5 py-6 text-muted-foreground">No customer owes anything.</td></tr>}
              {rows?.map((r) => (
                <tr key={r.customer_id} className="hover:bg-muted/30 cursor-pointer" onClick={() => setOpenId(r.customer_id)}>
                  <td className="px-5 py-3.5 text-sm"><span className="font-medium">{r.name}</span><p className="text-[11px] text-muted-foreground">{r.phone}</p></td>
                  <td className="px-5 py-3.5 text-sm text-right hidden md:table-cell">{formatCurrency(r.charged)}</td>
                  <td className="px-5 py-3.5 text-sm text-right hidden md:table-cell">{formatCurrency(Number(r.paid) + Number(r.credits))}</td>
                  <td className="px-5 py-3.5 text-sm text-right font-semibold text-destructive">{formatCurrency(r.balance)}</td>
                </tr>
              ))}
            </tbody>
          </table>
        </div>
      </div>
      <LedgerDialog customerId={openId} onClose={() => setOpenId(null)} onChanged={() => load(search.trim())} />
    </div>
  );
}
