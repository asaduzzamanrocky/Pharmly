"use client";

import { useState } from "react";
import { cn, formatCurrency, formatDate } from "@/lib/utils";
import { Button } from "@/components/ui/button";
import { Dialog, DialogContent, DialogHeader, DialogTitle, DialogFooter } from "@/components/ui/dialog";
import { Input } from "@/components/ui/input";
import { Label } from "@/components/ui/label";
import { Textarea } from "@/components/ui/textarea";
import { toast } from "sonner";
import {
  Plus,
  Search,
  Download,
  ChevronLeft,
  ChevronRight,
  Eye,
  Edit,
  Trash2,
  ArrowUp,
  ArrowDown,
  Minus,
} from "lucide-react";
import ActionMenu from "@/components/ui/action-menu";

interface Adjustment {
  id: string;
  adjustmentNumber: string;
  medicineName: string;
  batchNumber: string;
  type: "addition" | "subtraction" | "damage" | "expiry";
  quantityBefore: number;
  quantityAfter: number;
  adjustedBy: string;
  reason: string;
  date: string;
}

const demoAdjustments: Adjustment[] = [
  { id: "1", adjustmentNumber: "ADJ-2024-001", medicineName: "Amoxicillin 500mg", batchNumber: "BAT-2024-001", type: "addition", quantityBefore: 150, quantityAfter: 175, adjustedBy: "Sarah Wilson", reason: "Found additional stock during inventory count", date: "2024-12-15" },
  { id: "2", adjustmentNumber: "ADJ-2024-002", medicineName: "Paracetamol 500mg", batchNumber: "BAT-2024-002", type: "subtraction", quantityBefore: 420, quantityAfter: 395, adjustedBy: "Sarah Wilson", reason: "Damaged boxes removed from inventory", date: "2024-12-14" },
  { id: "3", adjustmentNumber: "ADJ-2024-003", medicineName: "Ibuprofen 400mg", batchNumber: "BAT-2023-015", type: "expiry", quantityBefore: 45, quantityAfter: 0, adjustedBy: "Admin", reason: "Expired batch removed from shelves", date: "2024-12-13" },
  { id: "4", adjustmentNumber: "ADJ-2024-004", medicineName: "Salbutamol Inhaler", batchNumber: "BAT-2024-007", type: "damage", quantityBefore: 38, quantityAfter: 35, adjustedBy: "Mike Johnson", reason: "Leaking inhaler units disposed", date: "2024-12-12" },
  { id: "5", adjustmentNumber: "ADJ-2024-005", medicineName: "Vitamin D3 1000IU", batchNumber: "BAT-2024-008", type: "addition", quantityBefore: 160, quantityAfter: 200, adjustedBy: "Sarah Wilson", reason: "Received free promotional units from supplier", date: "2024-12-11" },
  { id: "6", adjustmentNumber: "ADJ-2024-006", medicineName: "Cetirizine 10mg", batchNumber: "BAT-2024-006", type: "subtraction", quantityBefore: 215, quantityAfter: 210, adjustedBy: "Admin", reason: "Customer return processed", date: "2024-12-10" },
  { id: "7", adjustmentNumber: "ADJ-2024-007", medicineName: "Metformin 500mg", batchNumber: "BAT-2024-004", type: "addition", quantityBefore: 40, quantityAfter: 50, adjustedBy: "Sarah Wilson", reason: "Miscount correction from previous audit", date: "2024-12-09" },
  { id: "8", adjustmentNumber: "ADJ-2024-008", medicineName: "Omeprazole 20mg", batchNumber: "BAT-2024-003", type: "damage", quantityBefore: 92, quantityAfter: 89, adjustedBy: "Mike Johnson", reason: "Water-damaged units from leak", date: "2024-12-08" },
];

const typeColors: Record<string, string> = {
  addition: "bg-success/10 text-success border-success/20",
  subtraction: "bg-warning/10 text-warning border-warning/20",
  damage: "bg-destructive/10 text-destructive border-destructive/20",
  expiry: "bg-info/10 text-info border-info/20",
};

const typeIcons: Record<string, typeof ArrowUp> = {
  addition: ArrowUp,
  subtraction: ArrowDown,
  damage: Minus,
  expiry: Minus,
};

const adjustmentTypes = ["All", "Addition", "Subtraction", "Damage", "Expiry"];

