"use client";

import { useCallback, useEffect, useState } from "react";
import Link from "next/link";
import { Loader2, Lock, Wallet } from "lucide-react";
import { toast } from "sonner";
import { Button } from "@/components/ui/button";
import { Input } from "@/components/ui/input";
import { Label } from "@/components/ui/label";
import { FieldError } from "@/components/ui/data-table-parts";
import CloseShiftDialog from "@/components/finance/CloseShiftDialog";
import ShiftFigures from "@/components/finance/ShiftFigures";
import { currentShift, differenceTone, openShift, type Shift } from "@/lib/shifts";
import { describeError } from "@/lib/useResource";
import { cn, formatCurrency, formatDhakaTime } from "@/lib/utils";

import { useLang } from "@/lib/i18n";
export default function CashRegisterPage() {
  const { t } = useLang();
  const [shift, setShift] = useState<Shift | null | undefined>(undefined);   // undefined = loading
  const [lastClosed, setLastClosed] = useState<Shift | null>(null);
  const [closing, setClosing] = useState(false);

  const [opening, setOpening] = useState("");
  const [saving, setSaving] = useState(false);
  const [error, setError] = useState<string | undefined>();

  const load = useCallback(async () => {
    try {
      setShift(await currentShift());
    } catch (e) {
      toast.error(describeError(e).message);
      setShift(null);
    }
  }, []);

  useEffect(() => {
    const t = setTimeout(load, 0);
    return () => clearTimeout(t);
  }, [load]);

  const open = async (e: React.FormEvent) => {
    e.preventDefault();
    setSaving(true);
    setError(undefined);
    try {
      const created = await openShift(Number(opening));
      setShift(created);
      setLastClosed(null);
      setOpening("");
      toast.success(t("Shift opened. You can sell now."));
    } catch (err) {
      const { message, fields } = describeError(err);
      setError(fields.opening_cash ?? fields.shift ?? message);
    } finally {
      setSaving(false);
    }
  };

  const cards = shift
    ? [
        { label: "Opening cash", value: shift.opening_cash },
        { label: "Cash sales", value: shift.methods.cash.sales },
        { label: "Cash refunds", value: shift.methods.cash.refunds },
        { label: "Expected cash", value: shift.expected_cash, strong: true },
      ]
    : [];

  return (
    <div className="space-y-6 max-w-4xl">
      <div className="flex flex-col sm:flex-row sm:items-center sm:justify-between gap-4">
        <div>
          <h1 className="text-2xl font-bold text-foreground">{t("Cash Register")}</h1>
          <p className="text-muted-foreground mt-1">{t("Open a shift with your opening cash, sell, then count the drawer and close it.")}</p>
        </div>
        <Link href="/finance/shifts" className="text-sm font-semibold text-accent hover:underline">{t("Shift history")}</Link>
      </div>

      {shift === undefined && <div className="flex justify-center py-16"><Loader2 className="h-5 w-5 animate-spin text-muted-foreground" /></div>}

      {/* No open shift */}
      {shift === null && (
        <div className="space-y-5">
          {lastClosed && (
            <div className="rounded-xl border border-border bg-card p-5 space-y-3">
              <h2 className="font-semibold">{t("Last shift closed")}</h2>
              <div className="grid grid-cols-3 gap-3 text-center">
                <div><p className="text-xs text-muted-foreground">{t("Expected")}</p><p className="font-bold">{formatCurrency(lastClosed.expected_cash)}</p></div>
                <div><p className="text-xs text-muted-foreground">{t("Counted")}</p><p className="font-bold">{formatCurrency(lastClosed.counted_cash ?? 0)}</p></div>
                <div>
                  <p className="text-xs text-muted-foreground">{differenceTone(lastClosed.difference).label}</p>
                  <p className={cn("font-bold", differenceTone(lastClosed.difference).color)}>{formatCurrency(Math.abs(Number(lastClosed.difference ?? 0)))}</p>
                </div>
              </div>
              <ShiftFigures shift={lastClosed} />
            </div>
          )}

          <form onSubmit={open} className="rounded-xl border border-border bg-card p-6 space-y-4 max-w-md">
            <div className="flex items-center gap-3">
              <div className="w-10 h-10 rounded-xl bg-accent/10 flex items-center justify-center"><Wallet className="h-5 w-5 text-accent" /></div>
              <div>
                <h2 className="font-semibold">{t("No open shift")}</h2>
                <p className="text-sm text-muted-foreground">{t("The POS cannot sell until you open one.")}</p>
              </div>
            </div>
            <div>
              <Label htmlFor="opening">{t("Opening cash in the drawer (৳)")}</Label>
              <Input id="opening" type="number" step="0.01" min="0" value={opening} onChange={(e) => setOpening(e.target.value)} placeholder="0.00" required />
              <FieldError message={error} />
            </div>
            <Button type="submit" disabled={saving || opening.trim() === ""}>
              {saving && <Loader2 className="h-4 w-4 mr-2 animate-spin" />}
              Open shift
            </Button>
          </form>
        </div>
      )}

      {/* Open shift */}
      {shift && (
        <>
          <div className="flex flex-col sm:flex-row sm:items-center sm:justify-between gap-3 rounded-xl border border-success/30 bg-success/5 p-4">
            <div>
              <p className="font-semibold text-success">{t("Shift open")}</p>
              <p className="text-sm text-muted-foreground">
                {shift.user?.name} &middot; since {formatDhakaTime(shift.opened_at)} &middot; {shift.sales_count} sale{shift.sales_count === 1 ? "" : "s"}, {formatCurrency(shift.sales_total)}
              </p>
            </div>
            <div className="flex gap-2">
              <Link href="/sales/pos"><Button variant="outline">{t("Go to POS")}</Button></Link>
              <Button variant="destructive" onClick={() => setClosing(true)}>
                <Lock className="h-4 w-4 mr-2" /> {t("Close shift")}
              </Button>
            </div>
          </div>

          <div className="grid grid-cols-2 lg:grid-cols-4 gap-3">
            {cards.map((c) => (
              <div key={c.label} className={cn("bg-card rounded-xl border border-border p-4", c.strong && "border-accent/40 bg-accent/5")}>
                <p className="text-xs font-medium text-muted-foreground">{c.label}</p>
                <p className="text-2xl font-bold text-foreground mt-1">{formatCurrency(c.value)}</p>
              </div>
            ))}
          </div>

          <div>
            <h2 className="text-sm font-semibold mb-2">{t("Takings by payment method")}</h2>
            <ShiftFigures shift={shift} />
            <p className="text-[11px] text-muted-foreground mt-2">
              {t("Cash is what the drawer received (cash handed over minus change). Card, bKash and Nagad are for matching against their statements.")}
            </p>
          </div>
        </>
      )}

      <CloseShiftDialog
        shift={closing ? (shift ?? null) : null}
        onClose={() => setClosing(false)}
        onClosed={(closed) => {
          setClosing(false);
          setLastClosed(closed);
          setShift(null);
        }}
      />
    </div>
  );
}
