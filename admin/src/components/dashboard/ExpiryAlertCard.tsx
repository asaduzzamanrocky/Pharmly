"use client";

import { useEffect, useState } from "react";
import Link from "next/link";
import { AlertTriangle, Clock } from "lucide-react";
import { api, type Paginated } from "@/lib/api";
import { breakdown, expiryStatus, medicineLabel, type BatchRow, type ExpirySummary } from "@/lib/stock";
import { cn, formatDate } from "@/lib/utils";

/** Real expiry alerts: counts per window and the batches that need attention first. */
export default function ExpiryAlertCard() {
  const [summary, setSummary] = useState<ExpirySummary | null>(null);
  const [alerts, setAlerts] = useState<BatchRow[]>([]);
  const [failed, setFailed] = useState(false);

  useEffect(() => {
    let current = true;
    (async () => {
      try {
        const [s, expired, soon] = await Promise.all([
          api.get<ExpirySummary>("/api/expiry/summary"),
          api.get<Paginated<BatchRow>>("/api/expiry", { window: "expired", per_page: 3 }),
          api.get<Paginated<BatchRow>>("/api/expiry", { window: "90", per_page: 5 }),
        ]);
        if (!current) return;
        setSummary(s);
        setAlerts([...expired.data, ...soon.data].slice(0, 6));
      } catch {
        if (current) setFailed(true);
      }
    })();
    return () => {
      current = false;
    };
  }, []);

  const chips = summary
    ? [
        { label: "Expired", n: summary.expired.batches, color: "bg-destructive/10 text-destructive" },
        { label: "≤ 7 days", n: summary.within_7.batches, color: "bg-destructive/10 text-destructive" },
        { label: "≤ 30 days", n: summary.within_30.batches, color: "bg-warning/10 text-warning" },
        { label: "≤ 90 days", n: summary.within_90.batches, color: "bg-info/10 text-info" },
      ]
    : [];

  return (
    <div className="bg-card rounded-xl border border-border overflow-hidden">
      <div className="px-5 py-4 border-b border-border">
        <div className="flex items-center justify-between gap-2">
          <div className="flex items-center gap-2">
            <AlertTriangle className="h-4 w-4 text-warning" />
            <h3 className="font-semibold text-foreground">Expiry Alerts</h3>
          </div>
          <Link href="/inventory/expiry" className="text-xs font-semibold text-accent hover:underline">
            View all
          </Link>
        </div>
        <p className="text-sm text-muted-foreground mt-0.5">Batches with stock that are expired or approaching expiry</p>
        {chips.length > 0 && (
          <div className="flex flex-wrap gap-2 mt-3">
            {chips.map((c) => (
              <span key={c.label} className={cn("inline-flex items-center gap-1.5 px-2.5 py-1 rounded-full text-xs font-medium", c.color)}>
                {c.label}
                <b className="text-sm">{c.n}</b>
              </span>
            ))}
          </div>
        )}
      </div>

      <div className="divide-y divide-border max-h-80 overflow-y-auto scrollbar-thin">
        {failed && <p className="px-5 py-6 text-sm text-destructive">Could not load expiry alerts.</p>}
        {!failed && summary && alerts.length === 0 && (
          <p className="px-5 py-6 text-sm text-muted-foreground">Nothing is expired or expiring in the next 90 days.</p>
        )}
        {alerts.map((b) => {
          const st = expiryStatus(b.days_to_expiry);
          return (
            <div key={b.id} className="flex items-center gap-4 px-5 py-3.5 hover:bg-muted/30 transition-colors">
              <div className="w-10 h-10 rounded-lg bg-warning/10 flex items-center justify-center shrink-0">
                <Clock className="h-5 w-5 text-warning" />
              </div>
              <div className="flex-1 min-w-0">
                <p className="text-sm font-medium text-foreground truncate">{medicineLabel(b.medicine)}</p>
                <p className="text-xs text-muted-foreground truncate">
                  Batch {b.batch_no} &middot; {breakdown(b.qty_available, b.medicine)}
                </p>
              </div>
              <div className="text-right shrink-0">
                <span className={cn("inline-flex items-center px-2 py-0.5 rounded text-xs font-medium", st.color)}>{st.label}</span>
                <p className="text-xs text-muted-foreground mt-1">{formatDate(b.expiry_date)}</p>
              </div>
            </div>
          );
        })}
      </div>
    </div>
  );
}
