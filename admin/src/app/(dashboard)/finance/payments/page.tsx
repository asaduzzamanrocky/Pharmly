"use client";

import { useState } from "react";
import { cn, formatCurrency, formatDate } from "@/lib/utils";
import { Button } from "@/components/ui/button";
import { Plus, Search, Download, ChevronLeft, ChevronRight, Eye, CreditCard, Banknote, Smartphone } from "lucide-react";
import ActionMenu from "@/components/ui/action-menu";
import { Dialog, DialogContent, DialogHeader, DialogTitle, DialogFooter } from "@/components/ui/dialog";
import { Input } from "@/components/ui/input";
import { Label } from "@/components/ui/label";
import { Textarea } from "@/components/ui/textarea";
import { toast } from "sonner";

interface Payment {
  id: string;
  paymentNumber: string;
  customerName: string;
  invoiceNumber: string;
  amount: number;
  method: string;
  reference: string;
  status: string;
  date: string;
  notes: string;
}

const demoPayments: Payment[] = [
  { id: "1", paymentNumber: "PAY-2024-001", customerName: "John Smith", invoiceNumber: "PH2401-0001", amount: 151.25, method: "Cash", reference: "CASH-001", status: "completed", date: "2024-12-15", notes: "Full payment received" },
  { id: "2", paymentNumber: "PAY-2024-002", customerName: "Emily Davis", invoiceNumber: "PH2401-0002", amount: 93.50, method: "Card", reference: "CARD-4521", status: "completed", date: "2024-12-15", notes: "Visa card ending 4521" },
  { id: "3", paymentNumber: "PAY-2024-003", customerName: "Robert Wilson", invoiceNumber: "PH2401-0003", amount: 100.00, method: "Cash", reference: "CASH-003", status: "partial", date: "2024-12-14", notes: "Partial payment of $100 of $231.00" },
  { id: "4", paymentNumber: "PAY-2024-004", customerName: "David Brown", invoiceNumber: "PH2401-0005", amount: 311.30, method: "Bank Transfer", reference: "BT-2024-001", status: "pending", date: "2024-12-13", notes: "Awaiting bank confirmation" },
  { id: "5", paymentNumber: "PAY-2024-005", customerName: "Sarah Johnson", invoiceNumber: "PH2401-0006", amount: 46.75, method: "Mobile", reference: "MOB-001", status: "completed", date: "2024-12-13", notes: "Apple Pay payment" },
  { id: "6", paymentNumber: "PAY-2024-006", customerName: "Michael Lee", invoiceNumber: "PH2401-0007", amount: 176.00, method: "Card", reference: "CARD-7832", status: "completed", date: "2024-12-12", notes: "Mastercard ending 7832" },
  { id: "7", paymentNumber: "PAY-2024-007", customerName: "Jennifer White", invoiceNumber: "PH2401-0008", amount: 50.00, method: "Cash", reference: "CASH-007", status: "partial", date: "2024-12-12", notes: "Partial payment of $50 of $96.80" },
];

const statusColors: Record<string, string> = { completed: "bg-success/10 text-success border-success/20", partial: "bg-warning/10 text-warning border-warning/20", pending: "bg-info/10 text-info border-info/20", failed: "bg-destructive/10 text-destructive border-destructive/20" };
const methodIcons: Record<string, typeof Banknote> = { Cash: Banknote, Card: CreditCard, Mobile: Smartphone, "Bank Transfer": CreditCard };

