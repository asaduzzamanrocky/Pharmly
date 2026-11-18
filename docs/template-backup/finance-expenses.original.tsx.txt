"use client";

import { useState } from "react";
import { cn, formatCurrency, formatDate } from "@/lib/utils";
import { Button } from "@/components/ui/button";
import { Plus, Search, Download, ChevronLeft, ChevronRight, Eye, Edit, Trash2 } from "lucide-react";
import ActionMenu from "@/components/ui/action-menu";
import { Dialog, DialogContent, DialogHeader, DialogTitle, DialogFooter } from "@/components/ui/dialog";
import { Input } from "@/components/ui/input";
import { Label } from "@/components/ui/label";
import { Textarea } from "@/components/ui/textarea";
import { toast } from "sonner";

interface Expense {
  id: string;
  expenseNumber: string;
  category: string;
  description: string;
  amount: number;
  paymentMethod: string;
  recordedBy: string;
  date: string;
  receiptAttached: boolean;
}

const demoExpenses: Expense[] = [
  { id: "1", expenseNumber: "EXP-2024-001", category: "Rent", description: "Monthly pharmacy rent - December", amount: 3500.00, paymentMethod: "Bank Transfer", recordedBy: "Admin", date: "2024-12-01", receiptAttached: true },
  { id: "2", expenseNumber: "EXP-2024-002", category: "Utilities", description: "Electricity bill - December", amount: 450.00, paymentMethod: "Online", recordedBy: "Sarah Wilson", date: "2024-12-05", receiptAttached: true },
  { id: "3", expenseNumber: "EXP-2024-003", category: "Salaries", description: "Staff salaries - December (half month)", amount: 4200.00, paymentMethod: "Bank Transfer", recordedBy: "Admin", date: "2024-12-15", receiptAttached: false },
  { id: "4", expenseNumber: "EXP-2024-004", category: "Maintenance", description: "AC repair and maintenance", amount: 280.00, paymentMethod: "Cash", recordedBy: "Mike Johnson", date: "2024-12-10", receiptAttached: true },
  { id: "5", expenseNumber: "EXP-2024-005", category: "Supplies", description: "Packaging materials and labels", amount: 150.00, paymentMethod: "Cash", recordedBy: "Sarah Wilson", date: "2024-12-08", receiptAttached: true },
  { id: "6", expenseNumber: "EXP-2024-006", category: "Insurance", description: "Pharmacy insurance premium - Q4", amount: 1200.00, paymentMethod: "Bank Transfer", recordedBy: "Admin", date: "2024-12-03", receiptAttached: true },
  { id: "7", expenseNumber: "EXP-2024-007", category: "Marketing", description: "Local newspaper advertisement", amount: 350.00, paymentMethod: "Online", recordedBy: "Admin", date: "2024-12-07", receiptAttached: false },
  { id: "8", expenseNumber: "EXP-2024-008", category: "Utilities", description: "Internet and phone bill - December", amount: 120.00, paymentMethod: "Online", recordedBy: "Sarah Wilson", date: "2024-12-06", receiptAttached: true },
];

const categories = ["All", "Rent", "Utilities", "Salaries", "Maintenance", "Supplies", "Insurance", "Marketing"];
const categoryColors: Record<string, string> = { Rent: "bg-primary/10 text-primary", Utilities: "bg-info/10 text-info", Salaries: "bg-success/10 text-success", Maintenance: "bg-warning/10 text-warning", Supplies: "bg-accent/20 text-accent-foreground", Insurance: "bg-destructive/10 text-destructive", Marketing: "bg-primary/10 text-primary" };

