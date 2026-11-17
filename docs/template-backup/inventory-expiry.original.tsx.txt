"use client";

import { useState } from "react";
import { cn, formatDate, getExpiryStatus, formatCurrency } from "@/lib/utils";
import { Button } from "@/components/ui/button";
import { Dialog, DialogContent, DialogHeader, DialogTitle, DialogFooter } from "@/components/ui/dialog";
import { Search, Download, AlertTriangle, Clock, Ban, Calendar, Package, Tag, Hash, ShoppingCart, ArrowRight } from "lucide-react";
import { toast } from "sonner";
import ActionMenu from "@/components/ui/action-menu";
import { Eye, Trash2 } from "lucide-react";

interface ExpiryItem {
  id: string;
  medicineName: string;
  batchNumber: string;
  expiryDate: string;
  quantity: number;
  category: string;
  purchasePrice?: number;
  sellingPrice?: number;
  supplier?: string;
  receivedDate?: string;
  storageLocation?: string;
}

const demoExpiryItems: ExpiryItem[] = [
  { id: "1", medicineName: "Amoxicillin 250mg", batchNumber: "BAT-2024-006", expiryDate: "2024-12-22", quantity: 45, category: "Antibiotics", purchasePrice: 5.50, sellingPrice: 8.99, supplier: "PharmaCorp Distribution", receivedDate: "2024-06-15", storageLocation: "Shelf A-12" },
  { id: "2", medicineName: "Paracetamol Syrup", batchNumber: "BAT-2023-020", expiryDate: "2024-12-28", quantity: 30, category: "Analgesics", purchasePrice: 3.20, sellingPrice: 5.99, supplier: "HealthFirst Pharmacy", receivedDate: "2023-12-20", storageLocation: "Shelf B-05" },
  { id: "3", medicineName: "Ibuprofen 400mg", batchNumber: "BAT-2023-015", expiryDate: "2024-06-10", quantity: 0, category: "Analgesics", purchasePrice: 4.00, sellingPrice: 6.99, supplier: "GlobalMed Supply", receivedDate: "2023-06-10", storageLocation: "Shelf A-08" },
  { id: "4", medicineName: "Cough Syrup DX", batchNumber: "BAT-2024-009", expiryDate: "2025-01-12", quantity: 23, category: "Respiratory", purchasePrice: 6.50, sellingPrice: 10.99, supplier: "MediCare Distributors", receivedDate: "2024-07-12", storageLocation: "Shelf C-03" },
  { id: "5", medicineName: "Vitamin B Complex", batchNumber: "BAT-2024-010", expiryDate: "2025-01-18", quantity: 89, category: "Vitamins", purchasePrice: 2.80, sellingPrice: 4.99, supplier: "NutriPharm Supplies", receivedDate: "2024-01-18", storageLocation: "Shelf D-01" },
  { id: "6", medicineName: "Omeprazole 10mg", batchNumber: "BAT-2024-011", expiryDate: "2025-02-05", quantity: 67, category: "Gastrointestinal", purchasePrice: 8.00, sellingPrice: 12.50, supplier: "PharmaCorp Distribution", receivedDate: "2024-02-05", storageLocation: "Shelf A-15" },
  { id: "7", medicineName: "Cetirizine 10mg", batchNumber: "BAT-2024-012", expiryDate: "2025-03-15", quantity: 120, category: "Antihistamines", purchasePrice: 3.50, sellingPrice: 6.99, supplier: "HealthFirst Pharmacy", receivedDate: "2024-03-15", storageLocation: "Shelf B-09" },
  { id: "8", medicineName: "Metformin 250mg", batchNumber: "BAT-2024-013", expiryDate: "2025-04-20", quantity: 55, category: "Diabetes", purchasePrice: 6.00, sellingPrice: 9.99, supplier: "GlobalMed Supply", receivedDate: "2024-04-20", storageLocation: "Shelf A-20" },
];

