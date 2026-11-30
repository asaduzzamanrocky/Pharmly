"use client";

import { useState } from "react";
import { Pagination, SearchBox, TableState, thClass } from "@/components/ui/data-table-parts";
import { breakdown, medicineLabel, STOCK_STATUS, type StockRow, type StockSummary } from "@/lib/stock";
import { usePaginated } from "@/lib/useResource";
import { cn, formatCurrency, formatDate } from "@/lib/utils";
import { useLang } from "@/lib/i18n";

const TABS = [
  { key: "", label: "All" },
  { key: "in", label: "In stock" },
  { key: "low", label: "Low stock" },
  { key: "out", label: "Out of stock" },
] as const;

export default function StockPage() {
  const { t } = useLang();
  const [status, setStatus] = useState("");
  const list = usePaginated<StockRow>("/api/stock", 10, { status });
  const summary = list.meta?.summary as StockSummary | undefined;

  const cards = [
    { label: "Medicines", value: summary?.total, tone: "text-foreground" },
    { label: "In stock", value: summary?.in, tone: "text-success" },
    { label: "Low stock", value: summary?.low, tone: "text-warning" },
    { label: "Out of stock", value: summary?.out, tone: "text-destructive" },
  ];

  return (
    <div className="space-y-6">
      <div>
        <h1 className="text-2xl font-bold text-foreground">{t("Stock Levels")}</h1>
        <p className="text-muted-foreground mt-1">
          Current stock of every active medicine, worked out from its unexpired batches
        </p>
      </div>

      <div className="grid grid-cols-2 lg:grid-cols-5 gap-3">
        {cards.map((c) => (
          <div key={c.label} className="bg-card rounded-xl border border-border p-4">
            <p className="text-xs font-medium text-muted-foreground">{c.label}</p>
            <p className={cn("text-2xl font-bold mt-1", c.tone)}>{c.value ?? "-"}</p>
          </div>
        ))}
        <div className="bg-card rounded-xl border border-border p-4 col-span-2 lg:col-span-1">
          <p className="text-xs font-medium text-muted-foreground">Stock value (at cost)</p>
          <p className="text-2xl font-bold mt-1 text-foreground">{summary ? formatCurrency(summary.stock_value) : "-"}</p>
        </div>
      </div>

      <div className="bg-card rounded-xl border border-border p-4 space-y-3">
        <SearchBox value={list.search} onChange={list.setSearch} placeholder="Search by brand name, generic name or barcode..." />
        <div className="flex gap-1.5 overflow-x-auto">
          {TABS.map((t) => (
            <button
              key={t.key}
              onClick={() => {
                setStatus(t.key);
                list.setPage(1);
              }}
              className={cn(
                "px-3.5 py-1.5 text-xs font-semibold rounded-lg whitespace-nowrap border transition-colors",
                status === t.key ? "bg-accent text-accent-foreground border-accent" : "border-transparent text-muted-foreground hover:bg-muted",
              )}
            >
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
                <th className={cn(thClass, "text-left")}>Medicine</th>
                <th className={cn(thClass, "text-left")}>In stock</th>
                <th className={cn(thClass, "text-right hidden md:table-cell")}>Reorder at</th>
                <th className={cn(thClass, "text-left hidden lg:table-cell")}>Next expiry</th>
                <th className={cn(thClass, "text-left hidden lg:table-cell")}>Expired (not sellable)</th>
                <th className={cn(thClass, "text-right hidden md:table-cell")}>Value</th>
                <th className={cn(thClass, "text-center")}>Status</th>
              </tr>
            </thead>
            <tbody className={cn("divide-y divide-border", list.loading && list.items.length > 0 && "opacity-60")}>
              <TableState
                colSpan={7}
                loading={list.loading}
                error={list.error}
                empty={list.items.length === 0}
                emptyText={list.search || status ? "No medicines match your filters." : "No medicines yet."}
                onRetry={list.reload}
              />
              {!list.error &&
                list.items.map((s) => {
                  const st = STOCK_STATUS[s.status];
                  return (
                    <tr key={s.id} className="hover:bg-muted/30 transition-colors">
                      <td className="px-5 py-3.5">
                        <p className="text-sm font-medium text-foreground">{medicineLabel(s)}</p>
                        <p className="text-xs text-muted-foreground">{[s.dosage_form, s.generic_name, s.brand].filter(Boolean).join(" · ")}</p>
                      </td>
                      <td className="px-5 py-3.5">
                        <p className="text-sm font-medium">{breakdown(s.stock_qty, s)}</p>
                        <p className="text-[11px] text-muted-foreground">{s.stock_qty} in total</p>
                      </td>
                      <td className="px-5 py-3.5 text-sm text-right hidden md:table-cell">{s.reorder_level}</td>
                      <td className="px-5 py-3.5 text-sm hidden lg:table-cell">{s.next_expiry ? formatDate(s.next_expiry) : "-"}</td>
                      <td className="px-5 py-3.5 text-sm hidden lg:table-cell">
                        {s.expired_qty > 0 ? <span className="text-destructive font-medium">{breakdown(s.expired_qty, s)}</span> : "-"}
                      </td>
                      <td className="px-5 py-3.5 text-sm text-right hidden md:table-cell">{formatCurrency(s.stock_value)}</td>
                      <td className="px-5 py-3.5 text-center">
                        <span className={cn("inline-flex items-center px-2.5 py-0.5 rounded-full text-xs font-medium border", st.color)}>{st.label}</span>
                      </td>
                    </tr>
                  );
                })}
            </tbody>
          </table>
        </div>
        <Pagination meta={list.meta} label="medicines" onPage={list.setPage} />
      </div>
    </div>
  );
}
