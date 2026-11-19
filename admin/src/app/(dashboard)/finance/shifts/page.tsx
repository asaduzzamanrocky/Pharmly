"use client";

import { useState } from "react";
import { Dialog, DialogContent, DialogDescription, DialogHeader, DialogTitle } from "@/components/ui/dialog";
import { Pagination, TableState, selectClass, thClass } from "@/components/ui/data-table-parts";
import ShiftFigures from "@/components/finance/ShiftFigures";
import { useAuth } from "@/components/providers/AuthProvider";
import { differenceTone, type Shift } from "@/lib/shifts";
import { usePaginated } from "@/lib/useResource";
import { cn, formatCurrency, formatDhakaTime } from "@/lib/utils";

import { useLang } from "@/lib/i18n";
export default function ShiftHistoryPage() {
  const { t } = useLang();
  const { hasRole } = useAuth();
  const sees = hasRole("Admin", "Manager");

  const [status, setStatus] = useState("");
  const [from, setFrom] = useState("");
  const [to, setTo] = useState("");
  const list = usePaginated<Shift>("/api/shifts", 10, { status, from, to });
  const [view, setView] = useState<Shift | null>(null);

  const setDate = (key: "from" | "to", value: string) => {
    if (key === "from") setFrom(value);
    else setTo(value);
    list.setPage(1);
  };

  return (
    <div className="space-y-6">
      <div>
        <h1 className="text-2xl font-bold text-foreground">{t("Shift History")}</h1>
        <p className="text-muted-foreground mt-1">
          {sees ? "Every cashier's shifts" : "Your shifts"}: what the system expected in the drawer, what was counted, and the difference
        </p>
      </div>

      <div className="bg-card rounded-xl border border-border p-4 flex flex-wrap gap-3 items-end">
        <label className="text-xs text-muted-foreground">
          {t("Status")}
          <select value={status} onChange={(e) => { setStatus(e.target.value); list.setPage(1); }} className={cn(selectClass, "block mt-1 w-36 text-foreground")}>
            <option value="">{t("All")}</option>
            <option value="open">{t("Open")}</option>
            <option value="closed">{t("Closed")}</option>
          </select>
        </label>
        <label className="text-xs text-muted-foreground">
          {t("Opened from")}
          <input type="date" value={from} max={to || undefined} onChange={(e) => setDate("from", e.target.value)} className="block mt-1 px-3 py-2 rounded-lg border border-border bg-background text-sm text-foreground" />
        </label>
        <label className="text-xs text-muted-foreground">
          to
          <input type="date" value={to} min={from || undefined} onChange={(e) => setDate("to", e.target.value)} className="block mt-1 px-3 py-2 rounded-lg border border-border bg-background text-sm text-foreground" />
        </label>
      </div>

      <div className="bg-card rounded-xl border border-border overflow-hidden">
        <div className="overflow-x-auto">
          <table className="w-full">
            <thead>
              <tr className="border-b border-border">
                <th className={cn(thClass, "text-left")}>{t("Cashier")}</th>
                <th className={cn(thClass, "text-left")}>{t("Opened")}</th>
                <th className={cn(thClass, "text-left hidden md:table-cell")}>{t("Closed")}</th>
                <th className={cn(thClass, "text-right hidden lg:table-cell")}>{t("Opening")}</th>
                <th className={cn(thClass, "text-right")}>{t("Expected")}</th>
                <th className={cn(thClass, "text-right hidden md:table-cell")}>{t("Counted")}</th>
                <th className={cn(thClass, "text-right")}>{t("Difference")}</th>
              </tr>
            </thead>
            <tbody className={cn("divide-y divide-border", list.loading && list.items.length > 0 && "opacity-60")}>
              <TableState
                colSpan={7}
                loading={list.loading}
                error={list.error}
                empty={list.items.length === 0}
                emptyText="No shifts yet."
                onRetry={list.reload}
              />
              {!list.error &&
                list.items.map((s) => {
                  const tone = differenceTone(s.difference);
                  return (
                    <tr key={s.id} className="hover:bg-muted/30 transition-colors cursor-pointer" onClick={() => setView(s)}>
                      <td className="px-5 py-3.5 text-sm font-medium">{s.user?.name ?? "-"}</td>
                      <td className="px-5 py-3.5 text-sm">{formatDhakaTime(s.opened_at)}</td>
                      <td className="px-5 py-3.5 text-sm hidden md:table-cell">
                        {s.closed_at ? formatDhakaTime(s.closed_at) : <span className="text-success font-medium">{t("Open")}</span>}
                      </td>
                      <td className="px-5 py-3.5 text-sm text-right hidden lg:table-cell">{formatCurrency(s.opening_cash)}</td>
                      <td className="px-5 py-3.5 text-sm text-right">{formatCurrency(s.expected_cash)}</td>
                      <td className="px-5 py-3.5 text-sm text-right hidden md:table-cell">{s.counted_cash !== null ? formatCurrency(s.counted_cash) : "-"}</td>
                      <td className={cn("px-5 py-3.5 text-sm text-right font-semibold", tone.color)}>
                        {s.difference === null ? "-" : Number(s.difference) === 0 ? "0.00" : `${Number(s.difference) < 0 ? "-" : "+"}${formatCurrency(Math.abs(Number(s.difference)))}`}
                      </td>
                    </tr>
                  );
                })}
            </tbody>
          </table>
        </div>
        <Pagination meta={list.meta} label={t("shifts")} onPage={list.setPage} />
      </div>

      <Dialog open={!!view} onOpenChange={(open) => !open && setView(null)}>
        <DialogContent className="max-w-xl">
          <DialogHeader>
            <DialogTitle>{t("Shift of {name}", { name: view?.user?.name })}</DialogTitle>
            <DialogDescription>
              {view && `${formatDhakaTime(view.opened_at)}${view.closed_at ? ` to ${formatDhakaTime(view.closed_at)}` : " (still open)"} · ${view.sales_count} sale${view.sales_count === 1 ? "" : "s"}, ${formatCurrency(view.sales_total)}`}
            </DialogDescription>
          </DialogHeader>
          {view && (
            <div className="space-y-4">
              <div className="grid grid-cols-4 gap-2 text-center">
                {[
                  ["Opening", view.opening_cash],
                  ["Expected", view.expected_cash],
                  ["Counted", view.counted_cash],
                  ["Difference", view.difference],
                ].map(([label, value]) => (
                  <div key={label as string} className="rounded-lg border border-border p-2">
                    <p className="text-[11px] text-muted-foreground">{label}</p>
                    <p className="font-bold text-sm">{value === null ? "-" : formatCurrency(value as string)}</p>
                  </div>
                ))}
              </div>
              <ShiftFigures shift={view} />
              {view.notes && <p className="text-sm text-muted-foreground">{t("Note: {notes}", { notes: view.notes })}</p>}
            </div>
          )}
        </DialogContent>
      </Dialog>
    </div>
  );
}