export default function PaymentsPage() {
  const [search, setSearch] = useState("");
  const [statusFilter, setStatusFilter] = useState("all");
  const [currentPage, setCurrentPage] = useState(1);
  const [openMenu, setOpenMenu] = useState<string | null>(null);
  const [openAdd, setOpenAdd] = useState(false);
  const [viewItem, setViewItem] = useState<Payment | null>(null);
  const itemsPerPage = 8;

  const handleSubmit = (e: React.FormEvent<HTMLFormElement>) => { e.preventDefault(); toast.success("Payment recorded successfully!"); setOpenAdd(false); };
  const filtered = demoPayments.filter((p) => { const matchSearch = p.paymentNumber.toLowerCase().includes(search.toLowerCase()) || p.customerName.toLowerCase().includes(search.toLowerCase()) || p.invoiceNumber.toLowerCase().includes(search.toLowerCase()); const matchStatus = statusFilter === "all" || p.status === statusFilter; return matchSearch && matchStatus; });
  const totalPages = Math.ceil(filtered.length / itemsPerPage);
  const paginated = filtered.slice((currentPage - 1) * itemsPerPage, currentPage * itemsPerPage);
  const totalAmount = filtered.reduce((sum, p) => sum + p.amount, 0);

  return (
    <div className="space-y-6">
      <div className="flex flex-col sm:flex-row sm:items-center sm:justify-between gap-4">
        <div><h1 className="text-2xl font-bold text-foreground">Payments</h1><p className="text-muted-foreground mt-1">Manage customer payments and receipts ({filtered.length} payments)</p></div>
        <div className="flex gap-2"><Button variant="outline"><Download className="h-4 w-4 mr-2" /> Export</Button><Button onClick={() => setOpenAdd(true)}><Plus className="h-4 w-4 mr-2" /> Record Payment</Button></div>
      </div>
      <div className="grid grid-cols-1 sm:grid-cols-4 gap-4">
        <div className="bg-card rounded-xl border border-border p-4"><p className="text-xs font-medium text-muted-foreground">Total Payments</p><p className="text-2xl font-bold text-foreground mt-1">{formatCurrency(totalAmount)}</p></div>
        <div className="bg-card rounded-xl border border-border p-4"><p className="text-xs font-medium text-muted-foreground">Completed</p><p className="text-2xl font-bold text-success mt-1">{demoPayments.filter((p) => p.status === "completed").length}</p></div>
        <div className="bg-card rounded-xl border border-border p-4"><p className="text-xs font-medium text-muted-foreground">Pending</p><p className="text-2xl font-bold text-info mt-1">{demoPayments.filter((p) => p.status === "pending").length}</p></div>
        <div className="bg-card rounded-xl border border-border p-4"><p className="text-xs font-medium text-muted-foreground">Partial</p><p className="text-2xl font-bold text-warning mt-1">{demoPayments.filter((p) => p.status === "partial").length}</p></div>
      </div>
      <div className="bg-card rounded-xl border border-border p-4">
        <div className="flex flex-col sm:flex-row gap-3">
          <div className="relative flex-1"><Search className="absolute left-3 top-1/2 -translate-y-1/2 h-4 w-4 text-muted-foreground" /><input type="text" placeholder="Search payments..." value={search} onChange={(e) => { setSearch(e.target.value); setCurrentPage(1); }} className="w-full pl-9 pr-4 py-2.5 rounded-lg border border-border bg-background text-sm focus:outline-none focus:ring-2 focus:ring-accent/30 focus:border-accent transition-all" /></div>
          <select value={statusFilter} onChange={(e) => { setStatusFilter(e.target.value); setCurrentPage(1); }} className="px-3 py-2.5 rounded-lg border border-border bg-background text-sm"><option value="all">All Status</option><option value="completed">Completed</option><option value="partial">Partial</option><option value="pending">Pending</option></select>
        </div>
      </div>
      <div className="bg-card rounded-xl border border-border overflow-hidden">
        <div className="overflow-x-auto">
          <table className="w-full">
            <thead><tr className="border-b border-border">
              <th className="text-left text-xs font-medium text-muted-foreground uppercase tracking-wider px-5 py-3">Payment #</th>
              <th className="text-left text-xs font-medium text-muted-foreground uppercase tracking-wider px-5 py-3">Customer</th>
              <th className="text-left text-xs font-medium text-muted-foreground uppercase tracking-wider px-5 py-3 hidden md:table-cell">Invoice</th>
              <th className="text-center text-xs font-medium text-muted-foreground uppercase tracking-wider px-5 py-3">Method</th>
              <th className="text-right text-xs font-medium text-muted-foreground uppercase tracking-wider px-5 py-3">Amount</th>
              <th className="text-center text-xs font-medium text-muted-foreground uppercase tracking-wider px-5 py-3">Status</th>
              <th className="text-left text-xs font-medium text-muted-foreground uppercase tracking-wider px-5 py-3 hidden lg:table-cell">Date</th>
              <th className="text-right text-xs font-medium text-muted-foreground uppercase tracking-wider px-5 py-3">Actions</th>
            </tr></thead>
            <tbody className="divide-y divide-border">
              {paginated.map((p) => { const MIcon = methodIcons[p.method] || CreditCard; return (
                <tr key={p.id} className="hover:bg-muted/30 transition-colors">
                  <td className="px-5 py-3.5"><span className="text-sm font-medium text-foreground">{p.paymentNumber}</span></td>
                  <td className="px-5 py-3.5"><span className="text-sm text-foreground">{p.customerName}</span></td>
                  <td className="px-5 py-3.5 hidden md:table-cell"><span className="text-sm font-mono text-muted-foreground">{p.invoiceNumber}</span></td>
                  <td className="px-5 py-3.5 text-center"><div className="flex items-center justify-center gap-1.5"><MIcon className="h-3.5 w-3.5 text-muted-foreground" /><span className="text-sm text-foreground">{p.method}</span></div></td>
                  <td className="px-5 py-3.5 text-right"><span className="text-sm font-semibold text-foreground">{formatCurrency(p.amount)}</span></td>
                  <td className="px-5 py-3.5 text-center"><span className={cn("inline-flex items-center px-2.5 py-0.5 rounded-full text-xs font-medium border capitalize", statusColors[p.status])}>{p.status}</span></td>
                  <td className="px-5 py-3.5 hidden lg:table-cell"><span className="text-sm text-muted-foreground">{formatDate(p.date)}</span></td>
                  <td className="px-5 py-3.5 text-right">
                    <ActionMenu activeMenu={openMenu} menuId={p.id} setActiveMenu={setOpenMenu} items={[
                      { label: "View Receipt", icon: Eye, onClick: () => setViewItem(p) },
                    ]} />
                  </td>
                </tr>
              );})}
            </tbody>
          </table>
        </div>
        <div className="flex items-center justify-between px-5 py-3 border-t border-border">
          <p className="text-sm text-muted-foreground">Showing {(currentPage - 1) * itemsPerPage + 1} to {Math.min(currentPage * itemsPerPage, filtered.length)} of {filtered.length}</p>
          <div className="flex items-center gap-1">
            <button onClick={() => setCurrentPage(Math.max(1, currentPage - 1))} disabled={currentPage === 1} className="p-2 rounded-lg hover:bg-muted disabled:opacity-50"><ChevronLeft className="h-4 w-4" /></button>
            {Array.from({ length: totalPages }, (_, i) => i + 1).map((page) => (<button key={page} onClick={() => setCurrentPage(page)} className={cn("w-8 h-8 rounded-lg text-sm font-medium transition-colors", currentPage === page ? "bg-accent text-accent-foreground" : "hover:bg-muted text-foreground")}>{page}</button>))}
            <button onClick={() => setCurrentPage(Math.min(totalPages, currentPage + 1))} disabled={currentPage === totalPages} className="p-2 rounded-lg hover:bg-muted disabled:opacity-50"><ChevronRight className="h-4 w-4" /></button>
          </div>
        </div>
      </div>

      {/* View Receipt Dialog */}
      <Dialog open={!!viewItem} onOpenChange={() => setViewItem(null)}>
        <DialogContent>
          <DialogHeader><DialogTitle>Payment Receipt</DialogTitle></DialogHeader>
          {viewItem && (
            <div className="space-y-4">
              <div className="text-center border-b border-border pb-4">
                <h2 className="text-lg font-bold text-primary">PharmaLy Pharmacy</h2>
                <p className="text-xs text-muted-foreground">Payment Receipt</p>
              </div>
              <div className="grid grid-cols-2 gap-4 text-sm">
                <div><p className="text-xs text-muted-foreground">Payment #</p><p className="font-semibold">{viewItem.paymentNumber}</p></div>
                <div><p className="text-xs text-muted-foreground">Date</p><p className="font-medium">{formatDate(viewItem.date)}</p></div>
                <div><p className="text-xs text-muted-foreground">Customer</p><p className="font-medium">{viewItem.customerName}</p></div>
                <div><p className="text-xs text-muted-foreground">Invoice</p><p className="font-mono">{viewItem.invoiceNumber}</p></div>
                <div><p className="text-xs text-muted-foreground">Method</p><p className="font-medium">{viewItem.method}</p></div>
                <div><p className="text-xs text-muted-foreground">Reference</p><p className="font-mono">{viewItem.reference}</p></div>
                <div><p className="text-xs text-muted-foreground">Status</p><p className="font-medium capitalize">{viewItem.status}</p></div>
                <div><p className="text-xs text-muted-foreground">Amount</p><p className="text-lg font-bold">{formatCurrency(viewItem.amount)}</p></div>
              </div>
              {viewItem.notes && <div><p className="text-xs text-muted-foreground mb-1">Notes</p><p className="text-sm bg-muted p-3 rounded-lg">{viewItem.notes}</p></div>}
              <DialogFooter><Button variant="outline" onClick={() => setViewItem(null)}>Close</Button></DialogFooter>
            </div>
          )}
        </DialogContent>
      </Dialog>

      {/* Add Dialog */}
      <Dialog open={openAdd} onOpenChange={setOpenAdd}>
        <DialogContent className="max-w-2xl">
          <DialogHeader><DialogTitle>Record New Payment</DialogTitle></DialogHeader>
          <form onSubmit={handleSubmit} className="space-y-4">
            <div className="grid grid-cols-1 sm:grid-cols-2 gap-4">
              <div className="space-y-1.5"><Label>Customer Name</Label><Input name="customerName" required placeholder="Enter customer name" /></div>
              <div className="space-y-1.5"><Label>Invoice Number</Label><Input name="invoiceNumber" required placeholder="e.g. INV-2024-001" /></div>
              <div className="space-y-1.5"><Label>Amount</Label><Input name="amount" type="number" step="0.01" required placeholder="0.00" /></div>
              <div className="space-y-1.5"><Label>Payment Method</Label><select name="method" className="w-full px-3 py-2.5 rounded-lg border border-border bg-background text-sm focus:outline-none focus:ring-2 focus:ring-accent/30"><option value="Cash">Cash</option><option value="Card">Card</option><option value="Mobile">Mobile</option><option value="Bank Transfer">Bank Transfer</option></select></div>
              <div className="space-y-1.5"><Label>Reference</Label><Input name="reference" required placeholder="Payment reference" /></div>
            </div>
            <div className="space-y-1.5"><Label>Notes</Label><Textarea name="notes" rows={3} placeholder="Optional notes..." /></div>
            <DialogFooter><Button type="button" variant="outline" onClick={() => setOpenAdd(false)}>Cancel</Button><Button type="submit">Save Payment</Button></DialogFooter>
          </form>
        </DialogContent>
      </Dialog>
    </div>
  );
}