export default function AdjustmentsPage() {
  const [search, setSearch] = useState("");
  const [typeFilter, setTypeFilter] = useState("All");
  const [currentPage, setCurrentPage] = useState(1);
  const [openMenu, setOpenMenu] = useState<string | null>(null);
  const [openAdd, setOpenAdd] = useState(false);
  const [viewItem, setViewItem] = useState<Adjustment | null>(null);
  const [editItem, setEditItem] = useState<Adjustment | null>(null);
  const [deleteItem, setDeleteItem] = useState<Adjustment | null>(null);
  const itemsPerPage = 8;

  const filtered = demoAdjustments.filter((a) => {
    const matchSearch =
      a.medicineName.toLowerCase().includes(search.toLowerCase()) ||
      a.adjustmentNumber.toLowerCase().includes(search.toLowerCase()) ||
      a.batchNumber.toLowerCase().includes(search.toLowerCase());
    const matchType = typeFilter === "All" || a.type === typeFilter.toLowerCase();
    return matchSearch && matchType;
  });

  const handleSubmit = (e: React.FormEvent) => {
    e.preventDefault();
    toast.success("Adjustment created successfully!");
    setOpenAdd(false);
  };

  const totalPages = Math.ceil(filtered.length / itemsPerPage);
  const paginated = filtered.slice(
    (currentPage - 1) * itemsPerPage,
    currentPage * itemsPerPage
  );

  return (
    <div className="space-y-6">
      <div className="flex flex-col sm:flex-row sm:items-center sm:justify-between gap-4">
        <div>
          <h1 className="text-2xl font-bold text-foreground">Stock Adjustments</h1>
          <p className="text-muted-foreground mt-1">
            Track and manage inventory adjustments ({filtered.length} records)
          </p>
        </div>
        <div className="flex gap-2">
          <Button variant="outline">
            <Download className="h-4 w-4 mr-2" />
            Export
          </Button>
          <Button onClick={() => setOpenAdd(true)}>
            <Plus className="h-4 w-4 mr-2" />
            New Adjustment
          </Button>
        </div>
      </div>

      {/* Stats */}
      <div className="grid grid-cols-2 lg:grid-cols-4 gap-4">
        <div className="bg-card rounded-xl border border-border p-4">
          <p className="text-xs font-medium text-muted-foreground">Total Adjustments</p>
          <p className="text-2xl font-bold text-foreground mt-1">{demoAdjustments.length}</p>
        </div>
        <div className="bg-card rounded-xl border border-border p-4">
          <p className="text-xs font-medium text-muted-foreground">Additions</p>
          <p className="text-2xl font-bold text-success mt-1">
            {demoAdjustments.filter((a) => a.type === "addition").length}
          </p>
        </div>
        <div className="bg-card rounded-xl border border-border p-4">
          <p className="text-xs font-medium text-muted-foreground">Subtractions</p>
          <p className="text-2xl font-bold text-warning mt-1">
            {demoAdjustments.filter((a) => a.type === "subtraction").length}
          </p>
        </div>
        <div className="bg-card rounded-xl border border-border p-4">
          <p className="text-xs font-medium text-muted-foreground">Damages</p>
          <p className="text-2xl font-bold text-destructive mt-1">
            {demoAdjustments.filter((a) => a.type === "damage").length}
          </p>
        </div>
      </div>

      {/* Search & Filters */}
      <div className="bg-card rounded-xl border border-border p-4">
        <div className="flex flex-col sm:flex-row gap-3">
          <div className="relative flex-1">
            <Search className="absolute left-3 top-1/2 -translate-y-1/2 h-4 w-4 text-muted-foreground" />
            <input
              type="text"
              placeholder="Search by medicine, adjustment #, or batch..."
              value={search}
              onChange={(e) => {
                setSearch(e.target.value);
                setCurrentPage(1);
              }}
              className="w-full pl-9 pr-4 py-2.5 rounded-lg border border-border bg-background text-sm focus:outline-none focus:ring-2 focus:ring-accent/30 focus:border-accent transition-all"
            />
          </div>
          <select
            value={typeFilter}
            onChange={(e) => {
              setTypeFilter(e.target.value);
              setCurrentPage(1);
            }}
            className="px-3 py-2.5 rounded-lg border border-border bg-background text-sm focus:outline-none focus:ring-2 focus:ring-accent/30"
          >
            {adjustmentTypes.map((t) => (
              <option key={t} value={t}>
                {t}
              </option>
            ))}
          </select>
        </div>
      </div>

      {/* Table */}
      <div className="bg-card rounded-xl border border-border overflow-hidden">
        <div className="overflow-x-auto">
          <table className="w-full">
            <thead>
              <tr className="border-b border-border">
                <th className="text-left text-xs font-medium text-muted-foreground uppercase tracking-wider px-5 py-3">
                  Adjustment #
                </th>
                <th className="text-left text-xs font-medium text-muted-foreground uppercase tracking-wider px-5 py-3">
                  Medicine
                </th>
                <th className="text-left text-xs font-medium text-muted-foreground uppercase tracking-wider px-5 py-3 hidden md:table-cell">
                  Batch
                </th>
                <th className="text-center text-xs font-medium text-muted-foreground uppercase tracking-wider px-5 py-3">
                  Type
                </th>
                <th className="text-center text-xs font-medium text-muted-foreground uppercase tracking-wider px-5 py-3 hidden sm:table-cell">
                  Qty Before
                </th>
                <th className="text-center text-xs font-medium text-muted-foreground uppercase tracking-wider px-5 py-3 hidden sm:table-cell">
                  Qty After
                </th>
                <th className="text-center text-xs font-medium text-muted-foreground uppercase tracking-wider px-5 py-3">
                  Change
                </th>
                <th className="text-left text-xs font-medium text-muted-foreground uppercase tracking-wider px-5 py-3 hidden lg:table-cell">
                  Date
                </th>
                <th className="text-right text-xs font-medium text-muted-foreground uppercase tracking-wider px-5 py-3">
                  Actions
                </th>
              </tr>
            </thead>
            <tbody className="divide-y divide-border">
              {paginated.map((adj) => {
                const change = adj.quantityAfter - adj.quantityBefore;
                const Icon = typeIcons[adj.type];
                return (
                  <tr key={adj.id} className="hover:bg-muted/30 transition-colors">
                    <td className="px-5 py-3.5">
                      <span className="text-sm font-medium text-foreground">
                        {adj.adjustmentNumber}
                      </span>
                    </td>
                    <td className="px-5 py-3.5">
                      <div>
                        <p className="text-sm font-medium text-foreground">{adj.medicineName}</p>
                        <p className="text-xs text-muted-foreground truncate max-w-[200px]">
                          {adj.reason}
                        </p>
                      </div>
                    </td>
                    <td className="px-5 py-3.5 hidden md:table-cell">
                      <span className="text-sm font-mono text-muted-foreground">
                        {adj.batchNumber}
                      </span>
                    </td>
                    <td className="px-5 py-3.5 text-center">
                      <span
                        className={cn(
                          "inline-flex items-center gap-1 px-2.5 py-0.5 rounded-full text-xs font-medium border capitalize",
                          typeColors[adj.type]
                        )}
                      >
                        <Icon className="h-3 w-3" />
                        {adj.type}
                      </span>
                    </td>
                    <td className="px-5 py-3.5 text-center hidden sm:table-cell">
                      <span className="text-sm text-foreground">{adj.quantityBefore}</span>
                    </td>
                    <td className="px-5 py-3.5 text-center hidden sm:table-cell">
                      <span className="text-sm font-semibold text-foreground">
                        {adj.quantityAfter}
                      </span>
                    </td>
                    <td className="px-5 py-3.5 text-center">
                      <span
                        className={cn(
                          "text-sm font-semibold",
                          change > 0 ? "text-success" : change < 0 ? "text-destructive" : "text-muted-foreground"
                        )}
                      >
                        {change > 0 ? "+" : ""}
                        {change}
                      </span>
                    </td>
                    <td className="px-5 py-3.5 hidden lg:table-cell">
                      <span className="text-sm text-muted-foreground">{formatDate(adj.date)}</span>
                    </td>
                    <td className="px-5 py-3.5 text-right">
                      <ActionMenu
                        activeMenu={openMenu}
                        menuId={adj.id}
                        setActiveMenu={setOpenMenu}
                        items={[
                          { label: "View", icon: Eye, onClick: () => setViewItem(adj) },
                          { label: "Edit", icon: Edit, onClick: () => setEditItem(adj) },
                          { label: "Delete", icon: Trash2, onClick: () => setDeleteItem(adj), destructive: true },
                        ]}
                      />
                    </td>
                  </tr>
                );
              })}
            </tbody>
          </table>
        </div>

        {/* Pagination */}
        <div className="flex items-center justify-between px-5 py-3 border-t border-border">
          <p className="text-sm text-muted-foreground">
            Showing {(currentPage - 1) * itemsPerPage + 1} to{" "}
            {Math.min(currentPage * itemsPerPage, filtered.length)} of {filtered.length}{" "}
            adjustments
          </p>
          <div className="flex items-center gap-1">
            <button
              onClick={() => setCurrentPage(Math.max(1, currentPage - 1))}
              disabled={currentPage === 1}
              className="p-2 rounded-lg hover:bg-muted disabled:opacity-50 disabled:cursor-not-allowed transition-colors"
            >
              <ChevronLeft className="h-4 w-4" />
            </button>
            {Array.from({ length: totalPages }, (_, i) => i + 1).map((page) => (
              <button
                key={page}
                onClick={() => setCurrentPage(page)}
                className={cn(
                  "w-8 h-8 rounded-lg text-sm font-medium transition-colors",
                  currentPage === page
                    ? "bg-accent text-accent-foreground"
                    : "hover:bg-muted text-foreground"
                )}
              >
                {page}
              </button>
            ))}
            <button
              onClick={() => setCurrentPage(Math.min(totalPages, currentPage + 1))}
              disabled={currentPage === totalPages}
              className="p-2 rounded-lg hover:bg-muted disabled:opacity-50 disabled:cursor-not-allowed transition-colors"
            >
              <ChevronRight className="h-4 w-4" />
            </button>
          </div>
        </div>
      </div>

      {/* View Dialog */}
      <Dialog open={!!viewItem} onOpenChange={() => setViewItem(null)}>
        <DialogContent>
          <DialogHeader><DialogTitle>Adjustment Details</DialogTitle></DialogHeader>
          {viewItem && (
            <div className="space-y-4">
              <div className="grid grid-cols-2 gap-4">
                <div><p className="text-xs text-muted-foreground">Adjustment #</p><p className="text-sm font-semibold">{viewItem.adjustmentNumber}</p></div>
                <div><p className="text-xs text-muted-foreground">Medicine</p><p className="text-sm font-medium">{viewItem.medicineName}</p></div>
                <div><p className="text-xs text-muted-foreground">Batch #</p><p className="text-sm font-mono">{viewItem.batchNumber}</p></div>
                <div><p className="text-xs text-muted-foreground">Type</p><p className="text-sm font-medium capitalize">{viewItem.type}</p></div>
                <div><p className="text-xs text-muted-foreground">Qty Before</p><p className="text-sm font-semibold">{viewItem.quantityBefore}</p></div>
                <div><p className="text-xs text-muted-foreground">Qty After</p><p className="text-sm font-semibold">{viewItem.quantityAfter}</p></div>
                <div><p className="text-xs text-muted-foreground">Adjusted By</p><p className="text-sm font-medium">{viewItem.adjustedBy}</p></div>
                <div><p className="text-xs text-muted-foreground">Date</p><p className="text-sm font-medium">{formatDate(viewItem.date)}</p></div>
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
          <DialogHeader><DialogTitle>Edit Adjustment</DialogTitle></DialogHeader>
          {editItem && (
            <form onSubmit={(e) => { e.preventDefault(); toast.success("Adjustment updated!"); setEditItem(null); }}>
              <div className="space-y-4 py-4">
                <div><Label>Medicine</Label><Input defaultValue={editItem.medicineName} required /></div>
                <div className="grid grid-cols-2 gap-4"><div><Label>Qty Before</Label><Input type="number" defaultValue={editItem.quantityBefore} required /></div><div><Label>Qty After</Label><Input type="number" defaultValue={editItem.quantityAfter} required /></div></div>
                <div><Label>Reason</Label><Textarea defaultValue={editItem.reason} rows={3} required /></div>
              </div>
              <DialogFooter><Button type="button" variant="outline" onClick={() => setEditItem(null)}>Cancel</Button><Button type="submit">Update</Button></DialogFooter>
            </form>
          )}
        </DialogContent>
      </Dialog>

      {/* Delete Dialog */}
      <Dialog open={!!deleteItem} onOpenChange={() => setDeleteItem(null)}>
        <DialogContent>
          <DialogHeader><DialogTitle>Delete Adjustment</DialogTitle></DialogHeader>
          {deleteItem && (
            <div className="space-y-4">
              <p className="text-sm text-muted-foreground">Are you sure you want to delete <span className="font-semibold text-foreground">{deleteItem.adjustmentNumber}</span>?</p>
              <DialogFooter><Button variant="outline" onClick={() => setDeleteItem(null)}>Cancel</Button><Button variant="destructive" onClick={() => { toast.success("Adjustment deleted!"); setDeleteItem(null); }}>Delete</Button></DialogFooter>
            </div>
          )}
        </DialogContent>
      </Dialog>

      <Dialog open={openAdd} onOpenChange={setOpenAdd}>
        <DialogContent>
          <DialogHeader>
            <DialogTitle>New Adjustment</DialogTitle>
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
                <Label htmlFor="type">Type</Label>
                <select id="type" required className="w-full px-3 py-2.5 rounded-lg border border-border bg-background text-sm focus:outline-none focus:ring-2 focus:ring-accent/30">
                  <option value="">Select type</option>
                  <option value="Addition">Addition</option>
                  <option value="Subtraction">Subtraction</option>
                  <option value="Damage">Damage</option>
                  <option value="Expiry">Expiry</option>
                </select>
              </div>
              <div>
                <Label htmlFor="quantity">Quantity</Label>
                <Input id="quantity" type="number" placeholder="0" required />
              </div>
              <div className="sm:col-span-2">
                <Label htmlFor="reason">Reason</Label>
                <Textarea id="reason" placeholder="Reason for adjustment" rows={3} />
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
