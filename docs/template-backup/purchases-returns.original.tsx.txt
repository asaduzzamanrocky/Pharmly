"use client";

import { useState } from "react";
import { cn, formatCurrency, formatDate } from "@/lib/utils";
import { Button } from "@/components/ui/button";
import { Plus, Search, Download, Eye, ChevronLeft, ChevronRight, Edit, Trash2 } from "lucide-react";
import ActionMenu from "@/components/ui/action-menu";
import { Dialog, DialogContent, DialogHeader, DialogTitle, DialogFooter } from "@/components/ui/dialog";
import { Input } from "@/components/ui/input";
import { Label } from "@/components/ui/label";
import { Textarea } from "@/components/ui/textarea";
import { toast } from "sonner";

interface PurchaseReturn {
  id: string;
  returnNumber: string;
  purchaseNumber: string;
  supplierName: string;
  medicineName: string;
  quantity: number;
  reason: string;
  refundAmount: number;
  status: string;
  date: string;
}

const demoReturns: PurchaseReturn[] = [
  { id: "1", returnNumber: "PR-2024-001", purchaseNumber: "PUR-2024-001", supplierName: "PharmaCorp Distribution", medicineName: "Amoxicillin 250mg", quantity: 20, reason: "Damaged packaging", refundAmount: 170.00, status: "approved", date: "2024-12-14" },
  { id: "2", returnNumber: "PR-2024-002", purchaseNumber: "PUR-2024-002", supplierName: "GlobalMed Supply", medicineName: "Paracetamol Syrup", quantity: 15, reason: "Wrong batch received", refundAmount: 75.00, status: "pending", date: "2024-12-13" },
  { id: "3", returnNumber: "PR-2024-003", purchaseNumber: "PUR-2024-003", supplierName: "HealthFirst Pharmacy", medicineName: "Ibuprofen 400mg", quantity: 30, reason: "Expired on delivery", refundAmount: 120.00, status: "approved", date: "2024-12-12" },
  { id: "4", returnNumber: "PR-2024-004", purchaseNumber: "PUR-2024-004", supplierName: "MediCare Distributors", medicineName: "Cetirizine 10mg", quantity: 10, reason: "Defective units", refundAmount: 45.00, status: "rejected", date: "2024-12-11" },
  { id: "5", returnNumber: "PR-2024-005", purchaseNumber: "PUR-2024-005", supplierName: "PharmaCorp Distribution", medicineName: "Metformin 500mg", quantity: 25, reason: "Excess quantity delivered", refundAmount: 250.00, status: "completed", date: "2024-12-10" },
];

const statusColors: Record<string, string> = {
  pending: "bg-warning/10 text-warning border-warning/20",
  approved: "bg-info/10 text-info border-info/20",
  completed: "bg-success/10 text-success border-success/20",
  rejected: "bg-destructive/10 text-destructive border-destructive/20",
};

