"use client";

import { useState } from "react";
import { cn, formatCurrency, formatDate } from "@/lib/utils";
import { Button } from "@/components/ui/button";
import { Dialog, DialogContent, DialogHeader, DialogTitle, DialogFooter } from "@/components/ui/dialog";
import { toast } from "sonner";
import ActionMenu from "@/components/ui/action-menu";
import {
  Search, Download, Eye, Edit, Printer, RotateCcw, Trash2,
  ChevronLeft, ChevronRight, FileText, Copy, User, Calendar,
  CreditCard, Hash, Package, Tag, ArrowRight,
} from "lucide-react";

interface Sale {
  id: string;
  invoiceNumber: string;
  customerName: string;
  date: string;
  items: number;
  itemDetails: { name: string; qty: number; price: number }[];
  subtotal: number;
  discount: number;
  tax: number;
  grandTotal: number;
  paymentMethod: string;
  paymentStatus: string;
  saleStatus: string;
  notes?: string;
}

const demoSales: Sale[] = [
  { id: "1", invoiceNumber: "PH2401-0001", customerName: "John Smith", date: "2024-12-15", items: 3, itemDetails: [{ name: "Amoxicillin 500mg", qty: 2, price: 25.98 }, { name: "Paracetamol 500mg", qty: 1, price: 5.99 }, { name: "Cetirizine 10mg", qty: 1, price: 7.99 }], subtotal: 142.50, discount: 5.00, tax: 13.75, grandTotal: 151.25, paymentMethod: "Cash", paymentStatus: "paid", saleStatus: "completed" },
  { id: "2", invoiceNumber: "PH2401-0002", customerName: "Emily Davis", date: "2024-12-15", items: 2, itemDetails: [{ name: "Omeprazole 20mg", qty: 1, price: 18.50 }, { name: "Vitamin D3 1000IU", qty: 1, price: 9.99 }], subtotal: 85.00, discount: 0, tax: 8.50, grandTotal: 93.50, paymentMethod: "Card", paymentStatus: "paid", saleStatus: "completed" },
  { id: "3", invoiceNumber: "PH2401-0003", customerName: "Robert Wilson", date: "2024-12-14", items: 5, itemDetails: [{ name: "Metformin 500mg", qty: 2, price: 31.98 }, { name: "Losartan 50mg", qty: 1, price: 17.50 }, { name: "Amlodipine 5mg", qty: 2, price: 39.98 }], subtotal: 220.00, discount: 10.00, tax: 21.00, grandTotal: 231.00, paymentMethod: "Cash", paymentStatus: "partial", saleStatus: "completed", notes: "Customer paid $150 in cash, remaining due next week" },
  { id: "4", invoiceNumber: "PH2401-0004", customerName: "Maria Garcia", date: "2024-12-14", items: 1, itemDetails: [{ name: "Salbutamol Inhaler", qty: 1, price: 38.99 }], subtotal: 64.00, discount: 0, tax: 6.40, grandTotal: 70.40, paymentMethod: "Mobile", paymentStatus: "paid", saleStatus: "completed" },
  { id: "5", invoiceNumber: "PH2401-0005", customerName: "David Brown", date: "2024-12-13", items: 4, itemDetails: [{ name: "Ibuprofen 400mg", qty: 3, price: 20.97 }, { name: "Pantoprazole 40mg", qty: 1, price: 20.99 }], subtotal: 298.00, discount: 15.00, tax: 28.30, grandTotal: 311.30, paymentMethod: "Bank Transfer", paymentStatus: "unpaid", saleStatus: "pending" },
  { id: "6", invoiceNumber: "PH2401-0006", customerName: "Sarah Johnson", date: "2024-12-13", items: 2, itemDetails: [{ name: "Vitamin C 1000mg", qty: 2, price: 17.98 }, { name: "Loratadine 10mg", qty: 1, price: 8.50 }], subtotal: 42.50, discount: 0, tax: 4.25, grandTotal: 46.75, paymentMethod: "Cash", paymentStatus: "paid", saleStatus: "completed" },
  { id: "7", invoiceNumber: "PH2401-0007", customerName: "Michael Lee", date: "2024-12-12", items: 3, itemDetails: [{ name: "Azithromycin 250mg", qty: 1, price: 11.99 }, { name: "Montelukast 10mg", qty: 1, price: 21.50 }, { name: "Gliclazide 80mg", qty: 1, price: 12.50 }], subtotal: 168.00, discount: 8.00, tax: 16.00, grandTotal: 176.00, paymentMethod: "Card", paymentStatus: "paid", saleStatus: "completed" },
  { id: "8", invoiceNumber: "PH2401-0008", customerName: "Jennifer White", date: "2024-12-12", items: 2, itemDetails: [{ name: "Amoxicillin 500mg", qty: 1, price: 12.99 }, { name: "Paracetamol 500mg", qty: 2, price: 11.98 }], subtotal: 88.00, discount: 0, tax: 8.80, grandTotal: 96.80, paymentMethod: "Cash", paymentStatus: "partial", saleStatus: "completed" },
  { id: "9", invoiceNumber: "PH2401-0009", customerName: "James Taylor", date: "2024-12-11", items: 6, itemDetails: [{ name: "Metformin 500mg", qty: 2, price: 31.98 }, { name: "Omeprazole 20mg", qty: 2, price: 37.00 }, { name: "Vitamin D3 1000IU", qty: 2, price: 19.98 }], subtotal: 356.00, discount: 20.00, tax: 33.60, grandTotal: 369.60, paymentMethod: "Card", paymentStatus: "paid", saleStatus: "completed" },
  { id: "10", invoiceNumber: "PH2401-0010", customerName: "Amanda Clark", date: "2024-12-11", items: 1, itemDetails: [{ name: "Cetirizine 10mg", qty: 1, price: 7.99 }], subtotal: 38.99, discount: 0, tax: 3.90, grandTotal: 42.89, paymentMethod: "Cash", paymentStatus: "paid", saleStatus: "completed" },
];

