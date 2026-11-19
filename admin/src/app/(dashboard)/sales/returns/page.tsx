"use client";

import { useEffect, useState } from "react";
import { Eye, Plus } from "lucide-react";
import { Button } from "@/components/ui/button";
import ActionMenu from "@/components/ui/action-menu";
import { Dialog, DialogContent, DialogDescription, DialogHeader, DialogTitle } from "@/components/ui/dialog";
import { Pagination, SearchBox, TableState, thClass } from "@/components/ui/data-table-parts";
import SaleDetailDialog from "@/components/sales/SaleDetailDialog";
import { useAuth } from "@/components/providers/AuthProvider";
import { api, type Paginated } from "@/lib/api";
import { METHOD_LABEL } from "@/lib/pos";
import { SALE_STATUS, type SaleReturnRow, type SaleRow } from "@/lib/sales";
import { usePaginated } from "@/lib/useResource";
import { cn, formatCurrency, formatDhakaTime } from "@/lib/utils";

import { useLang } from "@/lib/i18n";
/** Step one of a return: find the sale by invoice number or customer phone. */
function FindSaleDialog({ open, onClose, onPick }: { open: boolean; onClose: () => void; onPick: (id: number) => void }) {
  const { t } = useLang();
  const [term, setTerm] = useState("");
  const [rows, setRows] = useState<SaleRow[]>([]);
  const [loading, setLoading] = useState(false);

  useEffect(() => {
    const q = term.trim();
    if (!open || !q) return;
    let current = true;
    const t = setTimeout(async () => {
      setLoading(true);
      try {
        const res = await api.get<Paginated<SaleRow>>("/api/sales", { search: q, per_page: 8 });
        if (current) setRows(res.data);
      } catch {
        if (current) setRows([]);
      } finally {
        if (current) setLoading(false);
      }
    }, 250);
    return () => {
      current = false;
      clearTimeout(t);
    };
  }, [term, open]);

  return (
    <Dialog open={open} onOpenChange={(o) => !o && onClose()}>
      <DialogContent className="max-w-lg">
        <DialogHeader>
          <DialogTitle>{t("New return")}</DialogTitle>
          <DialogDescription>{t("Find the sale by invoice number or the customer's phone.")}</DialogDescription>
        </DialogHeader>
        <SearchBox value={term} onChange={setTerm} placeholder={t("Invoice number, phone or name...")} />
        <ul className="divide-y divide-border rounded-lg border border-border max-h-72 overflow-y-auto">
          {term.trim() === "" && <li className="px-4 py-6 text-center text-sm text-muted-foreground">{t("Type to search sales.")}</li>}
          {term.trim() !== "" && !loading && rows.length === 0 && <li className="px-4 py-6 text-center text-sm text-muted-foreground">{t("No sale found.")}</li>}
          {term.trim() !== "" &&
            rows.map((s) => (
              <li key={s.id}>
                <button
                  disabled={s.status === "returned"}
                  onClick={() => onPick(s.id)}
                  className="w-full text-left px-4 py-2.5 hover:bg-muted transition-colors disabled:opacity-50 disabled:cursor-not-allowed"
                >
                  <span className="flex justify-between gap-2">
                    <span className="font-mono text-sm font-medium">{s.invoice_no}</span>
                    <span className="text-sm font-semibold">{formatCurrency(s.total)}</span>
                  </span>
                  <span className="flex justify-between gap-2 text-[11px] text-muted-foreground">
                    <span>{formatDhakaTime(s.created_at)} · {s.customer ? `${s.customer.name} ${s.customer.phone}` : "Walk-in"}</span>
                    <span>{SALE_STATUS[s.status].label}</span>
                  </span>
                </button>
              </li>
            ))}
        </ul>
      </DialogContent>
    </Dialog>
  );
}

