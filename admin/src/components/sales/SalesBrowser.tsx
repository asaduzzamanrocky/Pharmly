"use client";

import { useState } from "react";
import Link from "next/link";
import { Eye, Plus, Printer, RotateCcw } from "lucide-react";
import { toast } from "sonner";
import { Button } from "@/components/ui/button";
import ActionMenu from "@/components/ui/action-menu";
import { Pagination, SearchBox, TableState, selectClass, thClass } from "@/components/ui/data-table-parts";
import SaleDetailDialog from "@/components/sales/SaleDetailDialog";
import { useReceiptOptions } from "@/components/pos/ReceiptOptions";
import { useAuth } from "@/components/providers/AuthProvider";
import { api } from "@/lib/api";
import { METHOD_LABEL } from "@/lib/pos";
import { printReceipt } from "@/lib/receipt";
import { SALE_STATUS, type SaleDetail, type SaleRow } from "@/lib/sales";
import { describeError, usePaginated } from "@/lib/useResource";
import { cn, formatCurrency, formatDhakaTime } from "@/lib/utils";

import { useLang } from "@/lib/i18n";
/**
 * Real sales, searchable by invoice number or customer phone / name.
 * "sales" is the All Sales page; "invoices" is the same data presented as invoices.
 */
export default function SalesBrowser({ variant }: { variant: "sales" | "invoices" }) {
  const { t } = useLang();
  const { hasRole } = useAuth();
  const canReturn = hasRole("Admin", "Manager");
  const invoices = variant === "invoices";

  const [from, setFrom] = useState("");
  const [to, setTo] = useState("");
  const [status, setStatus] = useState("");
  const list = usePaginated<SaleRow>("/api/sales", 10, { from, to, status });
  const [openMenu, setOpenMenu] = useState<string | null>(null);
  const [view, setView] = useState<{ id: number; returning: boolean } | null>(null);
  const [receiptOptions] = useReceiptOptions();

  const reprint = async (row: SaleRow) => {
    try {
      await printReceipt(await api.get<SaleDetail>(`/api/sales/${row.id}`), receiptOptions);
    } catch (e) {
      toast.error(describeError(e).message);
    }
  };

  const setDate = (key: "from" | "to", value: string) => {
    if (key === "from") setFrom(value);
    else setTo(value);
    list.setPage(1);
  };

  return (
    <div className="space-y-6">
      <div className="flex flex-col sm:flex-row sm:items-center sm:justify-between gap-4">
        <div>
          <h1 className="text-2xl font-bold text-foreground">{invoices ? "Invoices" : "All Sales"}</h1>
          <p className="text-muted-foreground mt-1">
            {invoices ? "Look up an invoice, view it and reprint the receipt" : "Every sale made at the POS"} ({list.meta?.total ?? 0})
          </p>
        </div>
        <Link href="/sales/pos">
          <Button><Plus className="h-4 w-4 mr-2" /> {t("New Sale")}</Button>
        </Link>
      </div>

      <div className="bg-card rounded-xl border border-border p-4">
        <div className="flex flex-col lg:flex-row gap-3 lg:items-end">
          <SearchBox value={list.search} onChange={list.setSearch} placeholder={t("Search by invoice number, customer phone or name...")} />
          <div className="flex flex-wrap gap-3">
            <label className="text-xs text-muted-foreground">
              {t("From")}
              <input type="date" value={from} max={to || undefined} onChange={(e) => setDate("from", e.target.value)}
                className="block mt-1 px-3 py-2 rounded-lg border border-border bg-background text-sm text-foreground" />
            </label>
            <label className="text-xs text-muted-foreground">
              {t("To")}
              <input type="date" value={to} min={from || undefined} onChange={(e) => setDate("to", e.target.value)}
                className="block mt-1 px-3 py-2 rounded-lg border border-border bg-background text-sm text-foreground" />
            </label>
            {!invoices && (
              <label className="text-xs text-muted-foreground">
                {t("Status")}
                <select
                  value={status} onChange={(e) => { setStatus(e.target.value); list.setPage(1); }}
                  className={cn(selectClass, "block mt-1 w-40 text-foreground")}
                >
                  <option value="">{t("All")}</option>
                  <option value="completed">{t("Completed")}</option>
                  <option value="partially_returned">{t("Partly returned")}</option>
                  <option value="returned">{t("Returned")}</option>
                </select>
              </label>
            )}
          </div>
        </div>
      </div>

      <div className="bg-card rounded-xl border border-border overflow-hidden">
        <div className="overflow-x-auto">
          <table className="w-full">
            <thead>
              <tr className="border-b border-border">
                <th className={cn(thClass, "text-left")}>{t("Invoice")}</th>
                <th className={cn(thClass, "text-left hidden md:table-cell")}>{t("Date")}</th>
                <th className={cn(thClass, "text-left")}>{t("Customer")}</th>
                <th className={cn(thClass, "text-right")}>{t("Total")}</th>
                <th className={cn(thClass, "text-left hidden lg:table-cell")}>{t("Paid by")}</th>
                <th className={cn(thClass, "text-center")}>{t("Status")}</th>
                <th className={cn(thClass, "text-right")}>{t("Actions")}</th>
              </tr>
            </thead>
            <tbody className={cn("divide-y divide-border", list.loading && list.items.length > 0 && "opacity-60")}>
              <TableState
                colSpan={7}
                loading={list.loading}
                error={list.error}
                empty={list.items.length === 0}
                emptyText={list.search || from || to || status ? "No sales match your search." : "No sales yet."}
                onRetry={list.reload}
              />
              {!list.error &&
                list.items.map((s) => {
                  const st = SALE_STATUS[s.status];
                  return (
                    <tr key={s.id} className="hover:bg-muted/30 transition-colors cursor-pointer" onClick={() => setView({ id: s.id, returning: false })}>
                      <td className="px-5 py-3.5">
                        <p className="text-sm font-mono font-medium">{s.invoice_no}</p>
                        <p className="text-[11px] text-muted-foreground">{s.items_count} item{s.items_count === 1 ? "" : "s"} · {s.cashier ?? "-"}</p>
                      </td>
                      <td className="px-5 py-3.5 text-sm hidden md:table-cell">{formatDhakaTime(s.created_at)}</td>
                      <td className="px-5 py-3.5 text-sm">
                        {s.customer ? (
                          <>
                            {s.customer.name}
                            <p className="text-[11px] text-muted-foreground">{s.customer.phone}</p>
                          </>
                        ) : (
                          <span className="text-muted-foreground">{t("Walk-in")}</span>
                        )}
                      </td>
                      <td className="px-5 py-3.5 text-sm text-right">
                        <span className="font-semibold">{formatCurrency(s.total)}</span>
                        {Number(s.refunded_total) > 0 && <p className="text-[11px] text-warning">-{formatCurrency(s.refunded_total)} refunded</p>}
                      </td>
                      <td className="px-5 py-3.5 text-sm hidden lg:table-cell">{s.payment_methods.map((m) => METHOD_LABEL[m]).join(" + ")}</td>
                      <td className="px-5 py-3.5 text-center">
                        <span className={cn("inline-flex items-center px-2.5 py-0.5 rounded-full text-xs font-medium border", st.color)}>{st.label}</span>
                      </td>
                      <td className="px-5 py-3.5 text-right" onClick={(e) => e.stopPropagation()}>
                        <ActionMenu
                          activeMenu={openMenu}
                          menuId={String(s.id)}
                          setActiveMenu={setOpenMenu}
                          items={[
                            { label: "View", icon: Eye, onClick: () => setView({ id: s.id, returning: false }) },
                            { label: "Print receipt", icon: Printer, onClick: () => reprint(s) },
                            ...(canReturn && s.status !== "returned"
                              ? [{ label: "Return items", icon: RotateCcw, onClick: () => setView({ id: s.id, returning: true }) }]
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
        <Pagination meta={list.meta} label="sales" onPage={list.setPage} />
      </div>

      <SaleDetailDialog
        saleId={view?.id ?? null}
        startInReturn={view?.returning ?? false}
        onClose={() => setView(null)}
        onChanged={list.reload}
      />
    </div>
  );
}
