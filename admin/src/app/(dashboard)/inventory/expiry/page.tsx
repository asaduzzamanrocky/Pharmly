"use client";

import { useCallback, useEffect, useState } from "react";
import { AlertTriangle, Ban, Clock, Eye, Trash2 } from "lucide-react";
import { Button } from "@/components/ui/button";
import ActionMenu from "@/components/ui/action-menu";
import { Dialog, DialogContent, DialogFooter, DialogHeader, DialogTitle } from "@/components/ui/dialog";
import { Pagination, SearchBox, TableState, thClass } from "@/components/ui/data-table-parts";
import WriteOffDialog from "@/components/stock/WriteOffDialog";
import { useAuth } from "@/components/providers/AuthProvider";
import { api } from "@/lib/api";
import { breakdown, expiryStatus, medicineLabel, type BatchRow, type ExpirySummary, type ExpiryWindowKey } from "@/lib/stock";
import { usePaginated } from "@/lib/useResource";
import { cn, formatCurrency, formatDate } from "@/lib/utils";

import { useLang } from "@/lib/i18n";
const TABS: { key: ExpiryWindowKey; window: string; label: string; icon: typeof Clock; color: string }[] = [
  { key: "expired", window: "expired", label: "Expired", icon: Ban, color: "text-destructive" },
  { key: "within_7", window: "7", label: "Within 7 days", icon: AlertTriangle, color: "text-destructive" },
  { key: "within_30", window: "30", label: "Within 30 days", icon: AlertTriangle, color: "text-warning" },
  { key: "within_60", window: "60", label: "Within 60 days", icon: Clock, color: "text-warning" },
  { key: "within_90", window: "90", label: "Within 90 days", icon: Clock, color: "text-info" },
];

