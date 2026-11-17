"use client";

import { useState } from "react";
import { cn, formatCurrency, formatDate } from "@/lib/utils";
import { Button } from "@/components/ui/button";
import { Search, Download, Eye, ChevronLeft, ChevronRight } from "lucide-react";
import { Dialog, DialogContent, DialogHeader, DialogTitle, DialogFooter } from "@/components/ui/dialog";

interface Return {
  id: string;
  returnNumber: string;
  originalInvoice: string;
  customerName: string;
  medicineName: string;
  returnQty: number;
  refundAmount: number;
  returnDate: string;
  reason: string;
  approvalStatus: string;
}

const demoReturns: Return[] = [
  { id: "1", returnNumber: "RET-001", originalInvoice: "PH2401-0003", customerName: "Robert Wilson", medicineName: "Amoxicillin 500mg", returnQty: 2, refundAmount: 25.98, returnDate: "2024-12-14", reason: "Adverse reaction", approvalStatus: "approved" },
  { id: "2", returnNumber: "RET-002", originalInvoice: "PH2401-0006", customerName: "Sarah Johnson", medicineName: "Cetirizine 10mg", returnQty: 1, refundAmount: 7.99, returnDate: "2024-12-13", reason: "Wrong product", approvalStatus: "approved" },
  { id: "3", returnNumber: "RET-003", originalInvoice: "PH2401-0008", customerName: "Jennifer White", medicineName: "Omeprazole 20mg", returnQty: 1, refundAmount: 18.50, returnDate: "2024-12-12", reason: "Changed mind", approvalStatus: "pending" },
  { id: "4", returnNumber: "RET-004", originalInvoice: "PH2401-0010", customerName: "Amanda Clark", medicineName: "Vitamin D3 1000IU", returnQty: 3, refundAmount: 29.97, returnDate: "2024-12-11", reason: "Expired product", approvalStatus: "approved" },
];

const statusColors: Record<string, string> = {
  approved: "bg-success/10 text-success border-success/20",
  pending: "bg-warning/10 text-warning border-warning/20",
  rejected: "bg-destructive/10 text-destructive border-destructive/20",
};