export default function PurchaseReturnsPage() {
  const [search, setSearch] = useState("");
  const [statusFilter, setStatusFilter] = useState("all");
  const [currentPage, setCurrentPage] = useState(1);
  const [openMenu, setOpenMenu] = useState<string | null>(null);
  const [openAdd, setOpenAdd] = useState(false);
  const [viewItem, setViewItem] = useState<PurchaseReturn | null>(null);
  const [editItem, setEditItem] = useState<PurchaseReturn | null>(null);
  const [deleteItem, setDeleteItem] = useState<PurchaseReturn | null>(null);
  const itemsPerPage = 8;

  const handleSubmit = (e: React.FormEvent<HTMLFormElement>) => {
    e.preventDefault();
    toast.success("Return created successfully!");
    setOpenAdd(false);
  };

  const filtered = demoReturns.filter((r) => {
    const matchSearch =
      r.returnNumber.toLowerCase().includes(search.toLowerCase()) ||
      r.medicineName.toLowerCase().includes(search.toLowerCase()) ||
      r.supplierName.toLowerCase().includes(search.toLowerCase());
    const matchStatus = statusFilter === "all" || r.status === statusFilter;
    return matchSearch && matchStatus;
  });

  const totalPages = Math.ceil(filtered.length / itemsPerPage);
  const paginated = filtered.slice((currentPage - 1) * itemsPerPage, currentPage * itemsPerPage);
  const totalRefunds = filtered.reduce((sum, r) => sum + r.refundAmount, 0);

  return (
    <div className="space-y-6">
      <div className="flex flex-col sm:flex-row sm:items-center sm:justify-between gap-4">
        <div>
          <h1 className="text-2xl font-bold text-foreground">Purchase Returns</h1>
          <p className="text-muted-foreground mt-1">Manage returned purchases and refunds ({filtered.length} returns)</p>
        </div>
        <div className="flex gap-2">
          <Button variant="outline"><Download className="h-4 w-4 mr-2" /> Export</Button>
          <Button onClick={() => setOpenAdd(true)}><Plus className="h-4 w-4 mr-2" /> New Return</Button>
        </div>
      </div>

      <div className="grid grid-cols-1 sm:grid-cols-3 gap-4">
        <div className="bg-card rounded-xl border border-border p-4"><p className="text-xs font-medium text-muted-foreground">Total Returns</p><p className="text-2xl font-bold text-foreground mt-1">{demoReturns.length}</p></div>
        <div className="bg-card rounded-xl border border-border p-4"><p className="text-xs font-medium text-muted-foreground">Total Refunds</p><p className="text-2xl font-bold text-success mt-1">{formatCurrency(totalRefunds)}</p></div>
        <div className="bg-card rounded-xl border border-border p-4"><p className="text-xs font-medium text-muted-foreground">Pending Approval</p><p className="text-2xl font-bold text-warning mt-1">{demoReturns.filter((r) => r.status === "pending").length}</p></div>
      </div>

      <div className="bg-card rounded-xl border border-border p-4">
        <div className="flex flex-col sm:flex-row gap-3">
          <div className="relative flex-1">
            <Search className="absolute left-3 top-1/2 -translate-y-1/2 h-4 w-4 text-muted-foreground" />
            <input type="text" placeholder="Search returns..." value={search} onChange={(e) => { setSearch(e.target.value); setCurrentPage(1); }} className="w-full pl-9 pr-4 py-2.5 rounded-lg border border-border bg-background text-sm focus:outline-none focus:ring-2 focus:ring-accent/30 focus:border-accent transition-all" />
          </div>
          <select value={statusFilter} onChange={(e) => { setStatusFilter(e.target.value); setCurrentPage(1); }} className="px-3 py-2.5 rounded-lg border border-border bg-background text-sm">
            <option value="all">All Status</option><option value="pending">Pending</option><option value="approved">Approved</option><option value="completed">Completed</option><option value="rejected">Rejected</option>
          </select>
        </div>
      </div>

      <div className="bg-card rounded-xl border border-border overflow-hidden">
        <div className="overflow-x-auto">
          <table className="w-full">
            <thead><tr className="border-b border-border">
              <th className="text-left text-xs font-medium text-muted-foreground uppercase tracking-wider px-5 py-3">Return #</th>
              <th className="text-left text-xs font-medium text-muted-foreground uppercase tracking-wider px-5 py-3">Medicine</th>
              <th className="text-left text-xs font-medium text-muted-foreground uppercase tracking-wider px-5 py-3 hidden md:table-cell">Supplier</th>
              <th className="text-center text-xs font-medium text-muted-foreground uppercase tracking-wider px-5 py-3">Qty</th>
              <th className="text-right text-xs font-medium text-muted-foreground uppercase tracking-wider px-5 py-3 hidden sm:table-cell">Refund</th>
              <th className="text-center text-xs font-medium text-muted-foreground uppercase tracking-wider px-5 py-3">Status</th>
              <th className="text-left text-xs font-medium text-muted-foreground uppercase tracking-wider px-5 py-3 hidden lg:table-cell">Date</th>
              <th className="text-right text-xs font-medium text-muted-foreground uppercase tracking-wider px-5 py-3">Actions</th>
            </tr></thead>
            <tbody className="divide-y divide-border">
              {paginated.map((r) => (
                <tr key={r.id} className="hover:bg-muted/30 transition-colors">
                  <td className="px-5 py-3.5"><span className="text-sm font-medium text-foreground">{r.returnNumber}</span></td>
                  <td className="px-5 py-3.5"><div><p className="text-sm font-medium text-foreground">{r.medicineName}</p><p className="text-xs text-muted-foreground truncate max-w-[180px]">{r.reason}</p></div></td>
                  <td className="px-5 py-3.5 hidden md:table-cell"><span className="text-sm text-foreground">{r.supplierName}</span></td>
                  <td className="px-5 py-3.5 text-center"><span className="text-sm font-semibold text-foreground">{r.quantity}</span></td>
                  <td className="px-5 py-3.5 text-right hidden sm:table-cell"><span className="text-sm font-semibold text-success">{formatCurrency(r.refundAmount)}</span></td>
                  <td className="px-5 py-3.5 text-center"><span className={cn("inline-flex items-center px-2.5 py-0.5 rounded-full text-xs font-medium border capitalize", statusColors[r.status])}>{r.status}</span></td>
                  <td className="px-5 py-3.5 hidden lg:table-cell"><span className="text-sm text-muted-foreground">{formatDate(r.date)}</span></td>
                  <td className="px-5 py-3.5 text-right">
                    <ActionMenu activeMenu={openMenu} menuId={r.id} setActiveMenu={setOpenMenu} items={[
                      { label: "View", icon: Eye, onClick: () => setViewItem(r) },
                      { label: "Edit", icon: Edit, onClick: () => setEditItem(r) },
                      { label: "Delete", icon: Trash2, onClick: () => setDeleteItem(r), destructive: true },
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
          <DialogHeader><DialogTitle>Return Details</DialogTitle></DialogHeader>
          {viewItem && (
            <div className="space-y-4">
              <div className="grid grid-cols-2 gap-4">
                <div><p className="text-xs text-muted-foreground">Return #</p><p className="text-sm font-semibold">{viewItem.returnNumber}</p></div>
                <div><p className="text-xs text-muted-foreground">Purchase #</p><p className="text-sm font-medium">{viewItem.purchaseNumber}</p></div>
                <div><p className="text-xs text-muted-foreground">Supplier</p><p className="text-sm font-medium">{viewItem.supplierName}</p></div>
                <div><p className="text-xs text-muted-foreground">Medicine</p><p className="text-sm font-medium">{viewItem.medicineName}</p></div>
                <div><p className="text-xs text-muted-foreground">Quantity</p><p className="text-sm font-semibold">{viewItem.quantity}</p></div>
                <div><p className="text-xs text-muted-foreground">Refund</p><p className="text-sm font-semibold text-success">{formatCurrency(viewItem.refundAmount)}</p></div>
                <div><p className="text-xs text-muted-foreground">Date</p><p className="text-sm font-medium">{formatDate(viewItem.date)}</p></div>
                <div><p className="text-xs text-muted-foreground">Status</p><p className="text-sm font-medium capitalize">{viewItem.status}</p></div>
              </div>
              <div><p className="text-xs text-muted-foreground mb-1">Reason</p><p className="text-sm bg-muted p-3 rounded-lg">{viewItem.reason}</p></div>
              <DialogFooter><Button variant="outline" onClick={() => setViewItem(null)}>Close</Button></DialogFooter>
            </div>
          )}
        </DialogContent>
      </Dialog>

      {/* Edit Dialog */}
      <Dialog open={!!editItem} onOpenChange={() => setEditItem(null)}>
        <DialogContent>
          <DialogHeader><DialogTitle>Edit Return</DialogTitle></DialogHeader>
          {editItem && (
            <form onSubmit={(e) => { e.preventDefault(); toast.success("Return updated!"); setEditItem(null); }}>
              <div className="grid grid-cols-2 gap-4 py-4">
                <div><Label>Medicine</Label><Input defaultValue={editItem.medicineName} required /></div>
                <div><Label>Quantity</Label><Input type="number" defaultValue={editItem.quantity} required /></div>
                <div className="col-span-2"><Label>Reason</Label><Textarea defaultValue={editItem.reason} rows={3} required /></div>
              </div>
              <DialogFooter><Button type="button" variant="outline" onClick={() => setEditItem(null)}>Cancel</Button><Button type="submit">Update</Button></DialogFooter>
            </form>
          )}
        </DialogContent>
      </Dialog>

      {/* Delete Dialog */}
      <Dialog open={!!deleteItem} onOpenChange={() => setDeleteItem(null)}>
        <DialogContent>
          <DialogHeader><DialogTitle>Delete Return</DialogTitle></DialogHeader>
          {deleteItem && (
            <div className="space-y-4">
              <p className="text-sm text-muted-foreground">Are you sure you want to delete <span className="font-semibold text-foreground">{deleteItem.returnNumber}</span>?</p>
              <DialogFooter><Button variant="outline" onClick={() => setDeleteItem(null)}>Cancel</Button><Button variant="destructive" onClick={() => { toast.success("Return deleted!"); setDeleteItem(null); }}>Delete</Button></DialogFooter>
            </div>
          )}
        </DialogContent>
      </Dialog>

      {/* Add Dialog */}
      <Dialog open={openAdd} onOpenChange={setOpenAdd}>
        <DialogContent className="max-w-2xl">
          <DialogHeader><DialogTitle>Create New Return</DialogTitle></DialogHeader>
          <form onSubmit={handleSubmit} className="space-y-4">
            <div className="grid grid-cols-1 sm:grid-cols-2 gap-4">
              <div className="space-y-1.5"><Label>Purchase Number</Label><Input name="purchaseNumber" required placeholder="e.g. PUR-2024-001" /></div>
              <div className="space-y-1.5"><Label>Supplier</Label>
                <select name="supplierName" className="w-full px-3 py-2.5 rounded-lg border border-border bg-background text-sm focus:outline-none focus:ring-2 focus:ring-accent/30">
                  <option value="PharmaCorp Distribution">PharmaCorp Distribution</option><option value="GlobalMed Supply">GlobalMed Supply</option><option value="HealthFirst Pharmacy">HealthFirst Pharmacy</option><option value="MediCare Distributors">MediCare Distributors</option>
                </select>
              </div>
              <div className="space-y-1.5"><Label>Medicine Name</Label><Input name="medicineName" required placeholder="Enter medicine name" /></div>
              <div className="space-y-1.5"><Label>Quantity</Label><Input name="quantity" type="number" required placeholder="0" /></div>
            </div>
            <div className="space-y-1.5"><Label>Reason</Label><Textarea name="reason" rows={3} required placeholder="Enter reason for return..." /></div>
            <DialogFooter><Button type="button" variant="outline" onClick={() => setOpenAdd(false)}>Cancel</Button><Button type="submit">Create Return</Button></DialogFooter>
          </form>
        </DialogContent>
      </Dialog>
    </div>
  );
}
