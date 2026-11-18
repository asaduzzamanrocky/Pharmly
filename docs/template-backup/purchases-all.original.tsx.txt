"use client";

import { useState } from "react";
import { cn, formatCurrency, formatDate } from "@/lib/utils";
import { Button } from "@/components/ui/button";
import { Search, Download, Eye, ChevronLeft, ChevronRight, Edit, Trash2 } from "lucide-react";
import ActionMenu from "@/components/ui/action-menu";
import { Dialog, DialogContent, DialogHeader, DialogTitle, DialogFooter } from "@/components/ui/dialog";
import { Input } from "@/components/ui/input";
import { Label } from "@/components/ui/label";
import { toast } from "sonner";

interface Purchase {
  id: string;
  purchaseNumber: string;
  supplierName: string;
  invoiceNumber: string;
  date: string;
  items: number;
  subtotal: number;
  tax: number;
  total: number;
  paymentStatus: string;
  receiveStatus: string;
}

const demoPurchases: Purchase[] = [
  { id: "1", purchaseNumber: "PUR-2024-001", supplierName: "PharmaCorp Distribution", invoiceNumber: "INV-PC-2024-001", date: "2024-12-15", items: 12, subtotal: 7727.27, tax: 772.73, total: 8500.00, paymentStatus: "paid", receiveStatus: "received" },
  { id: "2", purchaseNumber: "PUR-2024-002", supplierName: "GlobalMed Supply", invoiceNumber: "INV-GM-2024-002", date: "2024-12-14", items: 8, subtotal: 4727.73, tax: 472.77, total: 5200.50, paymentStatus: "partial", receiveStatus: "partial" },
  { id: "3", purchaseNumber: "PUR-2024-003", supplierName: "HealthFirst Pharmacy", invoiceNumber: "INV-HF-2024-003", date: "2024-12-13", items: 15, subtotal: 11181.82, tax: 1118.18, total: 12300.00, paymentStatus: "unpaid", receiveStatus: "pending" },
  { id: "4", purchaseNumber: "PUR-2024-004", supplierName: "MediCare Distributors", invoiceNumber: "INV-MC-2024-004", date: "2024-12-12", items: 6, subtotal: 3090.91, tax: 309.09, total: 3400.00, paymentStatus: "unpaid", receiveStatus: "pending" },
  { id: "5", purchaseNumber: "PUR-2024-005", supplierName: "PharmaCorp Distribution", invoiceNumber: "INV-PC-2024-005", date: "2024-12-11", items: 10, subtotal: 7090.91, tax: 709.09, total: 7800.00, paymentStatus: "paid", receiveStatus: "received" },
  { id: "6", purchaseNumber: "PUR-2024-006", supplierName: "GlobalMed Supply", invoiceNumber: "INV-GM-2024-006", date: "2024-12-10", items: 5, subtotal: 2272.73, tax: 227.27, total: 2500.00, paymentStatus: "paid", receiveStatus: "received" },
  { id: "7", purchaseNumber: "PUR-2024-007", supplierName: "NutriPharm Supplies", invoiceNumber: "INV-NP-2024-007", date: "2024-12-09", items: 8, subtotal: 4090.91, tax: 409.09, total: 4500.00, paymentStatus: "partial", receiveStatus: "received" },
];

const paymentColors: Record<string, string> = {
  paid: "bg-success/10 text-success border-success/20",
  partial: "bg-warning/10 text-warning border-warning/20",
  unpaid: "bg-destructive/10 text-destructive border-destructive/20",
};

const receiveColors: Record<string, string> = {
  received: "bg-success/10 text-success border-success/20",
  partial: "bg-warning/10 text-warning border-warning/20",
  pending: "bg-info/10 text-info border-info/20",
};

