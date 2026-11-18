"use client";

import { useState } from "react";
import { cn, formatCurrency, formatDate } from "@/lib/utils";
import { Button } from "@/components/ui/button";
import { Plus, Search, Download, Eye, ChevronLeft, ChevronRight, MoreHorizontal, Package, Check, Clock, Truck } from "lucide-react";
import { Dialog, DialogContent, DialogHeader, DialogTitle, DialogFooter } from "@/components/ui/dialog";
import { Input } from "@/components/ui/input";
import { Label } from "@/components/ui/label";
import { Textarea } from "@/components/ui/textarea";
import { toast } from "sonner";

interface GoodsReceivedNote {
  id: string;
  grnNumber: string;
  purchaseNumber: string;
  supplierName: string;
  itemsReceived: number;
  totalItems: number;
  totalAmount: number;
  receivedBy: string;
  status: string;
  receivedDate: string;
  notes: string;
}

const demoGRN: GoodsReceivedNote[] = [
  { id: "1", grnNumber: "GRN-2024-001", purchaseNumber: "PUR-2024-001", supplierName: "PharmaCorp Distribution", itemsReceived: 12, totalItems: 12, totalAmount: 8500.00, receivedBy: "Sarah Wilson", status: "complete", receivedDate: "2024-12-15", notes: "All items verified and shelved" },
  { id: "2", grnNumber: "GRN-2024-002", purchaseNumber: "PUR-2024-002", supplierName: "GlobalMed Supply", itemsReceived: 5, totalItems: 8, totalAmount: 5200.50, receivedBy: "Mike Johnson", status: "partial", receivedDate: "2024-12-14", notes: "3 items pending delivery" },
  { id: "3", grnNumber: "GRN-2024-003", purchaseNumber: "PUR-2024-005", supplierName: "PharmaCorp Distribution", itemsReceived: 10, totalItems: 10, totalAmount: 7800.00, receivedBy: "Sarah Wilson", status: "complete", receivedDate: "2024-12-11", notes: "Bulk delivery - verified against PO" },
  { id: "4", grnNumber: "GRN-2024-004", purchaseNumber: "PUR-2024-006", supplierName: "GlobalMed Supply", itemsReceived: 5, totalItems: 5, totalAmount: 2500.00, receivedBy: "Admin", status: "complete", receivedDate: "2024-12-10", notes: "Quick delivery, all items checked" },
  { id: "5", grnNumber: "GRN-2024-005", purchaseNumber: "PUR-2024-007", supplierName: "NutriPharm Supplies", itemsReceived: 8, totalItems: 8, totalAmount: 4500.00, receivedBy: "Mike Johnson", status: "complete", receivedDate: "2024-12-09", notes: "Vitamin supplements - all verified" },
  { id: "6", grnNumber: "GRN-2024-006", purchaseNumber: "PUR-2024-003", supplierName: "HealthFirst Pharmacy", itemsReceived: 0, totalItems: 15, totalAmount: 12300.00, receivedBy: "", status: "pending", receivedDate: "", notes: "Awaiting delivery from supplier" },
];

const statusColors: Record<string, string> = {
  complete: "bg-success/10 text-success border-success/20",
  partial: "bg-warning/10 text-warning border-warning/20",
  pending: "bg-info/10 text-info border-info/20",
};

const statusIcons: Record<string, typeof Check> = {
  complete: Check,
  partial: Package,
  pending: Clock,
};