export default function SalesReturnsPage() {
  const [search, setSearch] = useState("");
  const [viewItem, setViewItem] = useState<Return | null>(null);

  const filtered = demoReturns.filter((r) =>
    r.returnNumber.toLowerCase().includes(search.toLowerCase()) || r.customerName.toLowerCase().includes(search.toLowerCase())
  );

  return (
    <div className="space-y-6">
      <div className="flex flex-col sm:flex-row sm:items-center sm:justify-between gap-4">
        <div>
          <h1 className="text-2xl font-bold text-foreground">Sales Returns</h1>
          <p className="text-muted-foreground mt-1">Manage and track product returns ({filtered.length} returns)</p>
        </div>
        <Button variant="outline"><Download className="h-4 w-4 mr-2" /> Export</Button>
      </div>

      <div className="bg-card rounded-xl border border-border p-4">
        <div className="relative">
          <Search className="absolute left-3 top-1/2 -translate-y-1/2 h-4 w-4 text-muted-foreground" />
          <input type="text" placeholder="Search returns..." value={search} onChange={(e) => setSearch(e.target.value)} className="w-full pl-9 pr-4 py-2.5 rounded-lg border border-border bg-background text-sm focus:outline-none focus:ring-2 focus:ring-accent/30" />
        </div>
      </div>

      <div className="bg-card rounded-xl border border-border overflow-hidden">
        <div className="overflow-x-auto">
          <table className="w-full">
            <thead>
              <tr className="border-b border-border">
                <th className="text-left text-xs font-medium text-muted-foreground uppercase tracking-wider px-5 py-3">Return #</th>
                <th className="text-left text-xs font-medium text-muted-foreground uppercase tracking-wider px-5 py-3">Invoice</th>
                <th className="text-left text-xs font-medium text-muted-foreground uppercase tracking-wider px-5 py-3 hidden md:table-cell">Customer</th>
                <th className="text-left text-xs font-medium text-muted-foreground uppercase tracking-wider px-5 py-3 hidden lg:table-cell">Medicine</th>
                <th className="text-center text-xs font-medium text-muted-foreground uppercase tracking-wider px-5 py-3">Qty</th>
                <th className="text-right text-xs font-medium text-muted-foreground uppercase tracking-wider px-5 py-3">Refund</th>
                <th className="text-center text-xs font-medium text-muted-foreground uppercase tracking-wider px-5 py-3">Status</th>
                <th className="text-right text-xs font-medium text-muted-foreground uppercase tracking-wider px-5 py-3">Actions</th>
              </tr>
            </thead>
            <tbody className="divide-y divide-border">
              {filtered.map((ret) => (
                <tr key={ret.id} className="hover:bg-muted/30 transition-colors">
                  <td className="px-5 py-3.5"><span className="text-sm font-medium text-foreground">{ret.returnNumber}</span></td>
                  <td className="px-5 py-3.5"><span className="text-sm text-foreground">{ret.originalInvoice}</span></td>
                  <td className="px-5 py-3.5 hidden md:table-cell"><span className="text-sm text-foreground">{ret.customerName}</span></td>
                  <td className="px-5 py-3.5 hidden lg:table-cell"><span className="text-sm text-foreground">{ret.medicineName}</span></td>
                  <td className="px-5 py-3.5 text-center"><span className="text-sm text-foreground">{ret.returnQty}</span></td>
                  <td className="px-5 py-3.5 text-right"><span className="text-sm font-semibold text-foreground">{formatCurrency(ret.refundAmount)}</span></td>
                  <td className="px-5 py-3.5 text-center"><span className={cn("inline-flex items-center px-2.5 py-0.5 rounded-full text-xs font-medium border capitalize", statusColors[ret.approvalStatus])}>{ret.approvalStatus}</span></td>
                  <td className="px-5 py-3.5 text-right">
                    <button onClick={() => setViewItem(ret)} className="p-1 rounded-lg hover:bg-muted"><Eye className="h-4 w-4 text-muted-foreground" /></button>
                  </td>
                </tr>
              ))}
            </tbody>
          </table>
        </div>
      </div>

      {/* View Dialog */}
      <Dialog open={!!viewItem} onOpenChange={() => setViewItem(null)}>
        <DialogContent>
          <DialogHeader><DialogTitle>Return Details</DialogTitle></DialogHeader>
          {viewItem && (
            <div className="space-y-4">
              <div className="grid grid-cols-2 gap-4">
                <div><p className="text-xs text-muted-foreground">Return #</p><p className="text-sm font-semibold">{viewItem.returnNumber}</p></div>
                <div><p className="text-xs text-muted-foreground">Original Invoice</p><p className="text-sm font-medium">{viewItem.originalInvoice}</p></div>
                <div><p className="text-xs text-muted-foreground">Customer</p><p className="text-sm font-medium">{viewItem.customerName}</p></div>
                <div><p className="text-xs text-muted-foreground">Medicine</p><p className="text-sm font-medium">{viewItem.medicineName}</p></div>
                <div><p className="text-xs text-muted-foreground">Quantity</p><p className="text-sm font-semibold">{viewItem.returnQty}</p></div>
                <div><p className="text-xs text-muted-foreground">Refund Amount</p><p className="text-sm font-semibold text-success">{formatCurrency(viewItem.refundAmount)}</p></div>
                <div><p className="text-xs text-muted-foreground">Return Date</p><p className="text-sm font-medium">{formatDate(viewItem.returnDate)}</p></div>
                <div><p className="text-xs text-muted-foreground">Status</p><p className="text-sm font-medium capitalize">{viewItem.approvalStatus}</p></div>
              </div>
              <div><p className="text-xs text-muted-foreground mb-1">Reason</p><p className="text-sm text-foreground bg-muted p-3 rounded-lg">{viewItem.reason}</p></div>
              <DialogFooter><Button variant="outline" onClick={() => setViewItem(null)}>Close</Button></DialogFooter>
            </div>
          )}
        </DialogContent>
      </Dialog>
    </div>
  );
}
