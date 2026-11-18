"use client";

import { useState } from "react";
import { cn, formatCurrency, formatDate } from "@/lib/utils";
import { Button } from "@/components/ui/button";
import { Dialog, DialogContent, DialogHeader, DialogTitle, DialogFooter } from "@/components/ui/dialog";
import { Input } from "@/components/ui/input";
import { Label } from "@/components/ui/label";
import { toast } from "sonner";
import { Plus, Search, Download, ChevronLeft, ChevronRight, Eye, Edit, Trash2, ArrowRight } from "lucide-react";
import ActionMenu from "@/components/ui/action-menu";

interface Transfer {
  id: string;
  transferNumber: string;
  medicineName: string;
  batchNumber: string;
  fromBranch: string;
  toBranch: string;
  quantity: number;
  status: string;
  requestedBy: string;
  date: string;
}

const demoTransfers: Transfer[] = [
  { id: "1", transferNumber: "TRF-2024-001", medicineName: "Amoxicillin 500mg", batchNumber: "BAT-2024-001", fromBranch: "Main Pharmacy", toBranch: "Downtown Branch", quantity: 50, status: "completed", requestedBy: "Sarah Wilson", date: "2024-12-15" },
  { id: "2", transferNumber: "TRF-2024-002", medicineName: "Paracetamol 500mg", batchNumber: "BAT-2024-002", fromBranch: "Downtown Branch", toBranch: "Main Pharmacy", quantity: 30, status: "in-transit", requestedBy: "Mike Johnson", date: "2024-12-14" },
  { id: "3", transferNumber: "TRF-2024-003", medicineName: "Metformin 500mg", batchNumber: "BAT-2024-004", fromBranch: "Main Pharmacy", toBranch: "Airport Branch", quantity: 25, status: "pending", requestedBy: "Sarah Wilson", date: "2024-12-13" },
  { id: "4", transferNumber: "TRF-2024-004", medicineName: "Cetirizine 10mg", batchNumber: "BAT-2024-006", fromBranch: "Airport Branch", toBranch: "Main Pharmacy", quantity: 40, status: "completed", requestedBy: "Admin", date: "2024-12-12" },
  { id: "5", transferNumber: "TRF-2024-005", medicineName: "Omeprazole 20mg", batchNumber: "BAT-2024-003", fromBranch: "Main Pharmacy", toBranch: "Downtown Branch", quantity: 15, status: "cancelled", requestedBy: "Mike Johnson", date: "2024-12-11" },
];

const statusColors: Record<string, string> = {
  pending: "bg-warning/10 text-warning border-warning/20",
  "in-transit": "bg-info/10 text-info border-info/20",
  completed: "bg-success/10 text-success border-success/20",
  cancelled: "bg-muted text-muted-foreground border-border",
};