export default function ExpensesPage() {
  const [search, setSearch] = useState("");
  const [categoryFilter, setCategoryFilter] = useState("All");
  const [currentPage, setCurrentPage] = useState(1);
  const [openMenu, setOpenMenu] = useState<string | null>(null);
  const [openAdd, setOpenAdd] = useState(false);
  const [viewItem, setViewItem] = useState<Expense | null>(null);
  const [editItem, setEditItem] = useState<Expense | null>(null);
  const [deleteItem, setDeleteItem] = useState<Expense | null>(null);
  const itemsPerPage = 8;

  const handleSubmit = (e: React.FormEvent<HTMLFormElement>) => { e.preventDefault(); toast.success("Expense added successfully!"); setOpenAdd(false); };
  const filtered = demoExpenses.filter((e) => { const matchSearch = e.expenseNumber.toLowerCase().includes(search.toLowerCase()) || e.description.toLowerCase().includes(search.toLowerCase()); const matchCategory = categoryFilter === "All" || e.category === categoryFilter; return matchSearch && matchCategory; });
  const totalPages = Math.ceil(filtered.length / itemsPerPage);
  const paginated = filtered.slice((currentPage - 1) * itemsPerPage, currentPage * itemsPerPage);
  const totalExpenses = filtered.reduce((sum, e) => sum + e.amount, 0);

  return (
    <div className="space-y-6">
      <div className="flex flex-col sm:flex-row sm:items-center sm:justify-between gap-4">
        <div><h1 className="text-2xl font-bold text-foreground">Expenses</h1><p className="text-muted-foreground mt-1">Track and manage business expenses ({filtered.length} expenses)</p></div>
        <div className="flex gap-2"><Button variant="outline"><Download className="h-4 w-4 mr-2" /> Export</Button><Button onClick={() => setOpenAdd(true)}><Plus className="h-4 w-4 mr-2" /> Add Expense</Button></div>
      </div>
      <div className="grid grid-cols-1 sm:grid-cols-3 gap-4">
        <div className="bg-card rounded-xl border border-border p-4"><p className="text-xs font-medium text-muted-foreground">Total Expenses</p><p className="text-2xl font-bold text-destructive mt-1">{formatCurrency(totalExpenses)}</p></div>
        <div className="bg-card rounded-xl border border-border p-4"><p className="text-xs font-medium text-muted-foreground">This Month</p><p className="text-2xl font-bold text-foreground mt-1">{demoExpenses.length}</p></div>
        <div className="bg-card rounded-xl border border-border p-4"><p className="text-xs font-medium text-muted-foreground">Categories</p><p className="text-2xl font-bold text-foreground mt-1">{new Set(demoExpenses.map((e) => e.category)).size}</p></div>
      </div>
      <div className="bg-card rounded-xl border border-border p-4">
        <div className="flex flex-col sm:flex-row gap-3">
          <div className="relative flex-1"><Search className="absolute left-3 top-1/2 -translate-y-1/2 h-4 w-4 text-muted-foreground" /><input type="text" placeholder="Search expenses..." value={search} onChange={(e) => { setSearch(e.target.value); setCurrentPage(1); }} className="w-full pl-9 pr-4 py-2.5 rounded-lg border border-border bg-background text-sm focus:outline-none focus:ring-2 focus:ring-accent/30 focus:border-accent transition-all" /></div>
          <select value={categoryFilter} onChange={(e) => { setCategoryFilter(e.target.value); setCurrentPage(1); }} className="px-3 py-2.5 rounded-lg border border-border bg-background text-sm">{categories.map((c) => (<option key={c} value={c}>{c}</option>))}</select>
        </div>
      </div>
      <div className="bg-card rounded-xl border border-border overflow-hidden">
        <div className="overflow-x-auto">
          <table className="w-full">
            <thead><tr className="border-b border-border">
              <th className="text-left text-xs font-medium text-muted-foreground uppercase tracking-wider px-5 py-3">Expense #</th>
              <th className="text-left text-xs font-medium text-muted-foreground uppercase tracking-wider px-5 py-3">Description</th>
              <th className="text-center text-xs font-medium text-muted-foreground uppercase tracking-wider px-5 py-3 hidden md:table-cell">Category</th>
              <th className="text-right text-xs font-medium text-muted-foreground uppercase tracking-wider px-5 py-3">Amount</th>
              <th className="text-center text-xs font-medium text-muted-foreground uppercase tracking-wider px-5 py-3 hidden sm:table-cell">Method</th>
              <th className="text-left text-xs font-medium text-muted-foreground uppercase tracking-wider px-5 py-3 hidden lg:table-cell">Date</th>
              <th className="text-right text-xs font-medium text-muted-foreground uppercase tracking-wider px-5 py-3">Actions</th>
            </tr></thead>
            <tbody className="divide-y divide-border">
              {paginated.map((e) => (
                <tr key={e.id} className="hover:bg-muted/30 transition-colors">
                  <td className="px-5 py-3.5"><span className="text-sm font-medium text-foreground">{e.expenseNumber}</span></td>
                  <td className="px-5 py-3.5"><div><p className="text-sm font-medium text-foreground">{e.description}</p><p className="text-xs text-muted-foreground">By {e.recordedBy}</p></div></td>
                  <td className="px-5 py-3.5 text-center hidden md:table-cell"><span className={cn("inline-flex items-center px-2.5 py-0.5 rounded-full text-xs font-medium", categoryColors[e.category])}>{e.category}</span></td>
                  <td className="px-5 py-3.5 text-right"><span className="text-sm font-semibold text-destructive">{formatCurrency(e.amount)}</span></td>
                  <td className="px-5 py-3.5 text-center hidden sm:table-cell"><span className="text-sm text-muted-foreground">{e.paymentMethod}</span></td>
                  <td className="px-5 py-3.5 hidden lg:table-cell"><span className="text-sm text-muted-foreground">{formatDate(e.date)}</span></td>
                  <td className="px-5 py-3.5 text-right">
                    <ActionMenu activeMenu={openMenu} menuId={e.id} setActiveMenu={setOpenMenu} items={[
                      { label: "View", icon: Eye, onClick: () => setViewItem(e) },
                      { label: "Edit", icon: Edit, onClick: () => setEditItem(e) },
                      { label: "Delete", icon: Trash2, onClick: () => setDeleteItem(e), destructive: true },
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
            {Array.from({ length: totalPages }, (_, i) => i + 1).map((page) => (<button key={page} onClick={() => setCurrentPage(page)} className={cn("w-8 h-8 rounded-lg text-sm font-medium transition-colors", currentPage === page ? "bg-accent text-accent-foreground" : "hover:bg-muted text-foreground")}>{page}</button>))}
            <button onClick={() => setCurrentPage(Math.min(totalPages, currentPage + 1))} disabled={currentPage === totalPages} className="p-2 rounded-lg hover:bg-muted disabled:opacity-50"><ChevronRight className="h-4 w-4" /></button>
          </div>
        </div>
      </div>

      {/* View Dialog */}
      <Dialog open={!!viewItem} onOpenChange={() => setViewItem(null)}>
        <DialogContent>
          <DialogHeader><DialogTitle>Expense Details</DialogTitle></DialogHeader>
          {viewItem && (
            <div className="space-y-4">
              <div className="grid grid-cols-2 gap-4">
                <div><p className="text-xs text-muted-foreground">Expense #</p><p className="text-sm font-semibold">{viewItem.expenseNumber}</p></div>
                <div><p className="text-xs text-muted-foreground">Category</p><p className="text-sm font-medium">{viewItem.category}</p></div>
                <div className="col-span-2"><p className="text-xs text-muted-foreground">Description</p><p className="text-sm font-medium">{viewItem.description}</p></div>
                <div><p className="text-xs text-muted-foreground">Amount</p><p className="text-sm font-semibold text-destructive">{formatCurrency(viewItem.amount)}</p></div>
                <div><p className="text-xs text-muted-foreground">Payment Method</p><p className="text-sm font-medium">{viewItem.paymentMethod}</p></div>
                <div><p className="text-xs text-muted-foreground">Recorded By</p><p className="text-sm font-medium">{viewItem.recordedBy}</p></div>
                <div><p className="text-xs text-muted-foreground">Date</p><p className="text-sm font-medium">{formatDate(viewItem.date)}</p></div>
              </div>
              <DialogFooter><Button variant="outline" onClick={() => setViewItem(null)}>Close</Button></DialogFooter>
            </div>
          )}
        </DialogContent>
      </Dialog>

      {/* Edit Dialog */}
      <Dialog open={!!editItem} onOpenChange={() => setEditItem(null)}>
        <DialogContent>
          <DialogHeader><DialogTitle>Edit Expense</DialogTitle></DialogHeader>
          {editItem && (
            <form onSubmit={(e) => { e.preventDefault(); toast.success("Expense updated!"); setEditItem(null); }}>
              <div className="space-y-4 py-4">
                <div><Label>Description</Label><Input defaultValue={editItem.description} required /></div>
                <div className="grid grid-cols-2 gap-4">
                  <div><Label>Category</Label><select defaultValue={editItem.category} className="w-full px-3 py-2.5 rounded-lg border border-border bg-background text-sm focus:outline-none focus:ring-2 focus:ring-accent/30">{categories.filter(c => c !== "All").map((c) => <option key={c} value={c}>{c}</option>)}</select></div>
                  <div><Label>Amount</Label><Input type="number" step="0.01" defaultValue={editItem.amount} required /></div>
                  <div><Label>Payment Method</Label><select defaultValue={editItem.paymentMethod} className="w-full px-3 py-2.5 rounded-lg border border-border bg-background text-sm focus:outline-none focus:ring-2 focus:ring-accent/30"><option value="Cash">Cash</option><option value="Bank Transfer">Bank Transfer</option><option value="Online">Online</option></select></div>
                </div>
              </div>
              <DialogFooter><Button type="button" variant="outline" onClick={() => setEditItem(null)}>Cancel</Button><Button type="submit">Update</Button></DialogFooter>
            </form>
          )}
        </DialogContent>
      </Dialog>

      {/* Delete Dialog */}
      <Dialog open={!!deleteItem} onOpenChange={() => setDeleteItem(null)}>
        <DialogContent>
          <DialogHeader><DialogTitle>Delete Expense</DialogTitle></DialogHeader>
          {deleteItem && (
            <div className="space-y-4">
              <p className="text-sm text-muted-foreground">Are you sure you want to delete <span className="font-semibold text-foreground">{deleteItem.expenseNumber}</span>?</p>
              <DialogFooter><Button variant="outline" onClick={() => setDeleteItem(null)}>Cancel</Button><Button variant="destructive" onClick={() => { toast.success("Expense deleted!"); setDeleteItem(null); }}>Delete</Button></DialogFooter>
            </div>
          )}
        </DialogContent>
      </Dialog>

      {/* Add Dialog */}
      <Dialog open={openAdd} onOpenChange={setOpenAdd}>
        <DialogContent className="max-w-2xl">
          <DialogHeader><DialogTitle>Add New Expense</DialogTitle></DialogHeader>
          <form onSubmit={handleSubmit} className="space-y-4">
            <div className="grid grid-cols-1 sm:grid-cols-2 gap-4">
              <div className="space-y-1.5"><Label>Category</Label><select name="category" className="w-full px-3 py-2.5 rounded-lg border border-border bg-background text-sm focus:outline-none focus:ring-2 focus:ring-accent/30">{categories.filter(c => c !== "All").map((c) => <option key={c} value={c}>{c}</option>)}</select></div>
              <div className="space-y-1.5"><Label>Amount</Label><Input name="amount" type="number" step="0.01" required placeholder="0.00" /></div>
              <div className="space-y-1.5"><Label>Payment Method</Label><select name="paymentMethod" className="w-full px-3 py-2.5 rounded-lg border border-border bg-background text-sm focus:outline-none focus:ring-2 focus:ring-accent/30"><option value="Cash">Cash</option><option value="Bank Transfer">Bank Transfer</option><option value="Online">Online</option></select></div>
              <div className="space-y-1.5"><Label>Date</Label><Input name="date" type="date" required /></div>
            </div>
            <div className="space-y-1.5"><Label>Description</Label><Textarea name="description" rows={3} required placeholder="Enter expense description..." /></div>
            <DialogFooter><Button type="button" variant="outline" onClick={() => setOpenAdd(false)}>Cancel</Button><Button type="submit">Save Expense</Button></DialogFooter>
          </form>
        </DialogContent>
      </Dialog>
    </div>
  );
}
