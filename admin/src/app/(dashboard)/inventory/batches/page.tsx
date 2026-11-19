"use client";

import { useState } from "react";
import Link from "next/link";
import { PackagePlus, Trash2 } from "lucide-react";
import { Button } from "@/components/ui/button";
import ActionMenu from "@/components/ui/action-menu";
import { Pagination, SearchBox, TableState, selectClass, thClass } from "@/components/ui/data-table-parts";
import WriteOffDialog from "@/components/stock/WriteOffDialog";
import { useAuth } from "@/components/providers/AuthProvider";
import { BATCH_STATUS, breakdown, expiryStatus, medicineLabel, type BatchRow } from "@/lib/stock";
import { usePaginated } from "@/lib/useResource";
import { cn, formatCurrency, formatDate } from "@/lib/utils";

import { useLang } from "@/lib/i18n";
export default function BatchesPage() {
  const { t } = useLang();
  const { hasRole } = useAuth();
  const canWriteOff = hasRole("Admin", "Manager");
  const canReceive = hasRole("Admin", "Manager", "Pharmacist");

  const [status, setStatus] = useState("");
  const list = usePaginated<BatchRow>("/api/batches", 10, { status });
  const [openMenu, setOpenMenu] = useState<string | null>(null);
  const [writeOff, setWriteOff] = useState<BatchRow | null>(null);

  return (
    <div className="space-y-6">
      <div className="flex flex-col sm:flex-row sm:items-center sm:justify-between gap-4">
        <div>
          <h1 className="text-2xl font-bold text-foreground">{t("Batches")}</h1>
          <p className="text-muted-foreground mt-1">
            Track medicine batches and expiry dates ({list.meta?.total ?? 0} batches)
          </p>
        </div>
        {canReceive && (
          <Link href="/inventory/receive-stock">
            <Button>
              <PackagePlus className="h-4 w-4 mr-2" /> {t("Receive Stock")}
            </Button>
          </Link>
        )}
      </div>

      <div className="bg-card rounded-xl border border-border p-4">
        <div className="flex flex-col sm:flex-row gap-3">
          <SearchBox value={list.search} onChange={list.setSearch} placeholder={t("Search by medicine name or batch number...")} />
          <select
            aria-label={t("Batch status")}
            value={status}
            onChange={(e) => {
              setStatus(e.target.value);
              list.setPage(1);
            }}
            className={cn(selectClass, "sm:w-44")}
          >
            <option value="">{t("All status")}</option>
            <option value="active">{t("Active")}</option>
            <option value="expired">{t("Expired (stock left)")}</option>
            <option value="depleted">{t("Depleted")}</option>
          </select>
        </div>
      </div>

      <div className="bg-card rounded-xl border border-border overflow-hidden">
        <div className="overflow-x-auto">
          <table className="w-full">
            <thead>
              <tr className="border-b border-border">
                <th className={cn(thClass, "text-left")}>{t("Medicine")}</th>
                <th className={cn(thClass, "text-left")}>{t("Batch")}</th>
                <th className={cn(thClass, "text-left")}>{t("Expiry")}</th>
                <th className={cn(thClass, "text-left hidden lg:table-cell")}>{t("Received")}</th>
                <th className={cn(thClass, "text-left")}>{t("Remaining")}</th>
                <th className={cn(thClass, "text-right hidden md:table-cell")}>{t("Cost / unit")}</th>
                <th className={cn(thClass, "text-center")}>{t("Status")}</th>
                {canWriteOff && <th className={cn(thClass, "text-right")}>{t("Actions")}</th>}
              </tr>
            </thead>
            <tbody className={cn("divide-y divide-border", list.loading && list.items.length > 0 && "opacity-60")}>
              <TableState
                colSpan={canWriteOff ? 8 : 7}
                loading={list.loading}
                error={list.error}
                empty={list.items.length === 0}
                emptyText={list.search || status ? "No batches match your filters." : "No batches yet. Receive stock to create one."}
                onRetry={list.reload}
              />
              {!list.error &&
                list.items.map((b) => {
                  const st = BATCH_STATUS[b.status];
                  const exp = expiryStatus(b.days_to_expiry);
                  return (
                    <tr key={b.id} className="hover:bg-muted/30 transition-colors">
                      <td className="px-5 py-3.5">
                        <p className="text-sm font-medium text-foreground">{medicineLabel(b.medicine)}</p>
                        <p className="text-xs text-muted-foreground">{b.medicine.dosage_form}</p>
                      </td>
                      <td className="px-5 py-3.5 text-sm font-mono">{b.batch_no}</td>
                      <td className="px-5 py-3.5">
                        <p className="text-sm">{formatDate(b.expiry_date)}</p>
                        {b.status !== "depleted" && (
                          <span className={cn("inline-flex px-2 py-0.5 rounded text-[11px] font-medium mt-0.5", exp.color)}>{exp.label}</span>
                        )}
                      </td>
                      <td className="px-5 py-3.5 text-sm text-muted-foreground hidden lg:table-cell">{breakdown(b.qty_received, b.medicine)}</td>
                      <td className="px-5 py-3.5">
                        <p className="text-sm font-medium">{breakdown(b.qty_available, b.medicine)}</p>
                        <p className="text-[11px] text-muted-foreground">{t("{qty_available} in total", { qty_available: b.qty_available })}</p>
                      </td>
                      <td className="px-5 py-3.5 text-sm text-right hidden md:table-cell">{formatCurrency(b.purchase_price)}</td>
                      <td className="px-5 py-3.5 text-center">
                        <span className={cn("inline-flex items-center px-2.5 py-0.5 rounded-full text-xs font-medium border", st.color)}>{st.label}</span>
                      </td>
                      {canWriteOff && (
                        <td className="px-5 py-3.5 text-right">
                          {b.status === "expired" && (
                            <ActionMenu
                              activeMenu={openMenu}
                              menuId={String(b.id)}
                              setActiveMenu={setOpenMenu}
                              items={[{ label: "Write off", icon: Trash2, onClick: () => setWriteOff(b), destructive: true }]}
                            />
                          )}
                        </td>
                      )}
                    </tr>
                  );
                })}
            </tbody>
          </table>
        </div>
        <Pagination meta={list.meta} label={t("batches")} onPage={list.setPage} />
      </div>

      <WriteOffDialog batch={writeOff} onClose={() => setWriteOff(null)} onDone={list.reload} />
    </div>
  );
}