const paymentStatusColors: Record<string, string> = {
  paid: "bg-success/10 text-success border-success/20",
  partial: "bg-warning/10 text-warning border-warning/20",
  unpaid: "bg-destructive/10 text-destructive border-destructive/20",
  refunded: "bg-info/10 text-info border-info/20",
};

const saleStatusColors: Record<string, string> = {
  completed: "bg-success/10 text-success border-success/20",
  pending: "bg-warning/10 text-warning border-warning/20",
  cancelled: "bg-destructive/10 text-destructive border-destructive/20",
  refunded: "bg-info/10 text-info border-info/20",
};

export default function AllSalesPage() {
  const [search, setSearch] = useState("");
  const [statusFilter, setStatusFilter] = useState("all");
  const [page, setPage] = useState(1);
  const [openMenu, setOpenMenu] = useState<string | null>(null);
  const [viewSale, setViewSale] = useState<Sale | null>(null);
  const itemsPerPage = 10;

  const filtered = demoSales.filter((s) => {
    const matchSearch = s.invoiceNumber.toLowerCase().includes(search.toLowerCase()) || s.customerName.toLowerCase().includes(search.toLowerCase());
    const matchStatus = statusFilter === "all" || s.paymentStatus === statusFilter;
    return matchSearch && matchStatus;
  });

  const totalPages = Math.ceil(filtered.length / itemsPerPage);
  const paginated = filtered.slice((page - 1) * itemsPerPage, page * itemsPerPage);

  const handlePrint = (sale: Sale) => {
    toast.success(`Printing receipt for ${sale.invoiceNumber}...`);
  };

  const handleDuplicate = (sale: Sale) => {
    toast.success(`Sale ${sale.invoiceNumber} duplicated as new draft`);
  };

  const handleRefund = (sale: Sale) => {
    toast.success(`Refund initiated for ${sale.invoiceNumber}`);
  };

  const handleDelete = (sale: Sale) => {
    toast.success(`Sale ${sale.invoiceNumber} deleted`);
  };

  return (
    <div className="space-y-4 sm:space-y-6">
      {/* Page Header */}
      <div className="page-header">
        <div>
          <h1 className="page-title">All Sales</h1>
          <p className="page-subtitle">View and manage all sales transactions ({filtered.length} sales)</p>
        </div>
        <div className="flex gap-2">
          <Button variant="outline" size="sm"><Download className="h-4 w-4 mr-1.5" /> <span className="hidden sm:inline">Export</span></Button>
          <Button asChild size="sm"><a href="/sales/pos">New Sale</a></Button>
        </div>
      </div>

      {/* Filters */}
      <div className="bg-card rounded-xl border border-border p-3 sm:p-4">
        <div className="filter-bar">
          <div className="relative flex-1">
            <Search className="absolute left-3 top-1/2 -translate-y-1/2 h-4 w-4 text-muted-foreground" aria-hidden="true" />
            <input
              type="search"
              placeholder="Search by invoice or customer..."
              value={search}
              onChange={(e) => { setSearch(e.target.value); setPage(1); }}
              aria-label="Search sales"
              className="w-full pl-9 pr-4 py-2.5 rounded-lg border border-border bg-background text-sm focus:outline-none focus:ring-2 focus:ring-accent/30"
            />
          </div>
          <select
            value={statusFilter}
            onChange={(e) => { setStatusFilter(e.target.value); setPage(1); }}
            aria-label="Filter by payment status"
            className="px-3 py-2.5 rounded-lg border border-border bg-background text-sm"
          >
            <option value="all">All Status</option>
            <option value="paid">Paid</option>
            <option value="partial">Partial</option>
            <option value="unpaid">Unpaid</option>
          </select>
        </div>
      </div>

      {/* Table */}
      <div className="bg-card rounded-xl border border-border overflow-hidden">
        <div className="table-responsive">
          <table>
            <thead>
              <tr className="border-b border-border">
                <th className="text-left text-xs font-medium text-muted-foreground uppercase tracking-wider px-4 sm:px-5 py-3">Invoice</th>
                <th className="text-left text-xs font-medium text-muted-foreground uppercase tracking-wider px-4 sm:px-5 py-3">Customer</th>
                <th className="text-left text-xs font-medium text-muted-foreground uppercase tracking-wider px-4 sm:px-5 py-3 hidden md:table-cell">Date</th>
                <th className="text-center text-xs font-medium text-muted-foreground uppercase tracking-wider px-4 sm:px-5 py-3 hidden sm:table-cell">Items</th>
                <th className="text-right text-xs font-medium text-muted-foreground uppercase tracking-wider px-4 sm:px-5 py-3">Total</th>
                <th className="text-center text-xs font-medium text-muted-foreground uppercase tracking-wider px-4 sm:px-5 py-3">Status</th>
                <th className="text-right text-xs font-medium text-muted-foreground uppercase tracking-wider px-4 sm:px-5 py-3">Actions</th>
              </tr>
            </thead>
            <tbody className="divide-y divide-border">
              {paginated.map((sale) => (
                <tr key={sale.id} className="hover:bg-muted/30 transition-colors">
                  <td className="px-4 sm:px-5 py-3.5">
                    <span className="text-sm font-medium text-foreground">{sale.invoiceNumber}</span>
                  </td>
                  <td className="px-4 sm:px-5 py-3.5">
                    <span className="text-sm text-foreground">{sale.customerName}</span>
                  </td>
                  <td className="px-4 sm:px-5 py-3.5 hidden md:table-cell">
                    <span className="text-sm text-muted-foreground">{formatDate(sale.date)}</span>
                  </td>
                  <td className="px-4 sm:px-5 py-3.5 text-center hidden sm:table-cell">
                    <span className="text-sm text-foreground">{sale.items}</span>
                  </td>
                  <td className="px-4 sm:px-5 py-3.5 text-right">
                    <span className="text-sm font-semibold text-foreground">{formatCurrency(sale.grandTotal)}</span>
                  </td>
                  <td className="px-4 sm:px-5 py-3.5 text-center">
                    <span className={cn("inline-flex items-center px-2.5 py-0.5 rounded-full text-xs font-medium border capitalize", paymentStatusColors[sale.paymentStatus])}>
                      {sale.paymentStatus}
                    </span>
                  </td>
                  <td className="px-4 sm:px-5 py-3.5 text-right">
                    <ActionMenu
                      activeMenu={openMenu}
                      menuId={sale.id}
                      setActiveMenu={setOpenMenu}
                      items={[
                        { label: "View Details", icon: Eye, onClick: () => setViewSale(sale) },
                        { label: "Print Receipt", icon: Printer, onClick: () => handlePrint(sale) },
                        { label: "Duplicate Sale", icon: Copy, onClick: () => handleDuplicate(sale) },
                        { label: "Issue Refund", icon: RotateCcw, onClick: () => handleRefund(sale) },
                        { label: "Delete Sale", icon: Trash2, onClick: () => handleDelete(sale), destructive: true },
                      ]}
                    />
                  </td>
                </tr>
              ))}
              {paginated.length === 0 && (
                <tr>
                  <td colSpan={7} className="px-5 py-16 text-center">
                    <div className="flex flex-col items-center text-muted-foreground">
                      <Package className="h-12 w-12 mb-3 opacity-30" />
                      <p className="font-medium">No sales found</p>
                      <p className="text-sm mt-1">Try adjusting your search or filters</p>
                    </div>
                  </td>
                </tr>
              )}
            </tbody>
          </table>
        </div>

        {/* Pagination */}
        {filtered.length > itemsPerPage && (
          <div className="flex flex-col sm:flex-row items-center justify-between px-4 sm:px-5 py-3 border-t border-border gap-2">
            <p className="text-sm text-muted-foreground">
              Showing {((page - 1) * itemsPerPage) + 1} to {Math.min(page * itemsPerPage, filtered.length)} of {filtered.length}
            </p>
            <div className="flex items-center gap-1">
              <button
                onClick={() => setPage(Math.max(1, page - 1))}
                disabled={page === 1}
                aria-label="Previous page"
                className="p-2 rounded-lg hover:bg-muted disabled:opacity-50 transition-colors"
              >
                <ChevronLeft className="h-4 w-4" />
              </button>
              {Array.from({ length: totalPages }, (_, i) => i + 1).map((p) => (
                <button
                  key={p}
                  onClick={() => setPage(p)}
                  className={cn(
                    "w-8 h-8 rounded-lg text-sm font-medium transition-colors",
                    page === p ? "bg-accent text-accent-foreground" : "text-muted-foreground hover:bg-muted"
                  )}
                >
                  {p}
                </button>
              ))}
              <button
                onClick={() => setPage(Math.min(totalPages, page + 1))}
                disabled={page >= totalPages}
                aria-label="Next page"
                className="p-2 rounded-lg hover:bg-muted disabled:opacity-50 transition-colors"
              >
                <ChevronRight className="h-4 w-4" />
              </button>
            </div>
          </div>
        )}
      </div>

      {/* View Sale Detail Dialog */}
      <Dialog open={!!viewSale} onOpenChange={() => setViewSale(null)}>
        <DialogContent className="dialog-responsive-lg max-h-[90vh] overflow-y-auto">
          <DialogHeader>
            <DialogTitle className="flex items-center gap-2">
              <FileText className="h-5 w-5 text-primary" />
              Sale Details — {viewSale?.invoiceNumber}
            </DialogTitle>
          </DialogHeader>
          {viewSale && (
            <div className="space-y-5">
              {/* Status Badges */}
              <div className="flex flex-wrap gap-2">
                <span className={cn("inline-flex items-center px-3 py-1 rounded-full text-xs font-semibold border capitalize", paymentStatusColors[viewSale.paymentStatus])}>
                  Payment: {viewSale.paymentStatus}
                </span>
                <span className={cn("inline-flex items-center px-3 py-1 rounded-full text-xs font-semibold border capitalize", saleStatusColors[viewSale.saleStatus])}>
                  Sale: {viewSale.saleStatus}
                </span>
              </div>

              {/* Info Grid */}
              <div className="grid grid-cols-1 sm:grid-cols-2 gap-4">
                <div className="space-y-3">
                  <div className="flex items-center gap-2 text-sm">
                    <Hash className="h-4 w-4 text-muted-foreground" />
                    <span className="text-muted-foreground">Invoice:</span>
                    <span className="font-semibold text-foreground">{viewSale.invoiceNumber}</span>
                  </div>
                  <div className="flex items-center gap-2 text-sm">
                    <User className="h-4 w-4 text-muted-foreground" />
                    <span className="text-muted-foreground">Customer:</span>
                    <span className="font-medium text-foreground">{viewSale.customerName}</span>
                  </div>
                  <div className="flex items-center gap-2 text-sm">
                    <Calendar className="h-4 w-4 text-muted-foreground" />
                    <span className="text-muted-foreground">Date:</span>
                    <span className="text-foreground">{formatDate(viewSale.date)}</span>
                  </div>
                </div>
                <div className="space-y-3">
                  <div className="flex items-center gap-2 text-sm">
                    <CreditCard className="h-4 w-4 text-muted-foreground" />
                    <span className="text-muted-foreground">Payment:</span>
                    <span className="text-foreground">{viewSale.paymentMethod}</span>
                  </div>
                  <div className="flex items-center gap-2 text-sm">
                    <Package className="h-4 w-4 text-muted-foreground" />
                    <span className="text-muted-foreground">Items:</span>
                    <span className="text-foreground">{viewSale.items} product{viewSale.items !== 1 ? "s" : ""}</span>
                  </div>
                </div>
              </div>

              {/* Items Table */}
              <div>
                <h4 className="text-sm font-semibold text-foreground mb-2 flex items-center gap-2">
                  <Tag className="h-4 w-4 text-muted-foreground" /> Items Purchased
                </h4>
                <div className="border border-border rounded-xl overflow-hidden">
                  <div className="table-responsive">
                    <table>
                      <thead>
                        <tr className="bg-muted/50 border-b border-border">
                          <th className="text-left text-xs font-medium text-muted-foreground px-4 py-2.5">Product</th>
                          <th className="text-center text-xs font-medium text-muted-foreground px-4 py-2.5">Qty</th>
                          <th className="text-right text-xs font-medium text-muted-foreground px-4 py-2.5">Price</th>
                          <th className="text-right text-xs font-medium text-muted-foreground px-4 py-2.5">Total</th>
                        </tr>
                      </thead>
                      <tbody className="divide-y divide-border">
                        {viewSale.itemDetails.map((item, idx) => (
                          <tr key={idx}>
                            <td className="px-4 py-2.5 text-sm text-foreground">{item.name}</td>
                            <td className="px-4 py-2.5 text-sm text-center text-muted-foreground">{item.qty}</td>
                            <td className="px-4 py-2.5 text-sm text-right text-muted-foreground">{formatCurrency(item.price / item.qty)}</td>
                            <td className="px-4 py-2.5 text-sm text-right font-medium text-foreground">{formatCurrency(item.price)}</td>
                          </tr>
                        ))}
                      </tbody>
                    </table>
                  </div>
                </div>
              </div>

              {/* Totals */}
              <div className="bg-muted/30 rounded-xl p-4 space-y-2">
                <div className="flex justify-between text-sm">
                  <span className="text-muted-foreground">Subtotal</span>
                  <span className="text-foreground">{formatCurrency(viewSale.subtotal)}</span>
                </div>
                {viewSale.discount > 0 && (
                  <div className="flex justify-between text-sm">
                    <span className="text-muted-foreground">Discount</span>
                    <span className="text-success">-{formatCurrency(viewSale.discount)}</span>
                  </div>
                )}
                <div className="flex justify-between text-sm">
                  <span className="text-muted-foreground">Tax (10%)</span>
                  <span className="text-foreground">{formatCurrency(viewSale.tax)}</span>
                </div>
                <div className="flex justify-between text-base font-bold border-t border-border pt-2 mt-2">
                  <span className="text-foreground">Grand Total</span>
                  <span className="text-accent">{formatCurrency(viewSale.grandTotal)}</span>
                </div>
              </div>

              {/* Notes */}
              {viewSale.notes && (
                <div className="bg-info/5 border border-info/20 rounded-xl p-3">
                  <p className="text-xs font-medium text-info mb-1">Notes</p>
                  <p className="text-sm text-foreground">{viewSale.notes}</p>
                </div>
              )}

              <DialogFooter>
                <Button variant="outline" onClick={() => setViewSale(null)}>Close</Button>
                <Button onClick={() => { toast.success(`Printing receipt for ${viewSale.invoiceNumber}...`); setViewSale(null); }}>
                  <Printer className="h-4 w-4 mr-1.5" /> Print Receipt
                </Button>
              </DialogFooter>
            </div>
          )}
        </DialogContent>
      </Dialog>
    </div>
  );
}
