"use client";

import { cn, formatCurrency, formatDate } from "@/lib/utils";
import ActionMenu from "@/components/ui/action-menu";
import { Eye } from "lucide-react";
import { useState } from "react";
import { Dialog, DialogContent, DialogHeader, DialogTitle, DialogFooter } from "@/components/ui/dialog";
import { Button } from "@/components/ui/button";

interface Sale {
  id: string;
  invoiceNumber: string;
  customerName: string;
  date: string;
  grandTotal: number;
  paymentStatus: string;
  saleStatus: string;
  items: { quantity: number }[];
}

interface RecentSalesTableProps {
  sales: Sale[];
}

export default function RecentSalesTable({ sales }: RecentSalesTableProps) {
  const [openMenu, setOpenMenu] = useState<string | null>(null);
  const [viewItem, setViewItem] = useState<Sale | null>(null);

  const getStatusBadge = (status: string) => {
    switch (status) {
      case "paid":
        return (
          <span className="inline-flex items-center px-2.5 py-0.5 rounded-full text-xs font-medium bg-success/10 text-success border border-success/20">
            Paid
          </span>
        );
      case "partial":
        return (
          <span className="inline-flex items-center px-2.5 py-0.5 rounded-full text-xs font-medium bg-warning/10 text-warning border border-warning/20">
            Partial
          </span>
        );
      case "unpaid":
        return (
          <span className="inline-flex items-center px-2.5 py-0.5 rounded-full text-xs font-medium bg-destructive/10 text-destructive border border-destructive/20">
            Unpaid
          </span>
        );
      default:
        return (
          <span className="inline-flex items-center px-2.5 py-0.5 rounded-full text-xs font-medium bg-muted text-muted-foreground border border-border">
            {status}
          </span>
        );
    }
  };

  return (
    <div className="bg-card rounded-xl border border-border overflow-hidden">
      <div className="px-5 py-4 border-b border-border">
        <h3 className="font-semibold text-foreground">Recent Sales</h3>
        <p className="text-sm text-muted-foreground mt-0.5">
          Latest transactions across the pharmacy
        </p>
      </div>
      <div className="overflow-x-auto">
        <table className="w-full">
          <thead>
            <tr className="border-b border-border">
              <th className="text-left text-xs font-medium text-muted-foreground uppercase tracking-wider px-5 py-3">
                Invoice
              </th>
              <th className="text-left text-xs font-medium text-muted-foreground uppercase tracking-wider px-5 py-3">
                Customer
              </th>
              <th className="text-left text-xs font-medium text-muted-foreground uppercase tracking-wider px-5 py-3">
                Date
              </th>
              <th className="text-right text-xs font-medium text-muted-foreground uppercase tracking-wider px-5 py-3">
                Amount
              </th>
              <th className="text-center text-xs font-medium text-muted-foreground uppercase tracking-wider px-5 py-3">
                Status
              </th>
              <th className="text-right text-xs font-medium text-muted-foreground uppercase tracking-wider px-5 py-3">
                Actions
              </th>
            </tr>
          </thead>
          <tbody className="divide-y divide-border">
            {sales.map((sale) => (
              <tr key={sale.id} className="hover:bg-muted/30 transition-colors">
                <td className="px-5 py-3.5">
                  <span className="text-sm font-medium text-foreground">
                    {sale.invoiceNumber}
                  </span>
                </td>
                <td className="px-5 py-3.5">
                  <span className="text-sm text-foreground">
                    {sale.customerName}
                  </span>
                </td>
                <td className="px-5 py-3.5">
                  <span className="text-sm text-muted-foreground">
                    {formatDate(sale.date)}
                  </span>
                </td>
                <td className="px-5 py-3.5 text-right">
                  <span className="text-sm font-semibold text-foreground">
                    {formatCurrency(sale.grandTotal)}
                  </span>
                </td>
                <td className="px-5 py-3.5 text-center">
                  {getStatusBadge(sale.paymentStatus)}
                </td>
                <td className="px-5 py-3.5 text-right">
                  <ActionMenu
                    activeMenu={openMenu}
                    menuId={sale.id}
                    setActiveMenu={setOpenMenu}
                    items={[
                      { label: "View Details", icon: Eye, onClick: () => setViewItem(sale) },
                    ]}
                  />
                </td>
              </tr>
            ))}
          </tbody>
        </table>
      </div>

      {/* View Dialog */}
      <Dialog open={!!viewItem} onOpenChange={() => setViewItem(null)}>
        <DialogContent>
          <DialogHeader><DialogTitle>Sale Details</DialogTitle></DialogHeader>
          {viewItem && (
            <div className="space-y-4">
              <div className="grid grid-cols-2 gap-4 text-sm">
                <div><p className="text-xs text-muted-foreground">Invoice #</p><p className="font-semibold">{viewItem.invoiceNumber}</p></div>
                <div><p className="text-xs text-muted-foreground">Customer</p><p className="font-medium">{viewItem.customerName}</p></div>
                <div><p className="text-xs text-muted-foreground">Date</p><p className="font-medium">{formatDate(viewItem.date)}</p></div>
                <div><p className="text-xs text-muted-foreground">Amount</p><p className="font-semibold">{formatCurrency(viewItem.grandTotal)}</p></div>
                <div><p className="text-xs text-muted-foreground">Status</p><p className="font-medium capitalize">{viewItem.paymentStatus}</p></div>
                <div><p className="text-xs text-muted-foreground">Items</p><p className="font-semibold">{viewItem.items.reduce((s, i) => s + i.quantity, 0)}</p></div>
              </div>
              <DialogFooter><Button variant="outline" onClick={() => setViewItem(null)}>Close</Button></DialogFooter>
            </div>
          )}
        </DialogContent>
      </Dialog>
    </div>
  );
}