export default function ExpiryPage() {
  const { t } = useLang();
  const { hasRole } = useAuth();
  const canWriteOff = hasRole("Admin", "Manager");

  const [tab, setTab] = useState<ExpiryWindowKey>("within_30");
  const active = TABS.find((t) => t.key === tab) ?? TABS[2];
  const list = usePaginated<BatchRow>("/api/expiry", 10, { window: active.window });

  const [summary, setSummary] = useState<ExpirySummary | null>(null);
  const loadSummary = useCallback(async () => {
    try {
      setSummary(await api.get<ExpirySummary>("/api/expiry/summary"));
    } catch {
      setSummary(null);
    }
  }, []);
  useEffect(() => {
    const t = setTimeout(loadSummary, 0);
    return () => clearTimeout(t);
  }, [loadSummary]);

  const [openMenu, setOpenMenu] = useState<string | null>(null);
  const [view, setView] = useState<BatchRow | null>(null);
  const [writeOff, setWriteOff] = useState<BatchRow | null>(null);

  const refresh = () => {
    list.reload();
    loadSummary();
  };

  return (
    <div className="space-y-6">
      <div>
        <h1 className="text-2xl font-bold text-foreground">{t("Expiry Management")}</h1>
        <p className="text-muted-foreground mt-1">
          {t("Batches with stock left that are expired or expiring soon. Expired stock is never sold at the POS.")}
        </p>
      </div>

      <div className="grid grid-cols-2 sm:grid-cols-3 lg:grid-cols-5 gap-3">
        {TABS.map((t) => {
          const bucket = summary?.[t.key];
          return (
            <button
              key={t.key}
              onClick={() => {
                setTab(t.key);
                list.setPage(1);
              }}
              className={cn(
                "p-4 rounded-xl border transition-all text-left",
                tab === t.key ? "bg-primary/5 border-primary/20 shadow-sm" : "bg-card border-border hover:border-primary/10",
              )}
            >
              <div className="flex items-center gap-2 mb-1">
                <t.icon className={cn("h-4 w-4", t.color)} />
                <span className="text-xs font-medium text-muted-foreground">{t.label}</span>
              </div>
              <p className="text-2xl font-bold text-foreground">{bucket ? bucket.batches : "-"}</p>
              <p className="text-[11px] text-muted-foreground mt-0.5">{bucket ? `${formatCurrency(bucket.value)} at cost` : " "}</p>
            </button>
          );
        })}
      </div>

      <div className="bg-card rounded-xl border border-border p-4">
        <SearchBox value={list.search} onChange={list.setSearch} placeholder={t("Search by medicine name or batch number...")} />
      </div>

      <div className="bg-card rounded-xl border border-border overflow-hidden">
        <div className="overflow-x-auto">
          <table className="w-full">
            <thead>
              <tr className="border-b border-border">
                <th className={cn(thClass, "text-left")}>{t("Medicine")}</th>
                <th className={cn(thClass, "text-left hidden md:table-cell")}>{t("Batch")}</th>
                <th className={cn(thClass, "text-left")}>{t("Expiry date")}</th>
                <th className={cn(thClass, "text-left")}>{t("Quantity")}</th>
                <th className={cn(thClass, "text-center")}>{t("Status")}</th>
                <th className={cn(thClass, "text-right")}>{t("Action")}</th>
              </tr>
            </thead>
            <tbody className={cn("divide-y divide-border", list.loading && list.items.length > 0 && "opacity-60")}>
              <TableState
                colSpan={6}
                loading={list.loading}
                error={list.error}
                empty={list.items.length === 0}
                emptyText={list.search ? "No batches match your search." : `Nothing ${tab === "expired" ? "has expired" : "expires " + active.label.toLowerCase()}.`}
                onRetry={list.reload}
              />
              {!list.error &&
                list.items.map((b) => {
                  const st = expiryStatus(b.days_to_expiry);
                  return (
                    <tr key={b.id} className={cn("hover:bg-muted/30 transition-colors", st.tone === "danger" && "bg-destructive/5")}>
                      <td className="px-5 py-3.5">
                        <p className="text-sm font-medium text-foreground">{medicineLabel(b.medicine)}</p>
                        <p className="text-xs text-muted-foreground">{b.medicine.generic_name ?? b.medicine.dosage_form}</p>
                      </td>
                      <td className="px-5 py-3.5 text-sm font-mono hidden md:table-cell">{b.batch_no}</td>
                      <td className={cn("px-5 py-3.5 text-sm", st.tone === "danger" && "text-destructive font-semibold")}>{formatDate(b.expiry_date)}</td>
                      <td className="px-5 py-3.5">
                        <p className="text-sm font-medium">{breakdown(b.qty_available, b.medicine)}</p>
                        <p className="text-[11px] text-muted-foreground">{t("{qty_available} in total", { qty_available: b.qty_available })}</p>
                      </td>
                      <td className="px-5 py-3.5 text-center">
                        <span className={cn("inline-flex items-center px-2.5 py-0.5 rounded-full text-xs font-medium", st.color)}>{st.label}</span>
                      </td>
                      <td className="px-5 py-3.5 text-right">
                        <ActionMenu
                          activeMenu={openMenu}
                          menuId={String(b.id)}
                          setActiveMenu={setOpenMenu}
                          items={[
                            { label: "View Details", icon: Eye, onClick: () => setView(b) },
                            ...(canWriteOff && b.status === "expired"
                              ? [{ label: "Write off", icon: Trash2, onClick: () => setWriteOff(b), destructive: true }]
                              : []),
                          ]}
                        />
                      </td>
                    </tr>
                  );
                })}
            </tbody>
          </table>
        </div>
        <Pagination meta={list.meta} label={t("batches")} onPage={list.setPage} />
      </div>

      {/* Details */}
      <Dialog open={!!view} onOpenChange={(open) => !open && setView(null)}>
        <DialogContent className="max-w-lg">
          <DialogHeader>
            <DialogTitle>{t("Expiry Details")}</DialogTitle>
          </DialogHeader>
          {view && (() => {
            const st = expiryStatus(view.days_to_expiry);
            const value = Number(view.purchase_price) * view.qty_available;
            return (
              <div className="space-y-4">
                <div
                  className={cn(
                    "flex items-center gap-3 p-4 rounded-xl border",
                    st.tone === "danger" ? "bg-destructive/10 border-destructive/20" : st.tone === "warning" ? "bg-warning/10 border-warning/20" : "bg-info/10 border-info/20",
                  )}
                >
                  {st.tone === "danger" ? <Ban className="h-6 w-6 text-destructive" /> : <Clock className="h-6 w-6 text-warning" />}
                  <div>
                    <p className="text-lg font-bold">{st.label}</p>
                    <p className="text-sm text-muted-foreground">Last valid day: {formatDate(view.expiry_date)}</p>
                  </div>
                </div>
                <div className="bg-muted/30 rounded-xl p-4 space-y-2">
                  <h3 className="font-semibold text-lg">{medicineLabel(view.medicine)}</h3>
                  <dl className="grid grid-cols-2 gap-3 text-sm">
                    <div><dt className="text-xs text-muted-foreground">{t("Batch number")}</dt><dd className="font-mono">{view.batch_no}</dd></div>
                    <div><dt className="text-xs text-muted-foreground">{t("Manufactured")}</dt><dd>{view.mfg_date ? formatDate(view.mfg_date) : "-"}</dd></div>
                    <div className="col-span-2"><dt className="text-xs text-muted-foreground">{t("Quantity left")}</dt><dd>{breakdown(view.qty_available, view.medicine)} ({view.qty_available} in total)</dd></div>
                  </dl>
                </div>
                <div className="grid grid-cols-2 gap-3 text-center">
                  <div className="bg-card rounded-lg border border-border p-3">
                    <p className="text-xs text-muted-foreground">{t("Cost per unit")}</p>
                    <p className="text-sm font-semibold mt-0.5">{formatCurrency(view.purchase_price)}</p>
                  </div>
                  <div className="bg-card rounded-lg border border-border p-3">
                    <p className="text-xs text-muted-foreground">{t("Stock value at cost")}</p>
                    <p className="text-sm font-semibold mt-0.5">{formatCurrency(value)}</p>
                  </div>
                </div>
              </div>
            );
          })()}
          <DialogFooter>
            <Button variant="outline" onClick={() => setView(null)}>{t("Close")}</Button>
            {view && canWriteOff && view.status === "expired" && (
              <Button variant="destructive" onClick={() => { setWriteOff(view); setView(null); }}>{t("Write off")}</Button>
            )}
          </DialogFooter>
        </DialogContent>
      </Dialog>

      <WriteOffDialog batch={writeOff} onClose={() => setWriteOff(null)} onDone={refresh} />
    </div>
  );
}
