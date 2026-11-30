"use client";

import { useEffect, useState } from "react";
import { Download, Loader2 } from "lucide-react";
import { useAuth } from "@/components/providers/AuthProvider";
import { selectClass, thClass } from "@/components/ui/data-table-parts";
import { api } from "@/lib/api";
import { today } from "@/lib/purchasing";
import { describeError } from "@/lib/useResource";
import { cn, formatCurrency } from "@/lib/utils";
import { useLang } from "@/lib/i18n";

interface Column {
  key: string;
  label: string;
  type: "text" | "money" | "int" | "date";
}

interface Report {
  title: string;
  subtitle: string;
  columns: Column[];
  rows: Record<string, string | number | null>[];
  totals: Record<string, string | number | null> | null;
  notes: string[];
}

type Filters = { from: string; to: string; group_by: string; days: string };

/**
 * One report: filters, the table and the Excel / PDF downloads. The pages under /reports only say
 * which report to show and which filters it has.
 */
export default function ReportView({
  report,
  title,
  intro,
  dates = false,
  groupBy = false,
  days = false,
  roles = ["Admin", "Manager"],
}: {
  report: string;
  title: string;
  intro: string;
  dates?: boolean;
  groupBy?: boolean;
  days?: boolean;
  roles?: string[];
}) {
  const { t } = useLang();
  const { hasRole } = useAuth();
  const allowed = hasRole(...roles);
  const [filters, setFilters] = useState<Filters>(() => ({ from: today().slice(0, 8) + "01", to: today(), group_by: "day", days: "90" }));
  const [data, setData] = useState<Report | null>(null);
  const [loading, setLoading] = useState(true);
  const [error, setError] = useState<string | null>(null);

  const query = (format?: string) => {
    const q = new URLSearchParams();
    if (dates) {
      q.set("from", filters.from);
      q.set("to", filters.to);
    }
    if (groupBy) q.set("group_by", filters.group_by);
    if (days) q.set("days", filters.days);
    if (format) q.set("format", format);
    return q.toString();
  };

  useEffect(() => {
    if (!allowed) return;
    let current = true;
    const t = setTimeout(() => {
      setLoading(true);
      setError(null);
      api
        .get<Report>(`/api/reports/${report}?${query()}`)
        .then((r) => current && setData(r))
        .catch((e) => current && setError(describeError(e).message))
        .finally(() => current && setLoading(false));
    }, 0);
    return () => {
      current = false;
      clearTimeout(t);
    };
    // eslint-disable-next-line react-hooks/exhaustive-deps
  }, [report, allowed, filters.from, filters.to, filters.group_by, filters.days]);

  if (!allowed) return <p className="text-muted-foreground">You cannot open this report.</p>;

  const cell = (c: Column, v: string | number | null) => {
    if (v === null || v === undefined || v === "") return "";
    if (c.type === "money") return formatCurrency(v as string);
    if (c.type === "int") return Number(v).toLocaleString("en-US");
    return String(v);
  };
  const set = (patch: Partial<Filters>) => setFilters((f) => ({ ...f, ...patch }));

  return (
    <div className="space-y-6">
      <div>
        <h1 className="text-2xl font-bold text-foreground">{t(title)}</h1>
        <p className="text-muted-foreground mt-1">{intro}</p>
      </div>

      <div className="bg-card rounded-xl border border-border p-4 flex flex-col lg:flex-row gap-3 lg:items-end">
        {dates && (
          <>
            <label className="text-xs text-muted-foreground">From
              <input type="date" className={cn(selectClass, "block mt-1")} value={filters.from} max={filters.to} onChange={(e) => set({ from: e.target.value })} />
            </label>
            <label className="text-xs text-muted-foreground">To
              <input type="date" className={cn(selectClass, "block mt-1")} value={filters.to} min={filters.from} onChange={(e) => set({ to: e.target.value })} />
            </label>
          </>
        )}
        {groupBy && (
          <label className="text-xs text-muted-foreground">Group by
            <select className={cn(selectClass, "block mt-1")} value={filters.group_by} onChange={(e) => set({ group_by: e.target.value })}>
              <option value="day">Day</option>
              <option value="cashier">Cashier</option>
              <option value="method">Payment method</option>
              <option value="medicine">Medicine</option>
            </select>
          </label>
        )}
        {days && (
          <label className="text-xs text-muted-foreground">Expiring within
            <select className={cn(selectClass, "block mt-1")} value={filters.days} onChange={(e) => set({ days: e.target.value })}>
              <option value="0">Already expired</option>
              <option value="30">30 days</option>
              <option value="60">60 days</option>
              <option value="90">90 days</option>
              <option value="180">180 days</option>
            </select>
          </label>
        )}
        <div className="flex gap-2 lg:ml-auto">
          <a href={`/api/reports/${report}?${query("xlsx")}`} className="inline-flex items-center gap-1.5 rounded-md border border-border px-3 py-2 text-sm hover:bg-muted"><Download className="h-4 w-4" />Excel</a>
          <a href={`/api/reports/${report}?${query("pdf")}`} className="inline-flex items-center gap-1.5 rounded-md border border-border px-3 py-2 text-sm hover:bg-muted"><Download className="h-4 w-4" />PDF</a>
        </div>
      </div>

      {error && <p role="alert" className="text-destructive">{error}</p>}
      {loading && !data && <div className="py-8 flex justify-center"><Loader2 className="h-5 w-5 animate-spin text-muted-foreground" /></div>}

      {data && (
        <div className={cn("bg-card rounded-xl border border-border overflow-hidden", loading && "opacity-60")}>
          <div className="px-5 py-3 border-b border-border text-sm text-muted-foreground">{data.subtitle}</div>
          <div className="overflow-x-auto">
            <table className="w-full">
              <thead>
                <tr className="border-b border-border">
                  {data.columns.map((c) => <th key={c.key} className={cn(thClass, c.type === "money" || c.type === "int" ? "text-right" : "text-left")}>{c.label}</th>)}
                </tr>
              </thead>
              <tbody className="divide-y divide-border">
                {data.rows.length === 0 && <tr><td colSpan={data.columns.length} className="px-5 py-6 text-muted-foreground">Nothing to show for this selection.</td></tr>}
                {data.rows.map((r, i) => {
                  const strong = r.kind === "subtotal" || r.kind === "total";
                  return (
                    <tr key={i} className={cn(strong && "bg-muted/40 font-semibold", r.kind === "info" && "text-muted-foreground italic")}>
                      {data.columns.map((c) => <td key={c.key} className={cn("px-5 py-2.5 text-sm", c.type === "money" || c.type === "int" ? "text-right" : "text-left")}>{cell(c, r[c.key])}</td>)}
                    </tr>
                  );
                })}
                {data.totals && (
                  <tr className="bg-muted/40 font-semibold">
                    {data.columns.map((c) => <td key={c.key} className={cn("px-5 py-2.5 text-sm", c.type === "money" || c.type === "int" ? "text-right" : "text-left")}>{cell(c, data.totals![c.key] ?? null)}</td>)}
                  </tr>
                )}
              </tbody>
            </table>
          </div>
          {data.notes.length > 0 && <ul className="px-5 py-3 border-t border-border text-xs text-muted-foreground space-y-1 list-disc list-inside">{data.notes.map((n) => <li key={n}>{n}</li>)}</ul>}
        </div>
      )}
    </div>
  );
}