export default function TransfersPage() {
  const [search, setSearch] = useState("");
  const [statusFilter, setStatusFilter] = useState("all");
  const [currentPage, setCurrentPage] = useState(1);
  const [openMenu, setOpenMenu] = useState<string | null>(null);
  const [openAdd, setOpenAdd] = useState(false);
  const [viewItem, setViewItem] = useState<Transfer | null>(null);
  const [editItem, setEditItem] = useState<Transfer | null>(null);
  const [deleteItem, setDeleteItem] = useState<Transfer | null>(null);
  const itemsPerPage = 8;

  const filtered = demoTransfers.filter((t) => {
    const matchSearch =
      t.medicineName.toLowerCase().includes(search.toLowerCase()) ||
      t.transferNumber.toLowerCase().includes(search.toLowerCase());
    const matchStatus = statusFilter === "all" || t.status === statusFilter;
    return matchSearch && matchStatus;
  });

  const handleSubmit = (e: React.FormEvent) => {
    e.preventDefault();
    toast.success("Transfer created successfully!");
    setOpenAdd(false);
  };

  const totalPages = Math.ceil(filtered.length / itemsPerPage);
  const paginated = filtered.slice((currentPage - 1) * itemsPerPage, currentPage * itemsPerPage);

  return (
    <div className="space-y-6">
      <div className="flex flex-col sm:flex-row sm:items-center sm:justify-between gap-4">
        <div>
          <h1 className="text-2xl font-bold text-foreground">Stock Transfers</h1>
          <p className="text-muted-foreground mt-1">Manage inter-branch medicine transfers ({filtered.length} transfers)</p>
        </div>
        <div className="flex gap-2">
          <Button variant="outline"><Download className="h-4 w-4 mr-2" /> Export</Button>
          <Button onClick={() => setOpenAdd(true)}><Plus className="h-4 w-4 mr-2" /> New Transfer</Button>
        </div>
      </div>

      <div className="bg-card rounded-xl border border-border p-4">
        <div className="flex flex-col sm:flex-row gap-3">
          <div className="relative flex-1">
            <Search className="absolute left-3 top-1/2 -translate-y-1/2 h-4 w-4 text-muted-foreground" />
            <input type="text" placeholder="Search transfers..." value={search} onChange={(e) => { setSearch(e.target.value); setCurrentPage(1); }} className="w-full pl-9 pr-4 py-2.5 rounded-lg border border-border bg-background text-sm focus:outline-none focus:ring-2 focus:ring-accent/30 focus:border-accent transition-all" />
          </div>
          <select value={statusFilter} onChange={(e) => { setStatusFilter(e.target.value); setCurrentPage(1); }} className="px-3 py-2.5 rounded-lg border border-border bg-background text-sm focus:outline-none focus:ring-2 focus:ring-accent/30">
            <option value="all">All Status</option>
            <option value="pending">Pending</option>
            <option value="in-transit">In Transit</option>
            <option value="completed">Completed</option>
            <option value="cancelled">Cancelled</option>
          </select>
        </div>
      </div>

      <div className="bg-card rounded-xl border border-border overflow-hidden">
        <div className="overflow-x-auto">
          <table className="w-full">
            <thead>
              <tr className="border-b border-border">
                <th className="text-left text-xs font-medium text-muted-foreground uppercase tracking-wider px-5 py-3">Transfer #</th>
                <th className="text-left text-xs font-medium text-muted-foreground uppercase tracking-wider px-5 py-3">Medicine</th>
                <th className="text-left text-xs font-medium text-muted-foreground uppercase tracking-wider px-5 py-3 hidden md:table-cell">Batch</th>
                <th className="text-left text-xs font-medium text-muted-foreground uppercase tracking-wider px-5 py-3 hidden lg:table-cell">Route</th>
                <th className="text-center text-xs font-medium text-muted-foreground uppercase tracking-wider px-5 py-3">Qty</th>
                <th className="text-center text-xs font-medium text-muted-foreground uppercase tracking-wider px-5 py-3">Status</th>
                <th className="text-left text-xs font-medium text-muted-foreground uppercase tracking-wider px-5 py-3 hidden sm:table-cell">Date</th>
                <th className="text-right text-xs font-medium text-muted-foreground uppercase tracking-wider px-5 py-3">Actions</th>
              </tr>
            </thead>
            <tbody className="divide-y divide-border">
              {paginated.map((t) => (
                <tr key={t.id} className="hover:bg-muted/30 transition-colors">
                  <td className="px-5 py-3.5"><span className="text-sm font-medium text-foreground">{t.transferNumber}</span></td>
                  <td className="px-5 py-3.5">
                    <div>
                      <p className="text-sm font-medium text-foreground">{t.medicineName}</p>
                      <p className="text-xs text-muted-foreground">By {t.requestedBy}</p>
                    </div>
                  </td>
                  <td className="px-5 py-3.5 hidden md:table-cell"><span className="text-sm font-mono text-muted-foreground">{t.batchNumber}</span></td>
                  <td className="px-5 py-3.5 hidden lg:table-cell">
                    <div className="flex items-center gap-2 text-sm">
                      <span className="text-foreground">{t.fromBranch}</span>
                      <ArrowRight className="h-3 w-3 text-muted-foreground" />
                      <span className="text-foreground">{t.toBranch}</span>
                    </div>
                  </td>
                  <td className="px-5 py-3.5 text-center"><span className="text-sm font-semibold text-foreground">{t.quantity}</span></td>
                  <td className="px-5 py-3.5 text-center"><span className={cn("inline-flex items-center px-2.5 py-0.5 rounded-full text-xs font-medium border capitalize", statusColors[t.status])}>{t.status.replace("-", " ")}</span></td>
                  <td className="px-5 py-3.5 hidden sm:table-cell"><span className="text-sm text-muted-foreground">{formatDate(t.date)}</span></td>
                  <td className="px-5 py-3.5 text-right">
                    <ActionMenu
                      activeMenu={openMenu}
                      menuId={t.id}
                      setActiveMenu={setOpenMenu}
                      items={[
                        { label: "View", icon: Eye, onClick: () => setViewItem(t) },
                        { label: "Edit", icon: Edit, onClick: () => setEditItem(t) },
                        { label: "Delete", icon: Trash2, onClick: () => setDeleteItem(t), destructive: true },
                      ]}
                    />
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
          <DialogHeader><DialogTitle>Transfer Details</DialogTitle></DialogHeader>
          {viewItem && (
            <div className="space-y-4">
              <div className="grid grid-cols-2 gap-4">
                <div><p className="text-xs text-muted-foreground">Transfer #</p><p className="text-sm font-semibold">{viewItem.transferNumber}</p></div>
                <div><p className="text-xs text-muted-foreground">Medicine</p><p className="text-sm font-medium">{viewItem.medicineName}</p></div>
                <div><p className="text-xs text-muted-foreground">Batch #</p><p className="text-sm font-mono">{viewItem.batchNumber}</p></div>
                <div><p className="text-xs text-muted-foreground">Quantity</p><p className="text-sm font-semibold">{viewItem.quantity}</p></div>
                <div><p className="text-xs text-muted-foreground">From</p><p className="text-sm font-medium">{viewItem.fromBranch}</p></div>
                <div><p className="text-xs text-muted-foreground">To</p><p className="text-sm font-medium">{viewItem.toBranch}</p></div>
                <div><p className="text-xs text-muted-foreground">Requested By</p><p className="text-sm font-medium">{viewItem.requestedBy}</p></div>
                <div><p className="text-xs text-muted-foreground">Date</p><p className="text-sm font-medium">{formatDate(viewItem.date)}</p></div>
                <div><p className="text-xs text-muted-foreground">Status</p><p className="text-sm font-medium capitalize">{viewItem.status}</p></div>
              </div>
              <DialogFooter><Button variant="outline" onClick={() => setViewItem(null)}>Close</Button></DialogFooter>
            </div>
          )}
        </DialogContent>
      </Dialog>

      {/* Edit Dialog */}
      <Dialog open={!!editItem} onOpenChange={() => setEditItem(null)}>
        <DialogContent>
          <DialogHeader><DialogTitle>Edit Transfer</DialogTitle></DialogHeader>
          {editItem && (
            <form onSubmit={(e) => { e.preventDefault(); toast.success("Transfer updated!"); setEditItem(null); }}>
              <div className="space-y-4 py-4">
                <div><Label>Medicine</Label><Input defaultValue={editItem.medicineName} required /></div>
                <div className="grid grid-cols-2 gap-4"><div><Label>From</Label><Input defaultValue={editItem.fromBranch} required /></div><div><Label>To</Label><Input defaultValue={editItem.toBranch} required /></div></div>
                <div><Label>Quantity</Label><Input type="number" defaultValue={editItem.quantity} required /></div>
              </div>
              <DialogFooter><Button type="button" variant="outline" onClick={() => setEditItem(null)}>Cancel</Button><Button type="submit">Update</Button></DialogFooter>
            </form>
          )}
        </DialogContent>
      </Dialog>

      {/* Delete Dialog */}
      <Dialog open={!!deleteItem} onOpenChange={() => setDeleteItem(null)}>
        <DialogContent>
          <DialogHeader><DialogTitle>Delete Transfer</DialogTitle></DialogHeader>
          {deleteItem && (
            <div className="space-y-4">
              <p className="text-sm text-muted-foreground">Are you sure you want to delete <span className="font-semibold text-foreground">{deleteItem.transferNumber}</span>?</p>
              <DialogFooter><Button variant="outline" onClick={() => setDeleteItem(null)}>Cancel</Button><Button variant="destructive" onClick={() => { toast.success("Transfer deleted!"); setDeleteItem(null); }}>Delete</Button></DialogFooter>
            </div>
          )}
        </DialogContent>
      </Dialog>

      <Dialog open={openAdd} onOpenChange={setOpenAdd}>
        <DialogContent>
          <DialogHeader>
            <DialogTitle>New Transfer</DialogTitle>
          </DialogHeader>
          <form onSubmit={handleSubmit} className="space-y-4">
            <div className="grid grid-cols-1 sm:grid-cols-2 gap-4">
              <div>
                <Label htmlFor="medicineName">Medicine Name</Label>
                <Input id="medicineName" placeholder="Medicine name" required />
              </div>
              <div>
                <Label htmlFor="batchNumber">Batch Number</Label>
                <Input id="batchNumber" placeholder="Batch number" required />
              </div>
              <div>
                <Label htmlFor="fromBranch">From Branch</Label>
                <select id="fromBranch" required className="w-full px-3 py-2.5 rounded-lg border border-border bg-background text-sm focus:outline-none focus:ring-2 focus:ring-accent/30">
                  <option value="">Select source branch</option>
                  <option value="Main Pharmacy">Main Pharmacy</option>
                  <option value="Downtown Branch">Downtown Branch</option>
                  <option value="Airport Branch">Airport Branch</option>
                </select>
              </div>
              <div>
                <Label htmlFor="toBranch">To Branch</Label>
                <select id="toBranch" required className="w-full px-3 py-2.5 rounded-lg border border-border bg-background text-sm focus:outline-none focus:ring-2 focus:ring-accent/30">
                  <option value="">Select destination branch</option>
                  <option value="Main Pharmacy">Main Pharmacy</option>
                  <option value="Downtown Branch">Downtown Branch</option>
                  <option value="Airport Branch">Airport Branch</option>
                </select>
              </div>
              <div className="sm:col-span-2">
                <Label htmlFor="quantity">Quantity</Label>
                <Input id="quantity" type="number" placeholder="0" required />
              </div>
            </div>
            <DialogFooter>
              <Button type="button" variant="outline" onClick={() => setOpenAdd(false)}>Cancel</Button>
              <Button type="submit">Save</Button>
            </DialogFooter>
          </form>
        </DialogContent>
      </Dialog>
    </div>
  );
}