export default function SalesReturnsPage() {
  const { t } = useLang();
  const { hasRole } = useAuth();
  const allowed = hasRole("Admin", "Manager");

  const list = usePaginated<SaleReturnRow>("/api/sale-returns", 10);
  const [openMenu, setOpenMenu] = useState<string | null>(null);
  const [finding, setFinding] = useState(false);
  const [view, setView] = useState<{ id: number; returning: boolean } | null>(null);

  if (!allowed) {
    return (
      <div className="space-y-2">
        <h1 className="text-2xl font-bold text-foreground">{t("Sales Returns")}</h1>
        <p className="text-muted-foreground">{t("Only a Manager or Admin can take or view returns.")}</p>
      </div>
    );
  }

  return (
    <div className="space-y-6">
      <div className="flex flex-col sm:flex-row sm:items-center sm:justify-between gap-4">
        <div>
          <h1 className="text-2xl font-bold text-foreground">{t("Sales Returns")}</h1>
          <p className="text-muted-foreground mt-1">
            Returned stock goes back into the batch it was sold from; the refund goes back by the original payment method ({list.meta?.total ?? 0} returns)
          </p>
        </div>
        <Button onClick={() => setFinding(true)}>
          <Plus className="h-4 w-4 mr-2" /> {t("New Return")}
        </Button>
      </div>

      <div className="bg-card rounded-xl border border-border p-4">
        <SearchBox value={list.search} onChange={list.setSearch} placeholder={t("Search by invoice number or reason...")} />
      </div>

      <div className="bg-card rounded-xl border border-border overflow-hidden">
        <div className="overflow-x-auto">
          <table className="w-full">
            <thead>
              <tr className="border-b border-border">
                <th className={cn(thClass, "text-left")}>{t("Invoice")}</th>
                <th className={cn(thClass, "text-left")}>{t("Date")}</th>
                <th className={cn(thClass, "text-right")}>{t("Refund")}</th>
                <th className={cn(thClass, "text-left hidden md:table-cell")}>{t("Refunded by")}</th>
                <th className={cn(thClass, "text-left hidden lg:table-cell")}>{t("Taken by")}</th>
                <th className={cn(thClass, "text-left hidden lg:table-cell")}>{t("Reason")}</th>
                <th className={cn(thClass, "text-right")}>{t("Actions")}</th>
              </tr>
            </thead>
            <tbody className={cn("divide-y divide-border", list.loading && list.items.length > 0 && "opacity-60")}>
              <TableState
                colSpan={7}
                loading={list.loading}
                error={list.error}
                empty={list.items.length === 0}
                emptyText={list.search ? "No returns match your search." : "No returns yet."}
                onRetry={list.reload}
              />
              {!list.error &&
                list.items.map((r) => (
                  <tr key={r.id} className="hover:bg-muted/30 transition-colors">
                    <td className="px-5 py-3.5 text-sm font-mono font-medium">{r.invoice_no}</td>
                    <td className="px-5 py-3.5 text-sm">{formatDhakaTime(r.created_at)}</td>
                    <td className="px-5 py-3.5 text-sm text-right font-semibold">{formatCurrency(r.refund_total)}</td>
                    <td className="px-5 py-3.5 text-sm hidden md:table-cell">
                      {r.refunds.map((f) => `${METHOD_LABEL[f.method]} ${formatCurrency(f.amount)}`).join(" + ") || "-"}
                    </td>
                    <td className="px-5 py-3.5 text-sm hidden lg:table-cell">{r.user ?? "-"}</td>
                    <td className="px-5 py-3.5 text-sm text-muted-foreground hidden lg:table-cell">{r.reason ?? "-"}</td>
                    <td className="px-5 py-3.5 text-right">
                      <ActionMenu
                        activeMenu={openMenu}
                        menuId={String(r.id)}
                        setActiveMenu={setOpenMenu}
                        items={[{ label: "View sale", icon: Eye, onClick: () => setView({ id: r.sale_id, returning: false }) }]}
                      />
                    </td>
                  </tr>
                ))}
            </tbody>
          </table>
        </div>
        <Pagination meta={list.meta} label={t("returns")} onPage={list.setPage} />
      </div>

      <FindSaleDialog
        open={finding}
        onClose={() => setFinding(false)}
        onPick={(id) => {
          setFinding(false);
          setView({ id, returning: true });
        }}
      />
      <SaleDetailDialog saleId={view?.id ?? null} startInReturn={view?.returning ?? false} onClose={() => setView(null)} onChanged={list.reload} />
    </div>
  );
}