const expiryCategories = [
  { label: "All", value: "all", count: 8, icon: Clock, color: "text-foreground" },
  { label: "Expired", value: "expired", count: 1, icon: Ban, color: "text-destructive" },
  { label: "Within 7 days", value: "7days", count: 2, icon: AlertTriangle, color: "text-destructive" },
  { label: "Within 30 days", value: "30days", count: 3, icon: AlertTriangle, color: "text-warning" },
  { label: "Within 90 days", value: "90days", count: 2, icon: Clock, color: "text-info" },
];

export default function ExpiryPage() {
  const [search, setSearch] = useState("");
  const [activeCategory, setActiveCategory] = useState("all");
  const [viewItem, setViewItem] = useState<ExpiryItem | null>(null);
  const [openMenu, setOpenMenu] = useState<string | null>(null);

  const filtered = demoExpiryItems.filter((item) => {
    const matchSearch = item.medicineName.toLowerCase().includes(search.toLowerCase()) ||
      item.batchNumber.toLowerCase().includes(search.toLowerCase());
    const expiryStatus = getExpiryStatus(item.expiryDate);
    const daysUntil = expiryStatus.daysUntil;
    let matchCategory = true;
    if (activeCategory === "expired") matchCategory = daysUntil < 0;
    else if (activeCategory === "7days") matchCategory = daysUntil >= 0 && daysUntil <= 7;
    else if (activeCategory === "30days") matchCategory = daysUntil > 7 && daysUntil <= 30;
    else if (activeCategory === "90days") matchCategory = daysUntil > 30 && daysUntil <= 90;
    return matchSearch && matchCategory;
  });

  const handleMarkDisposed = (item: ExpiryItem) => {
    toast.success(`${item.medicineName} marked as disposed`);
  };

  const handleMarkDiscounted = (item: ExpiryItem) => {
    toast.success(`${item.medicineName} marked for discount sale`);
  };

  return (
    <div className="space-y-6">
      <div className="flex flex-col sm:flex-row sm:items-center sm:justify-between gap-4">
        <div>
          <h1 className="text-2xl font-bold text-foreground">Expiry Management</h1>
          <p className="text-muted-foreground mt-1">Track and manage medicine expiry dates</p>
        </div>
        <Button variant="outline"><Download className="h-4 w-4 mr-2" /> Export Report</Button>
      </div>

      <div className="grid grid-cols-2 sm:grid-cols-3 lg:grid-cols-5 gap-3">
        {expiryCategories.map((cat) => (
          <button
            key={cat.value}
            onClick={() => setActiveCategory(cat.value)}
            className={cn(
              "p-4 rounded-xl border transition-all text-left",
              activeCategory === cat.value
                ? "bg-primary/5 border-primary/20 shadow-sm"
                : "bg-card border-border hover:border-primary/10"
            )}
          >
            <div className="flex items-center gap-2 mb-1">
              <cat.icon className={cn("h-4 w-4", cat.color)} />
              <span className="text-xs font-medium text-muted-foreground">{cat.label}</span>
            </div>
            <p className="text-2xl font-bold text-foreground">{cat.count}</p>
          </button>
        ))}
      </div>

      <div className="bg-card rounded-xl border border-border p-4">
        <div className="relative">
          <Search className="absolute left-3 top-1/2 -translate-y-1/2 h-4 w-4 text-muted-foreground" />
          <input type="text" placeholder="Search by medicine name or batch number..." value={search} onChange={(e) => setSearch(e.target.value)} className="w-full pl-9 pr-4 py-2.5 rounded-lg border border-border bg-background text-sm focus:outline-none focus:ring-2 focus:ring-accent/30 focus:border-accent transition-all" />
        </div>
      </div>

      <div className="bg-card rounded-xl border border-border overflow-hidden">
        <div className="overflow-x-auto">
          <table className="w-full">
            <thead>
              <tr className="border-b border-border">
                <th className="text-left text-xs font-medium text-muted-foreground uppercase tracking-wider px-5 py-3">Medicine</th>
                <th className="text-left text-xs font-medium text-muted-foreground uppercase tracking-wider px-5 py-3 hidden md:table-cell">Batch</th>
                <th className="text-left text-xs font-medium text-muted-foreground uppercase tracking-wider px-5 py-3">Expiry Date</th>
                <th className="text-center text-xs font-medium text-muted-foreground uppercase tracking-wider px-5 py-3">Quantity</th>
                <th className="text-center text-xs font-medium text-muted-foreground uppercase tracking-wider px-5 py-3">Status</th>
                <th className="text-right text-xs font-medium text-muted-foreground uppercase tracking-wider px-5 py-3">Action</th>
              </tr>
            </thead>
            <tbody className="divide-y divide-border">
              {filtered.map((item) => {
                const expiryStatus = getExpiryStatus(item.expiryDate);
                const daysUntil = expiryStatus.daysUntil;
                const isExpired = daysUntil < 0;
                const isUrgent = daysUntil >= 0 && daysUntil <= 7;
                return (
                  <tr key={item.id} className={cn("hover:bg-muted/30 transition-colors", isExpired && "bg-destructive/5", isUrgent && "bg-warning/5")}>
                    <td className="px-5 py-3.5">
                      <p className="text-sm font-medium text-foreground">{item.medicineName}</p>
                      <p className="text-xs text-muted-foreground">{item.category}</p>
                    </td>
                    <td className="px-5 py-3.5 hidden md:table-cell">
                      <span className="text-sm font-mono text-foreground">{item.batchNumber}</span>
                    </td>
                    <td className="px-5 py-3.5">
                      <span className={cn("text-sm", isExpired ? "text-destructive font-semibold" : isUrgent ? "text-warning font-semibold" : "text-foreground")}>
                        {formatDate(item.expiryDate)}
                      </span>
                    </td>
                    <td className="px-5 py-3.5 text-center">
                      <span className={cn("text-sm font-semibold", item.quantity === 0 ? "text-muted-foreground" : "text-foreground")}>
                        {item.quantity}
                      </span>
                    </td>
                    <td className="px-5 py-3.5 text-center">
                      <span className={cn("inline-flex items-center px-2.5 py-0.5 rounded-full text-xs font-medium", expiryStatus.color)}>
                        {expiryStatus.label}
                      </span>
                    </td>
                    <td className="px-5 py-3.5 text-right">
                      <ActionMenu
                        activeMenu={openMenu}
                        menuId={item.id}
                        setActiveMenu={setOpenMenu}
                        items={[
                          { label: "View Details", icon: Eye, onClick: () => setViewItem(item) },
                          { label: "Mark Discounted", icon: Tag, onClick: () => handleMarkDiscounted(item) },
                          { label: "Mark Disposed", icon: Trash2, onClick: () => handleMarkDisposed(item), destructive: true },
                        ]}
                      />
                    </td>
                  </tr>
                );
              })}
            </tbody>
          </table>
        </div>
      </div>

      {/* Detail Dialog */}
      <Dialog open={!!viewItem} onOpenChange={() => setViewItem(null)}>
        <DialogContent className="max-w-lg">
          <DialogHeader>
            <DialogTitle>Expiry Details</DialogTitle>
          </DialogHeader>
          {viewItem && (() => {
            const expiryStatus = getExpiryStatus(viewItem.expiryDate);
            const isExpired = expiryStatus.daysUntil < 0;
            const isUrgent = expiryStatus.daysUntil >= 0 && expiryStatus.daysUntil <= 7;
            const stockValue = (viewItem.purchasePrice || 0) * viewItem.quantity;

            return (
              <div className="space-y-4">
                {/* Status Banner */}
                <div className={cn(
                  "flex items-center gap-3 p-4 rounded-xl border",
                  isExpired ? "bg-destructive/10 border-destructive/20" : isUrgent ? "bg-warning/10 border-warning/20" : "bg-info/10 border-info/20"
                )}>
                  <div className={cn(
                    "w-12 h-12 rounded-xl flex items-center justify-center",
                    isExpired ? "bg-destructive/20" : isUrgent ? "bg-warning/20" : "bg-info/20"
                  )}>
                    {isExpired ? <Ban className="h-6 w-6 text-destructive" /> : isUrgent ? <AlertTriangle className="h-6 w-6 text-warning" /> : <Clock className="h-6 w-6 text-info" />}
                  </div>
                  <div>
                    <p className={cn("text-lg font-bold", isExpired ? "text-destructive" : isUrgent ? "text-warning" : "text-info")}>
                      {expiryStatus.label}
                    </p>
                    <p className="text-sm text-muted-foreground">
                      {isExpired
                        ? `Expired ${Math.abs(expiryStatus.daysUntil)} days ago`
                        : `${expiryStatus.daysUntil} days remaining`}
                    </p>
                  </div>
                </div>

                {/* Medicine Info */}
                <div className="bg-muted/30 rounded-xl p-4">
                  <h3 className="font-semibold text-foreground text-lg mb-3">{viewItem.medicineName}</h3>
                  <div className="grid grid-cols-2 gap-3">
                    <div className="flex items-center gap-2">
                      <Tag className="h-4 w-4 text-muted-foreground" />
                      <div>
                        <p className="text-xs text-muted-foreground">Category</p>
                        <p className="text-sm font-medium text-foreground">{viewItem.category}</p>
                      </div>
                    </div>
                    <div className="flex items-center gap-2">
                      <Hash className="h-4 w-4 text-muted-foreground" />
                      <div>
                        <p className="text-xs text-muted-foreground">Batch Number</p>
                        <p className="text-sm font-medium text-foreground font-mono">{viewItem.batchNumber}</p>
                      </div>
                    </div>
                    <div className="flex items-center gap-2">
                      <Calendar className="h-4 w-4 text-muted-foreground" />
                      <div>
                        <p className="text-xs text-muted-foreground">Expiry Date</p>
                        <p className="text-sm font-medium text-foreground">{formatDate(viewItem.expiryDate)}</p>
                      </div>
                    </div>
                    <div className="flex items-center gap-2">
                      <Package className="h-4 w-4 text-muted-foreground" />
                      <div>
                        <p className="text-xs text-muted-foreground">Quantity</p>
                        <p className="text-sm font-medium text-foreground">{viewItem.quantity} units</p>
                      </div>
                    </div>
                  </div>
                </div>

                {/* Pricing & Stock */}
                <div className="grid grid-cols-3 gap-3">
                  <div className="bg-card rounded-lg border border-border p-3 text-center">
                    <p className="text-xs text-muted-foreground">Purchase Price</p>
                    <p className="text-sm font-semibold text-foreground mt-0.5">{formatCurrency(viewItem.purchasePrice || 0)}</p>
                  </div>
                  <div className="bg-card rounded-lg border border-border p-3 text-center">
                    <p className="text-xs text-muted-foreground">Selling Price</p>
                    <p className="text-sm font-semibold text-foreground mt-0.5">{formatCurrency(viewItem.sellingPrice || 0)}</p>
                  </div>
                  <div className="bg-card rounded-lg border border-border p-3 text-center">
                    <p className="text-xs text-muted-foreground">Stock Value</p>
                    <p className="text-sm font-semibold text-foreground mt-0.5">{formatCurrency(stockValue)}</p>
                  </div>
                </div>

                {/* Supplier & Location */}
                <div className="grid grid-cols-2 gap-3">
                  <div className="bg-card rounded-lg border border-border p-3">
                    <p className="text-xs text-muted-foreground">Supplier</p>
                    <p className="text-sm font-medium text-foreground mt-0.5">{viewItem.supplier || "—"}</p>
                  </div>
                  <div className="bg-card rounded-lg border border-border p-3">
                    <p className="text-xs text-muted-foreground">Storage Location</p>
                    <p className="text-sm font-medium text-foreground mt-0.5">{viewItem.storageLocation || "—"}</p>
                  </div>
                </div>
              </div>
            );
          })()}
          <DialogFooter>
            <Button variant="outline" onClick={() => setViewItem(null)}>Close</Button>
            {viewItem && (
              <Button onClick={() => { toast.success(`${viewItem.medicineName} marked as disposed`); setViewItem(null); }}>
                Mark Disposed
              </Button>
            )}
          </DialogFooter>
        </DialogContent>
      </Dialog>
    </div>
  );
}