export default function GoodsReceivedPage() {
  const [search, setSearch] = useState("");
  const [statusFilter, setStatusFilter] = useState("all");
  const [currentPage, setCurrentPage] = useState(1);
  const [openAdd, setOpenAdd] = useState(false);
  const itemsPerPage = 8;

  const handleSubmit = (e: React.FormEvent<HTMLFormElement>) => {
    e.preventDefault();
    toast.success("GRN created successfully!");
    setOpenAdd(false);
  };

  const filtered = demoGRN.filter((g) => {
    const matchSearch =
      g.grnNumber.toLowerCase().includes(search.toLowerCase()) ||
      g.supplierName.toLowerCase().includes(search.toLowerCase()) ||
      g.purchaseNumber.toLowerCase().includes(search.toLowerCase());
    const matchStatus = statusFilter === "all" || g.status === statusFilter;
    return matchSearch && matchStatus;
  });

  const totalPages = Math.ceil(filtered.length / itemsPerPage);
  const paginated = filtered.slice((currentPage - 1) * itemsPerPage, currentPage * itemsPerPage);

  return (
    <div className="space-y-6">
      <div className="flex flex-col sm:flex-row sm:items-center sm:justify-between gap-4">
        <div>
          <h1 className="text-2xl font-bold text-foreground">Goods Received</h1>
          <p className="text-muted-foreground mt-1">Track incoming deliveries and verify received items ({filtered.length} GRNs)</p>
        </div>
        <div className="flex gap-2">
          <Button variant="outline"><Download className="h-4 w-4 mr-2" /> Export</Button>
          <Button onClick={() => setOpenAdd(true)}><Plus className="h-4 w-4 mr-2" /> New GRN</Button>
        </div>
      </div>

      <div className="grid grid-cols-1 sm:grid-cols-3 gap-4">
        <div className="bg-card rounded-xl border border-border p-4">
          <div className="flex items-center gap-3">
            <div className="w-10 h-10 rounded-lg bg-success/10 flex items-center justify-center"><Check className="h-5 w-5 text-success" /></div>
            <div><p className="text-xs font-medium text-muted-foreground">Completed</p><p className="text-2xl font-bold text-foreground">{demoGRN.filter((g) => g.status === "complete").length}</p></div>
          </div>
        </div>
        <div className="bg-card rounded-xl border border-border p-4">
          <div className="flex items-center gap-3">
            <div className="w-10 h-10 rounded-lg bg-warning/10 flex items-center justify-center"><Package className="h-5 w-5 text-warning" /></div>
            <div><p className="text-xs font-medium text-muted-foreground">Partial</p><p className="text-2xl font-bold text-foreground">{demoGRN.filter((g) => g.status === "partial").length}</p></div>
          </div>
        </div>
        <div className="bg-card rounded-xl border border-border p-4">
          <div className="flex items-center gap-3">
            <div className="w-10 h-10 rounded-lg bg-info/10 flex items-center justify-center"><Clock className="h-5 w-5 text-info" /></div>
            <div><p className="text-xs font-medium text-muted-foreground">Pending</p><p className="text-2xl font-bold text-foreground">{demoGRN.filter((g) => g.status === "pending").length}</p></div>
          </div>
        </div>
      </div>

      <div className="bg-card rounded-xl border border-border p-4">
        <div className="flex flex-col sm:flex-row gap-3">
          <div className="relative flex-1">
            <Search className="absolute left-3 top-1/2 -translate-y-1/2 h-4 w-4 text-muted-foreground" />
            <input type="text" placeholder="Search GRN, PO, or supplier..." value={search} onChange={(e) => { setSearch(e.target.value); setCurrentPage(1); }} className="w-full pl-9 pr-4 py-2.5 rounded-lg border border-border bg-background text-sm focus:outline-none focus:ring-2 focus:ring-accent/30 focus:border-accent transition-all" />
          </div>
          <select value={statusFilter} onChange={(e) => { setStatusFilter(e.target.value); setCurrentPage(1); }} className="px-3 py-2.5 rounded-lg border border-border bg-background text-sm">
            <option value="all">All Status</option>
            <option value="complete">Complete</option>
            <option value="partial">Partial</option>
            <option value="pending">Pending</option>
          </select>
        </div>
      </div>

      <div className="bg-card rounded-xl border border-border overflow-hidden">
        <div className="overflow-x-auto">
          <table className="w-full">
            <thead>
              <tr className="border-b border-border">
                <th className="text-left text-xs font-medium text-muted-foreground uppercase tracking-wider px-5 py-3">GRN #</th>
                <th className="text-left text-xs font-medium text-muted-foreground uppercase tracking-wider px-5 py-3">PO #</th>
                <th className="text-left text-xs font-medium text-muted-foreground uppercase tracking-wider px-5 py-3 hidden md:table-cell">Supplier</th>
                <th className="text-center text-xs font-medium text-muted-foreground uppercase tracking-wider px-5 py-3">Items</th>
                <th className="text-right text-xs font-medium text-muted-foreground uppercase tracking-wider px-5 py-3 hidden sm:table-cell">Amount</th>
                <th className="text-center text-xs font-medium text-muted-foreground uppercase tracking-wider px-5 py-3">Status</th>
                <th className="text-left text-xs font-medium text-muted-foreground uppercase tracking-wider px-5 py-3 hidden lg:table-cell">Received Date</th>
                <th className="text-right text-xs font-medium text-muted-foreground uppercase tracking-wider px-5 py-3">Actions</th>
              </tr>
            </thead>
            <tbody className="divide-y divide-border">
              {paginated.map((g) => {
                const StatusIcon = statusIcons[g.status];
                return (
                  <tr key={g.id} className="hover:bg-muted/30 transition-colors">
                    <td className="px-5 py-3.5"><span className="text-sm font-medium text-foreground">{g.grnNumber}</span></td>
                    <td className="px-5 py-3.5"><span className="text-sm font-mono text-muted-foreground">{g.purchaseNumber}</span></td>
                    <td className="px-5 py-3.5 hidden md:table-cell"><span className="text-sm text-foreground">{g.supplierName}</span></td>
                    <td className="px-5 py-3.5 text-center">
                      <div className="flex items-center justify-center gap-1">
                        <span className="text-sm font-semibold text-foreground">{g.itemsReceived}</span>
                        <span className="text-xs text-muted-foreground">/ {g.totalItems}</span>
                      </div>
                    </td>
                    <td className="px-5 py-3.5 text-right hidden sm:table-cell"><span className="text-sm font-semibold text-foreground">{formatCurrency(g.totalAmount)}</span></td>
                    <td className="px-5 py-3.5 text-center">
                      <span className={cn("inline-flex items-center gap-1 px-2.5 py-0.5 rounded-full text-xs font-medium border capitalize", statusColors[g.status])}>
                        <StatusIcon className="h-3 w-3" />
                        {g.status}
                      </span>
                    </td>
                    <td className="px-5 py-3.5 hidden lg:table-cell">
                      <span className="text-sm text-muted-foreground">{g.receivedDate ? formatDate(g.receivedDate) : "-"}</span>
                    </td>
                    <td className="px-5 py-3.5 text-right">
                      <button className="p-1 rounded-lg hover:bg-muted transition-colors"><Eye className="h-4 w-4 text-muted-foreground" /></button>
                    </td>
                  </tr>
                );
              })}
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

      <Dialog open={openAdd} onOpenChange={setOpenAdd}>
        <DialogContent className="max-w-2xl">
          <DialogHeader>
            <DialogTitle>Create New GRN</DialogTitle>
          </DialogHeader>
          <form onSubmit={handleSubmit} className="space-y-4">
            <div className="grid grid-cols-1 sm:grid-cols-2 gap-4">
              <div className="space-y-1.5">
                <Label>Purchase Number</Label>
                <Input name="purchaseNumber" required placeholder="e.g. PUR-2024-001" />
              </div>
              <div className="space-y-1.5">
                <Label>Supplier</Label>
                <select name="supplierName" className="w-full px-3 py-2.5 rounded-lg border border-border bg-background text-sm focus:outline-none focus:ring-2 focus:ring-accent/30">
                  <option value="PharmaCorp Distribution">PharmaCorp Distribution</option>
                  <option value="GlobalMed Supply">GlobalMed Supply</option>
                  <option value="HealthFirst Pharmacy">HealthFirst Pharmacy</option>
                </select>
              </div>
              <div className="space-y-1.5">
                <Label>Items Received</Label>
                <Input name="itemsReceived" type="number" required placeholder="0" />
              </div>
              <div className="space-y-1.5">
                <Label>Total Items</Label>
                <Input name="totalItems" type="number" required placeholder="0" />
              </div>
            </div>
            <div className="space-y-1.5">
              <Label>Notes</Label>
              <Textarea name="notes" rows={3} placeholder="Optional notes..." />
            </div>
            <DialogFooter>
              <Button type="button" variant="outline" onClick={() => setOpenAdd(false)}>Cancel</Button>
              <Button type="submit">Create GRN</Button>
            </DialogFooter>
          </form>
        </DialogContent>
      </Dialog>
    </div>
  );
}
