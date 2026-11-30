"use client";

import Link from "next/link";
import { useEffect, useState } from "react";
import { Loader2 } from "lucide-react";
import { toast } from "sonner";
import { Dialog, DialogContent, DialogDescription, DialogHeader, DialogTitle } from "@/components/ui/dialog";
import { Pagination, SearchBox, TableState, thClass } from "@/components/ui/data-table-parts";
import { useAuth } from "@/components/providers/AuthProvider";
import { api } from "@/lib/api";
import { breakdown, medicineLabel, type StockMedicine } from "@/lib/stock";
import { describeError, usePaginated } from "@/lib/useResource";
import { cn, formatCurrency } from "@/lib/utils";
import { useLang } from "@/lib/i18n";

interface ReceiptRow {
  id: number;
  grn_no: string;
  received_date: string;
  supplier: string;
  purchase_order: string | null;
  supplier_invoice_no: string | null;
  total: string;
  items_count: number;
}

interface ReceiptDetail {
  grn_no: string;
  received_date: string;
  supplier: { name: string };
  purchase_order: { po_no: string } | null;
  supplier_invoice_no: string | null;
  total: string;
  notes: string | null;
  created_by: string | null;
  items: { id: number; medicine: StockMedicine; batch_no: string; expiry_date: string; base_qty: number; unit_cost: string; line_total: string }[];
}

function DetailDialog({ id, onClose }: { id: number | null; onClose: () => void }) {
  const [r, setR] = useState<ReceiptDetail | null>(null);

  useEffect(() => {
    const t = setTimeout(() => setR(null), 0);
    if (id === null) return () => clearTimeout(t);
    let current = true;
    api.get<ReceiptDetail>(`/api/goods-receipts/${id}`).then((d) => current && setR(d)).catch((e) => toast.error(describeError(e).message));
    return () => {
      current = false;
      clearTimeout(t);
    };
  }, [id]);

  return (
    <Dialog open={id !== null} onOpenChange={(o) => !o && onClose()}>
      <DialogContent className="max-w-3xl max-h-[90vh] overflow-y-auto">
        <DialogHeader>
          <DialogTitle>{r?.grn_no ?? "Purchase"}</DialogTitle>
          <DialogDescription>
            {r ? `${r.supplier.name} · ${r.received_date}${r.purchase_order ? ` · ${r.purchase_order.po_no}` : ""}${r.supplier_invoice_no ? ` · invoice ${r.supplier_invoice_no}` : ""}` : "Loading..."}
          </DialogDescription>
        </DialogHeader>
        {!r ? (
          <div className="py-8 flex justify-center"><Loader2 className="h-5 w-5 animate-spin text-muted-foreground" /></div>
        ) : (
          <div className="space-y-3 text-sm">
            <table className="w-full">
              <thead><tr className="text-xs text-muted-foreground text-left"><th className="py-1">Medicine</th><th>Batch</th><th>Received</th><th className="text-right">Cost</th></tr></thead>
              <tbody className="divide-y divide-border">
                {r.items.map((i) => (
                  <tr key={i.id}>
                    <td className="py-2">{medicineLabel(i.medicine)}</td>
                    <td><span className="font-mono">{i.batch_no}</span><p className="text-[11px] text-muted-foreground">exp {i.expiry_date}</p></td>
                    <td>{breakdown(i.base_qty, i.medicine)}</td>
                    <td className="text-right">{formatCurrency(i.line_total)}<p className="text-[11px] text-muted-foreground">{i.unit_cost} each</p></td>
                  </tr>
                ))}
                <tr className="font-semibold"><td className="py-2" colSpan={3}>Total owed to the supplier</td><td className="text-right">{formatCurrency(r.total)}</td></tr>
              </tbody>
            </table>
            {r.notes && <p className="text-muted-foreground">Notes: {r.notes}</p>}
            {r.created_by && <p className="text-xs text-muted-foreground">Received by {r.created_by}</p>}
          </div>
        )}
      </DialogContent>
    </Dialog>
  );
}

export default function AllPurchasesPage() {
  const { t } = useLang();
  const { hasRole } = useAuth();
  const allowed = hasRole("Admin", "Manager", "Pharmacist");
  const [openId, setOpenId] = useState<number | null>(null);
  const list = usePaginated<ReceiptRow>("/api/goods-receipts", 10);

  if (!allowed) return <p className="text-muted-foreground">Only the pharmacy team can see purchases.</p>;

  return (
    <div className="space-y-6">
      <div className="flex flex-col sm:flex-row sm:items-center sm:justify-between gap-3">
        <div>
          <h1 className="text-2xl font-bold text-foreground">{t("All Purchases")}</h1>
          <p className="text-muted-foreground mt-1">Every delivery received from a supplier.</p>
        </div>
        {hasRole("Admin", "Manager") && <Link href="/purchases/goods-received" className="inline-flex items-center rounded-md bg-accent text-accent-foreground px-4 py-2 text-sm font-medium">Receive goods</Link>}
      </div>
      <div className="bg-card rounded-xl border border-border p-4">
        <SearchBox value={list.search} onChange={list.setSearch} placeholder="Search GRN number, supplier or supplier invoice..." />
      </div>
      <div className="bg-card rounded-xl border border-border overflow-hidden">
        <div className="overflow-x-auto">
          <table className="w-full">
            <thead>
              <tr className="border-b border-border">
                <th className={cn(thClass, "text-left")}>Receipt</th>
                <th className={cn(thClass, "text-left")}>Supplier</th>
                <th className={cn(thClass, "text-left hidden md:table-cell")}>Purchase order</th>
                <th className={cn(thClass, "text-right")}>{t("Total")}</th>
              </tr>
            </thead>
            <tbody className="divide-y divide-border">
              <TableState colSpan={4} loading={list.loading} error={list.error} empty={list.items.length === 0} emptyText="Nothing received yet." onRetry={list.reload} />
              {!list.error && list.items.map((r) => (
                <tr key={r.id} className="hover:bg-muted/30 cursor-pointer" onClick={() => setOpenId(r.id)}>
                  <td className="px-5 py-3.5 text-sm"><span className="font-mono">{r.grn_no}</span><p className="text-[11px] text-muted-foreground">{r.received_date} · {r.items_count} items{r.supplier_invoice_no ? ` · inv ${r.supplier_invoice_no}` : ""}</p></td>
                  <td className="px-5 py-3.5 text-sm">{r.supplier}</td>
                  <td className="px-5 py-3.5 text-sm hidden md:table-cell font-mono">{r.purchase_order ?? "-"}</td>
                  <td className="px-5 py-3.5 text-sm text-right">{formatCurrency(r.total)}</td>
                </tr>
              ))}
            </tbody>
          </table>
        </div>
        <Pagination meta={list.meta} label="purchases" onPage={list.setPage} />
      </div>
      <DetailDialog id={openId} onClose={() => setOpenId(null)} />
    </div>
  );
}