export default function AllPurchasesPage() {
  const [search, setSearch] = useState("");
  const [statusFilter, setStatusFilter] = useState("all");
  const [currentPage, setCurrentPage] = useState(1);
  const [openMenu, setOpenMenu] = useState<string | null>(null);
  const [viewItem, setViewItem] = useState<Purchase | null>(null);
  const [editItem, setEditItem] = useState<Purchase | null>(null);
  const [deleteItem, setDeleteItem] = useState<Purchase | null>(null);
  const itemsPerPage = 8;

  const filtered = demoPurchases.filter((p) => {
    const matchSearch =
      p.purchaseNumber.toLowerCase().includes(search.toLowerCase()) ||
      p.supplierName.toLowerCase().includes(search.toLowerCase()) ||
      p.invoiceNumber.toLowerCase().includes(search.toLowerCase());
    const matchStatus = statusFilter === "all" || p.paymentStatus === statusFilter;
    return matchSearch && matchStatus;
  });

  const totalPages = Math.ceil(filtered.length / itemsPerPage);
  const paginated = filtered.slice((currentPage - 1) * itemsPerPage, currentPage * itemsPerPage);
  const totalAmount = filtered.reduce((sum, p) => sum + p.total, 0);

  return (
    <div className="space-y-6">
      <div className="flex flex-col sm:flex-row sm:items-center sm:justify-between gap-4">
        <div>
          <h1 className="text-2xl font-bold text-foreground">All Purchases</h1>
          <p className="text-muted-foreground mt-1">View and manage all purchase records ({filtered.length} purchases)</p>
        </div>
        <div className="flex gap-2">
          <Button variant="outline"><Download className="h-4 w-4 mr-2" /> Export</Button>
        </div>
      </div>

      <div className="grid grid-cols-1 sm:grid-cols-3 gap-4">
        <div className="bg-card rounded-xl border border-border p-4"><p className="text-xs font-medium text-muted-foreground">Total Purchases</p><p className="text-2xl font-bold text-foreground mt-1">{formatCurrency(totalAmount)}</p></div>
        <div className="bg-card rounded-xl border border-border p-4"><p className="text-xs font-medium text-muted-foreground">Paid</p><p className="text-2xl font-bold text-success mt-1">{demoPurchases.filter((p) => p.paymentStatus === "paid").length}</p></div>
        <div className="bg-card rounded-xl border border-border p-4"><p className="text-xs font-medium text-muted-foreground">Unpaid</p><p className="text-2xl font-bold text-destructive mt-1">{demoPurchases.filter((p) => p.paymentStatus === "unpaid").length}</p></div>
      </div>

      <div className="bg-card rounded-xl border border-border p-4">
        <div className="flex flex-col sm:flex-row gap-3">
          <div className="relative flex-1">
            <Search className="absolute left-3 top-1/2 -translate-y-1/2 h-4 w-4 text-muted-foreground" />
            <input type="text" placeholder="Search by purchase #, supplier, or invoice..." value={search} onChange={(e) => { setSearch(e.target.value); setCurrentPage(1); }} className="w-full pl-9 pr-4 py-2.5 rounded-lg border border-border bg-background text-sm focus:outline-none focus:ring-2 focus:ring-accent/30 focus:border-accent transition-all" />
          </div>
          <select value={statusFilter} onChange={(e) => { setStatusFilter(e.target.value); setCurrentPage(1); }} className="px-3 py-2.5 rounded-lg border border-border bg-background text-sm">
            <option value="all">All Status</option><option value="paid">Paid</option><option value="partial">Partial</option><option value="unpaid">Unpaid</option>
          </select>
        </div>
      </div>

      <div className="bg-card rounded-xl border border-border overflow-hidden">
        <div className="overflow-x-auto">
          <table className="w-full">
            <thead><tr className="border-b border-border">
              <th className="text-left text-xs font-medium text-muted-foreground uppercase tracking-wider px-5 py-3">Purchase #</th>
              <th className="text-left text-xs font-medium text-muted-foreground uppercase tracking-wider px-5 py-3">Supplier</th>
              <th className="text-left text-xs font-medium text-muted-foreground uppercase tracking-wider px-5 py-3 hidden md:table-cell">Invoice</th>
              <th className="text-left text-xs font-medium text-muted-foreground uppercase tracking-wider px-5 py-3 hidden lg:table-cell">Date</th>
              <th className="text-center text-xs font-medium text-muted-foreground uppercase tracking-wider px-5 py-3 hidden sm:table-cell">Items</th>
              <th className="text-right text-xs font-medium text-muted-foreground uppercase tracking-wider px-5 py-3">Total</th>
              <th className="text-center text-xs font-medium text-muted-foreground uppercase tracking-wider px-5 py-3">Payment</th>
              <th className="text-center text-xs font-medium text-muted-foreground uppercase tracking-wider px-5 py-3 hidden sm:table-cell">Receive</th>
              <th className="text-right text-xs font-medium text-muted-foreground uppercase tracking-wider px-5 py-3">Actions</th>
            </tr></thead>
            <tbody className="divide-y divide-border">
              {paginated.map((p) => (
                <tr key={p.id} className="hover:bg-muted/30 transition-colors">
                  <td className="px-5 py-3.5"><span className="text-sm font-medium text-foreground">{p.purchaseNumber}</span></td>
                  <td className="px-5 py-3.5"><span className="text-sm text-foreground">{p.supplierName}</span></td>
                  <td className="px-5 py-3.5 hidden md:table-cell"><span className="text-sm font-mono text-muted-foreground">{p.invoiceNumber}</span></td>
                  <td className="px-5 py-3.5 hidden lg:table-cell"><span className="text-sm text-muted-foreground">{formatDate(p.date)}</span></td>
                  <td className="px-5 py-3.5 text-center hidden sm:table-cell"><span className="text-sm text-foreground">{p.items}</span></td>
                  <td className="px-5 py-3.5 text-right"><span className="text-sm font-semibold text-foreground">{formatCurrency(p.total)}</span></td>
                  <td className="px-5 py-3.5 text-center"><span className={cn("inline-flex items-center px-2.5 py-0.5 rounded-full text-xs font-medium border capitalize", paymentColors[p.paymentStatus])}>{p.paymentStatus}</span></td>
                  <td className="px-5 py-3.5 text-center hidden sm:table-cell"><span className={cn("inline-flex items-center px-2.5 py-0.5 rounded-full text-xs font-medium border capitalize", receiveColors[p.receiveStatus])}>{p.receiveStatus}</span></td>
                  <td className="px-5 py-3.5 text-right">
                    <ActionMenu activeMenu={openMenu} menuId={p.id} setActiveMenu={setOpenMenu} items={[
                      { label: "View", icon: Eye, onClick: () => setViewItem(p) },
                      { label: "Edit", icon: Edit, onClick: () => setEditItem(p) },
                      { label: "Delete", icon: Trash2, onClick: () => setDeleteItem(p), destructive: true },
                    ]} />
                  </td>
                </tr>
              ))}
            </tbody>
          </table>
        </div>
        <div className="flex items-center justify-between px-5 py-3 border-t border-border">
          <p className="text-sm text-muted-foreground">Showing {(currentPage - 1) * itemsPerPage + 1} to {Math.min(currentPage * itemsPerPage, filtered.length)} of {filtered.length}</p>
          <div className="flex items-center gap-1">
            <button onClick={() => setCurrentPage(Math.max(1, currentPage - 1))} disabled={currentPage === 1} className="p-2 rounded-lg hover:bg-muted disabled:opacity-50"><ChevronLeft className="h-4 w-4" /></button>
            {Array.from({ length: totalPages }, (_, i) => i + 1).map((page) => (
              <button key={page} onClick={() => setCurrentPage(page)} className={cn("w-8 h-8 rounded-lg text-sm font-medium transition-colors", currentPage === page ? "bg-accent text-accent-foreground" : "hover:bg-muted text-foreground")}>{page}</button>
            ))}
            <button onClick={() => setCurrentPage(Math.min(totalPages, currentPage + 1))} disabled={currentPage === totalPages} className="p-2 rounded-lg hover:bg-muted disabled:opacity-50"><ChevronRight className="h-4 w-4" /></button>
          </div>
        </div>
      </div>

      {/* View Dialog */}
      <Dialog open={!!viewItem} onOpenChange={() => setViewItem(null)}>
        <DialogContent>
          <DialogHeader><DialogTitle>Purchase Details</DialogTitle></DialogHeader>
          {viewItem && (
            <div className="space-y-4">
              <div className="grid grid-cols-2 gap-4">
                <div><p className="text-xs text-muted-foreground">Purchase #</p><p className="text-sm font-semibold">{viewItem.purchaseNumber}</p></div>
                <div><p className="text-xs text-muted-foreground">Supplier</p><p className="text-sm font-medium">{viewItem.supplierName}</p></div>
                <div><p className="text-xs text-muted-foreground">Invoice #</p><p className="text-sm font-mono">{viewItem.invoiceNumber}</p></div>
                <div><p className="text-xs text-muted-foreground">Date</p><p className="text-sm font-medium">{formatDate(viewItem.date)}</p></div>
                <div><p className="text-xs text-muted-foreground">Items</p><p className="text-sm font-semibold">{viewItem.items}</p></div>
                <div><p className="text-xs text-muted-foreground">Payment Status</p><p className="text-sm font-medium capitalize">{viewItem.paymentStatus}</p></div>
                <div><p className="text-xs text-muted-foreground">Subtotal</p><p className="text-sm font-medium">{formatCurrency(viewItem.subtotal)}</p></div>
                <div><p className="text-xs text-muted-foreground">Tax</p><p className="text-sm font-medium">{formatCurrency(viewItem.tax)}</p></div>
              </div>
              <div className="border-t border-border pt-4"><p className="text-xs text-muted-foreground">Total</p><p className="text-xl font-bold">{formatCurrency(viewItem.total)}</p></div>
              <DialogFooter><Button variant="outline" onClick={() => setViewItem(null)}>Close</Button></DialogFooter>
            </div>
          )}
        </DialogContent>
      </Dialog>

      {/* Edit Dialog */}
      <Dialog open={!!editItem} onOpenChange={() => setEditItem(null)}>
        <DialogContent>
          <DialogHeader><DialogTitle>Edit Purchase</DialogTitle></DialogHeader>
          {editItem && (
            <form onSubmit={(e) => { e.preventDefault(); toast.success("Purchase updated!"); setEditItem(null); }}>
              <div className="grid grid-cols-2 gap-4 py-4">
                <div><Label>Supplier</Label><Input defaultValue={editItem.supplierName} required /></div>
                <div><Label>Invoice #</Label><Input defaultValue={editItem.invoiceNumber} required /></div>
                <div><Label>Date</Label><Input type="date" defaultValue={editItem.date} required /></div>
                <div><Label>Total</Label><Input type="number" step="0.01" defaultValue={editItem.total} required /></div>
              </div>
              <DialogFooter><Button type="button" variant="outline" onClick={() => setEditItem(null)}>Cancel</Button><Button type="submit">Update</Button></DialogFooter>
            </form>
          )}
        </DialogContent>
      </Dialog>

      {/* Delete Dialog */}
      <Dialog open={!!deleteItem} onOpenChange={() => setDeleteItem(null)}>
        <DialogContent>
          <DialogHeader><DialogTitle>Delete Purchase</DialogTitle></DialogHeader>
          {deleteItem && (
            <div className="space-y-4">
              <p className="text-sm text-muted-foreground">Are you sure you want to delete <span className="font-semibold text-foreground">{deleteItem.purchaseNumber}</span>?</p>
              <DialogFooter><Button variant="outline" onClick={() => setDeleteItem(null)}>Cancel</Button><Button variant="destructive" onClick={() => { toast.success("Purchase deleted!"); setDeleteItem(null); }}>Delete</Button></DialogFooter>
            </div>
          )}
        </DialogContent>
      </Dialog>
    </div>
  );
}
