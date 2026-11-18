"use client";

import { useState } from "react";
import { cn, formatCurrency, formatDate } from "@/lib/utils";
import { Button } from "@/components/ui/button";
import { Search, Plus, Eye, Download, ChevronLeft, ChevronRight, Edit, Trash2, CheckCircle, Truck, PackageCheck, Printer, XCircle, Copy } from "lucide-react";
import { Dialog, DialogContent, DialogHeader, DialogTitle, DialogFooter } from "@/components/ui/dialog";
import { Input } from "@/components/ui/input";
import { Label } from "@/components/ui/label";
import { Textarea } from "@/components/ui/textarea";
import { toast } from "sonner";
import ActionMenu from "@/components/ui/action-menu";

interface PurchaseOrder {
  id: string;
  orderNumber: string;
  supplierName: string;
  orderDate: string;
  expectedDelivery: string;
  totalAmount: number;
  paymentStatus: string;
  orderStatus: string;
  items: number;
  notes?: string;
}

const demoOrders: PurchaseOrder[] = [
  { id: "1", orderNumber: "PO-2024-001", supplierName: "PharmaCorp Distribution", orderDate: "2024-12-10", expectedDelivery: "2024-12-20", totalAmount: 8500.00, paymentStatus: "paid", orderStatus: "received", items: 12, notes: "Urgent restock for antibiotics" },
  { id: "2", orderNumber: "PO-2024-002", supplierName: "GlobalMed Supply", orderDate: "2024-12-12", expectedDelivery: "2024-12-22", totalAmount: 5200.50, paymentStatus: "partial", orderStatus: "in-transit", items: 8, notes: "" },
  { id: "3", orderNumber: "PO-2024-003", supplierName: "HealthFirst Pharmacy", orderDate: "2024-12-13", expectedDelivery: "2024-12-25", totalAmount: 12300.00, paymentStatus: "unpaid", orderStatus: "approved", items: 15, notes: "Monthly bulk order" },
  { id: "4", orderNumber: "PO-2024-004", supplierName: "MediCare Distributors", orderDate: "2024-12-14", expectedDelivery: "2024-12-28", totalAmount: 3400.00, paymentStatus: "unpaid", orderStatus: "pending-approval", items: 6, notes: "" },
  { id: "5", orderNumber: "PO-2024-005", supplierName: "PharmaCorp Distribution", orderDate: "2024-12-15", expectedDelivery: "2024-12-30", totalAmount: 7800.00, paymentStatus: "unpaid", orderStatus: "draft", items: 10, notes: "Draft — still adding items" },
];

const orderItems: Record<string, { name: string; qty: number; price: number }[]> = {
  "1": [
    { name: "Amoxicillin 500mg", qty: 100, price: 8.50 },
    { name: "Paracetamol 500mg", qty: 200, price: 3.20 },
    { name: "Omeprazole 20mg", qty: 50, price: 12.00 },
    { name: "Cetirizine 10mg", qty: 150, price: 4.50 },
  ],
  "2": [
    { name: "Metformin 500mg", qty: 80, price: 10.00 },
    { name: "Amlodipine 5mg", qty: 60, price: 12.50 },
  ],
  "3": [
    { name: "Salbutamol Inhaler", qty: 30, price: 25.00 },
    { name: "Vitamin D3 1000IU", qty: 200, price: 6.00 },
    { name: "Ibuprofen 400mg", qty: 120, price: 4.00 },
  ],
  "4": [
    { name: "Losartan 50mg", qty: 40, price: 11.00 },
  ],
  "5": [
    { name: "Pantoprazole 40mg", qty: 70, price: 13.50 },
    { name: "Vitamin C 1000mg", qty: 180, price: 5.50 },
  ],
};

const statusColors: Record<string, string> = {
  draft: "bg-muted text-muted-foreground border-border",
  "pending-approval": "bg-warning/10 text-warning border-warning/20",
  approved: "bg-info/10 text-info border-info/20",
  ordered: "bg-primary/10 text-primary border-primary/20",
  "in-transit": "bg-accent/20 text-accent-foreground border-accent/30",
  received: "bg-success/10 text-success border-success/20",
  cancelled: "bg-destructive/10 text-destructive border-destructive/20",
  "partially-received": "bg-warning/10 text-warning border-warning/20",
};

const paymentColors: Record<string, string> = {
  paid: "bg-success/10 text-success border-success/20",
  partial: "bg-warning/10 text-warning border-warning/20",
  unpaid: "bg-destructive/10 text-destructive border-destructive/20",
};

const statusFlow: Record<string, string> = {
  draft: "pending-approval",
  "pending-approval": "approved",
  approved: "ordered",
  ordered: "in-transit",
  "in-transit": "received",
};

export default function PurchaseOrdersPage() {
  const [orders, setOrders] = useState<PurchaseOrder[]>(demoOrders);
  const [search, setSearch] = useState("");
  const [statusFilter, setStatusFilter] = useState("all");
  const [page, setPage] = useState(1);
  const [openAdd, setOpenAdd] = useState(false);
  const [openMenu, setOpenMenu] = useState<string | null>(null);

  // Dialog states
  const [viewOrder, setViewOrder] = useState<PurchaseOrder | null>(null);
  const [editOrder, setEditOrder] = useState<PurchaseOrder | null>(null);
  const [deleteOrder, setDeleteOrder] = useState<PurchaseOrder | null>(null);
  const [cancelOrder, setCancelOrder] = useState<PurchaseOrder | null>(null);

  const handleSubmit = (e: React.FormEvent<HTMLFormElement>) => {
    e.preventDefault();
    toast.success("Purchase order created successfully!");
    setOpenAdd(false);
  };

  const handleEditSubmit = (e: React.FormEvent<HTMLFormElement>) => {
    e.preventDefault();
    if (!editOrder) return;
    setOrders((prev) => prev.map((o) => o.id === editOrder.id ? { ...o, ...editOrder } : o));
    toast.success(`Order ${editOrder.orderNumber} updated successfully!`);
    setEditOrder(null);
  };

  const handleStatusChange = (orderId: string, action: string) => {
    const order = orders.find((o) => o.id === orderId);
    if (!order) return;
    const nextStatus = statusFlow[order.orderStatus];
    if (!nextStatus) { toast.warning(`Cannot ${action} — order is already ${order.orderStatus.replace("-", " ")}`); return; }
    setOrders((prev) => prev.map((o) => o.id === orderId ? { ...o, orderStatus: nextStatus } : o));
    toast.success(`Order ${order.orderNumber} marked as ${nextStatus.replace("-", " ")}`);
  };

  const handleApprove = (orderId: string) => handleStatusChange(orderId, "approve");
  const handleMarkOrdered = (orderId: string) => handleStatusChange(orderId, "mark as ordered");
  const handleMarkReceived = (orderId: string) => handleStatusChange(orderId, "mark as received");

  const handleCancel = () => {
    if (!cancelOrder) return;
    setOrders((prev) => prev.map((o) => o.id === cancelOrder.id ? { ...o, orderStatus: "cancelled" } : o));
    toast.success(`Order ${cancelOrder.orderNumber} cancelled`);
    setCancelOrder(null);
  };

  const handleDelete = () => {
    if (!deleteOrder) return;
    setOrders((prev) => prev.filter((o) => o.id !== deleteOrder.id));
    toast.success(`Order ${deleteOrder.orderNumber} deleted`);
    setDeleteOrder(null);
  };

  const handleDuplicate = (order: PurchaseOrder) => {
    const newOrder: PurchaseOrder = {
      ...order,
      id: String(Date.now()),
      orderNumber: `PO-${new Date().getFullYear()}-${String(orders.length + 1).padStart(3, "0")}`,
      orderDate: new Date().toISOString().slice(0, 10),
      orderStatus: "draft",
      paymentStatus: "unpaid",
    };
    setOrders((prev) => [newOrder, ...prev]);
    toast.success(`Duplicated as ${newOrder.orderNumber}`);
  };

  const handlePrint = (order: PurchaseOrder) => {
    const items = orderItems[order.id] || [];
    const html = `
      <!DOCTYPE html><html><head><title>${order.orderNumber}</title>
      <style>
        @media print { @page { size: A4; margin: 15mm; } body { margin: 0; } }
        * { margin: 0; padding: 0; box-sizing: border-box; }
        body { font-family: Arial, sans-serif; padding: 20px; color: #172B2C; }
        .header { display: flex; justify-content: space-between; align-items: flex-start; border-bottom: 2px solid #003032; padding-bottom: 16px; margin-bottom: 20px; }
        .logo { font-size: 24px; font-weight: 800; color: #003032; }
        .subtitle { font-size: 12px; color: #7A8998; }
        .info { display: grid; grid-template-columns: 1fr 1fr; gap: 16px; margin-bottom: 20px; }
        .info-group h4 { font-size: 11px; text-transform: uppercase; color: #7A8998; margin-bottom: 4px; }
        .info-group p { font-size: 13px; }
        table { width: 100%; border-collapse: collapse; margin-bottom: 20px; }
        th { background: #003032; color: white; padding: 8px 12px; text-align: left; font-size: 11px; text-transform: uppercase; }
        td { padding: 8px 12px; border-bottom: 1px solid #E8ECEB; font-size: 13px; }
        .right { text-align: right; }
        .total-row td { font-weight: 700; border-top: 2px solid #003032; font-size: 14px; }
        .footer { margin-top: 30px; padding-top: 16px; border-top: 1px solid #E8ECEB; font-size: 11px; color: #7A8998; text-align: center; }
      </style></head><body>
        <div class="header">
          <div><div class="logo">PHARMALY</div><div class="subtitle">Pharmacy Inventory Management</div><div class="subtitle">123 Health Street, New York, NY 10001</div></div>
          <div style="text-align:right"><div style="font-size:20px;font-weight:700;">PURCHASE ORDER</div><div class="subtitle">${order.orderNumber}</div><div class="subtitle">${formatDate(order.orderDate)}</div></div>
        </div>
        <div class="info">
          <div class="info-group"><h4>Supplier</h4><p style="font-weight:600">${order.supplierName}</p></div>
          <div class="info-group"><h4>Expected Delivery</h4><p>${formatDate(order.expectedDelivery)}</p></div>
          <div class="info-group"><h4>Status</h4><p style="text-transform:capitalize">${order.orderStatus.replace("-", " ")}</p></div>
          <div class="info-group"><h4>Payment</h4><p style="text-transform:capitalize">${order.paymentStatus}</p></div>
        </div>
        <table>
          <thead><tr><th>#</th><th>Item</th><th class="right">Qty</th><th class="right">Unit Price</th><th class="right">Total</th></tr></thead>
          <tbody>
            ${items.map((item, i) => `<tr><td>${i + 1}</td><td>${item.name}</td><td class="right">${item.qty}</td><td class="right">${formatCurrency(item.price)}</td><td class="right">${formatCurrency(item.qty * item.price)}</td></tr>`).join("")}
            <tr class="total-row"><td colspan="4" class="right">Total</td><td class="right">${formatCurrency(order.totalAmount)}</td></tr>
          </tbody>
        </table>
        ${order.notes ? `<p style="font-size:12px;color:#7A8998;"><strong>Notes:</strong> ${order.notes}</p>` : ""}
        <div class="footer">Generated by PharmaLy &mdash; ${new Date().toLocaleString()}</div>
      </body></html>
    `;
    const w = window.open("", "_blank", "width=800,height=600");
    if (w) { w.document.write(html); w.document.close(); setTimeout(() => w.print(), 300); }
    else { toast.error("Pop-up blocked. Please allow pop-ups."); }
  };

  const filtered = orders.filter((o) => {
    const matchSearch = o.orderNumber.toLowerCase().includes(search.toLowerCase()) || o.supplierName.toLowerCase().includes(search.toLowerCase());
    const matchStatus = statusFilter === "all" || o.orderStatus === statusFilter;
    return matchSearch && matchStatus;
  });

  return (
    <div className="space-y-6">
      <div className="flex flex-col sm:flex-row sm:items-center sm:justify-between gap-4">
        <div>
          <h1 className="text-2xl font-bold text-foreground">Purchase Orders</h1>
          <p className="text-muted-foreground mt-1">Manage supplier purchase orders</p>
        </div>
        <div className="flex gap-2">
          <Button variant="outline"><Download className="h-4 w-4 mr-2" /> Export</Button>
          <Button onClick={() => setOpenAdd(true)}><Plus className="h-4 w-4 mr-2" /> New Order</Button>
        </div>
      </div>

      <div className="bg-card rounded-xl border border-border p-4">
        <div className="flex flex-col sm:flex-row gap-3">
          <div className="relative flex-1">
            <Search className="absolute left-3 top-1/2 -translate-y-1/2 h-4 w-4 text-muted-foreground" />
            <input type="text" placeholder="Search orders..." value={search} onChange={(e) => setSearch(e.target.value)} className="w-full pl-9 pr-4 py-2.5 rounded-lg border border-border bg-background text-sm focus:outline-none focus:ring-2 focus:ring-accent/30" />
          </div>
          <select value={statusFilter} onChange={(e) => setStatusFilter(e.target.value)} className="px-3 py-2.5 rounded-lg border border-border bg-background text-sm">
            <option value="all">All Status</option>
            <option value="draft">Draft</option>
            <option value="pending-approval">Pending Approval</option>
            <option value="approved">Approved</option>
            <option value="ordered">Ordered</option>
            <option value="in-transit">In Transit</option>
            <option value="received">Received</option>
            <option value="cancelled">Cancelled</option>
          </select>
        </div>
      </div>

      <div className="bg-card rounded-xl border border-border overflow-hidden">
        <div className="overflow-x-auto">
          <table className="w-full">
            <thead>
              <tr className="border-b border-border">
                <th className="text-left text-xs font-medium text-muted-foreground uppercase tracking-wider px-5 py-3">Order #</th>
                <th className="text-left text-xs font-medium text-muted-foreground uppercase tracking-wider px-5 py-3">Supplier</th>
                <th className="text-left text-xs font-medium text-muted-foreground uppercase tracking-wider px-5 py-3 hidden md:table-cell">Order Date</th>
                <th className="text-left text-xs font-medium text-muted-foreground uppercase tracking-wider px-5 py-3 hidden lg:table-cell">Expected</th>
                <th className="text-right text-xs font-medium text-muted-foreground uppercase tracking-wider px-5 py-3">Amount</th>
                <th className="text-center text-xs font-medium text-muted-foreground uppercase tracking-wider px-5 py-3 hidden sm:table-cell">Payment</th>
                <th className="text-center text-xs font-medium text-muted-foreground uppercase tracking-wider px-5 py-3">Status</th>
                <th className="text-right text-xs font-medium text-muted-foreground uppercase tracking-wider px-5 py-3">Actions</th>
              </tr>
            </thead>
            <tbody className="divide-y divide-border">
              {filtered.map((order) => {
                const nextStatus = statusFlow[order.orderStatus];
                const isTerminal = order.orderStatus === "received" || order.orderStatus === "cancelled";
                return (
                  <tr key={order.id} className="hover:bg-muted/30 transition-colors">
                    <td className="px-5 py-3.5"><span className="text-sm font-medium text-foreground">{order.orderNumber}</span></td>
                    <td className="px-5 py-3.5"><span className="text-sm text-foreground">{order.supplierName}</span></td>
                    <td className="px-5 py-3.5 hidden md:table-cell"><span className="text-sm text-muted-foreground">{formatDate(order.orderDate)}</span></td>
                    <td className="px-5 py-3.5 hidden lg:table-cell"><span className="text-sm text-muted-foreground">{formatDate(order.expectedDelivery)}</span></td>
                    <td className="px-5 py-3.5 text-right"><span className="text-sm font-semibold text-foreground">{formatCurrency(order.totalAmount)}</span></td>
                    <td className="px-5 py-3.5 text-center hidden sm:table-cell"><span className={cn("inline-flex items-center px-2.5 py-0.5 rounded-full text-xs font-medium border capitalize", paymentColors[order.paymentStatus])}>{order.paymentStatus}</span></td>
                    <td className="px-5 py-3.5 text-center"><span className={cn("inline-flex items-center px-2.5 py-0.5 rounded-full text-xs font-medium border capitalize", statusColors[order.orderStatus])}>{order.orderStatus.replace("-", " ")}</span></td>
                    <td className="px-5 py-3.5 text-right">
                      <ActionMenu
                        activeMenu={openMenu}
                        menuId={order.id}
                        setActiveMenu={setOpenMenu}
                        items={[
                          { label: "View Details", icon: Eye, onClick: () => setViewOrder(order) },
                          { label: "Edit", icon: Edit, onClick: () => setEditOrder({ ...order }), destructive: false },
                          ...(nextStatus ? [{ label: nextStatus === "pending-approval" ? "Submit for Approval" : nextStatus === "approved" ? "Approve" : nextStatus === "ordered" ? "Mark as Ordered" : nextStatus === "in-transit" ? "Mark In Transit" : "Mark as Received", icon: nextStatus === "received" ? PackageCheck : nextStatus === "in-transit" ? Truck : CheckCircle, onClick: () => handleStatusChange(order.id, "advance") }] : []),
                          { label: "Print Order", icon: Printer, onClick: () => handlePrint(order) },
                          { label: "Duplicate", icon: Copy, onClick: () => handleDuplicate(order) },
                          ...(order.orderStatus !== "received" && order.orderStatus !== "cancelled" ? [{ label: "Cancel Order", icon: XCircle, onClick: () => setCancelOrder(order), destructive: true }] : []),
                          { label: "Delete", icon: Trash2, onClick: () => setDeleteOrder(order), destructive: true },
                        ]}
                      />
                    </td>
                  </tr>
                );
              })}
            </tbody>
          </table>
        </div>
        <div className="flex items-center justify-between px-5 py-3 border-t border-border">
          <p className="text-sm text-muted-foreground">Showing {filtered.length} of {orders.length} orders</p>
          <div className="flex items-center gap-1">
            <button onClick={() => setPage(Math.max(1, page - 1))} disabled={page === 1} className="p-2 rounded-lg hover:bg-muted disabled:opacity-50"><ChevronLeft className="h-4 w-4" /></button>
            <span className="text-sm text-foreground px-2">{page}</span>
            <button onClick={() => setPage(page + 1)} className="p-2 rounded-lg hover:bg-muted"><ChevronRight className="h-4 w-4" /></button>
          </div>
        </div>
      </div>

      {/* View Details Dialog */}
      <Dialog open={!!viewOrder} onOpenChange={() => setViewOrder(null)}>
        <DialogContent className="max-w-2xl">
          <DialogHeader>
            <DialogTitle>{viewOrder?.orderNumber} — Order Details</DialogTitle>
          </DialogHeader>
          {viewOrder && (
            <div className="space-y-4">
              <div className="grid grid-cols-2 gap-4">
                <div><p className="text-xs text-muted-foreground">Supplier</p><p className="text-sm font-medium text-foreground">{viewOrder.supplierName}</p></div>
                <div><p className="text-xs text-muted-foreground">Order Date</p><p className="text-sm text-foreground">{formatDate(viewOrder.orderDate)}</p></div>
                <div><p className="text-xs text-muted-foreground">Expected Delivery</p><p className="text-sm text-foreground">{formatDate(viewOrder.expectedDelivery)}</p></div>
                <div><p className="text-xs text-muted-foreground">Total Amount</p><p className="text-sm font-semibold text-foreground">{formatCurrency(viewOrder.totalAmount)}</p></div>
                <div><p className="text-xs text-muted-foreground">Payment Status</p><p className="text-sm capitalize text-foreground">{viewOrder.paymentStatus}</p></div>
                <div><p className="text-xs text-muted-foreground">Order Status</p><p className="text-sm capitalize text-foreground">{viewOrder.orderStatus.replace("-", " ")}</p></div>
              </div>
              {viewOrder.notes && <div><p className="text-xs text-muted-foreground">Notes</p><p className="text-sm text-foreground">{viewOrder.notes}</p></div>}
              <div>
                <p className="text-xs text-muted-foreground mb-2">Items ({viewOrder.items})</p>
                <div className="border border-border rounded-lg overflow-hidden">
                  <table className="w-full">
                    <thead><tr className="border-b border-border bg-muted/50"><th className="text-left text-xs font-medium text-muted-foreground px-4 py-2">Item</th><th className="text-right text-xs font-medium text-muted-foreground px-4 py-2">Qty</th><th className="text-right text-xs font-medium text-muted-foreground px-4 py-2">Price</th><th className="text-right text-xs font-medium text-muted-foreground px-4 py-2">Total</th></tr></thead>
                    <tbody className="divide-y divide-border">
                      {(orderItems[viewOrder.id] || []).map((item, i) => (
                        <tr key={i}><td className="px-4 py-2 text-sm">{item.name}</td><td className="px-4 py-2 text-sm text-right">{item.qty}</td><td className="px-4 py-2 text-sm text-right">{formatCurrency(item.price)}</td><td className="px-4 py-2 text-sm text-right font-medium">{formatCurrency(item.qty * item.price)}</td></tr>
                      ))}
                    </tbody>
                  </table>
                </div>
              </div>
            </div>
          )}
          <DialogFooter>
            <Button variant="outline" onClick={() => setViewOrder(null)}>Close</Button>
            {viewOrder && <Button onClick={() => { setViewOrder(null); handlePrint(viewOrder); }}><Printer className="h-4 w-4 mr-2" /> Print</Button>}
          </DialogFooter>
        </DialogContent>
      </Dialog>

      {/* Edit Dialog */}
      <Dialog open={!!editOrder} onOpenChange={() => setEditOrder(null)}>
        <DialogContent className="max-w-2xl">
          <DialogHeader>
            <DialogTitle>Edit {editOrder?.orderNumber}</DialogTitle>
          </DialogHeader>
          {editOrder && (
            <form onSubmit={handleEditSubmit} className="space-y-4">
              <div className="grid grid-cols-1 sm:grid-cols-2 gap-4">
                <div className="space-y-1.5">
                  <Label>Supplier</Label>
                  <select value={editOrder.supplierName} onChange={(e) => setEditOrder({ ...editOrder, supplierName: e.target.value })} className="w-full px-3 py-2.5 rounded-lg border border-border bg-background text-sm">
                    <option value="PharmaCorp Distribution">PharmaCorp Distribution</option>
                    <option value="GlobalMed Supply">GlobalMed Supply</option>
                    <option value="HealthFirst Pharmacy">HealthFirst Pharmacy</option>
                    <option value="MediCare Distributors">MediCare Distributors</option>
                  </select>
                </div>
                <div className="space-y-1.5">
                  <Label>Expected Delivery</Label>
                  <Input type="date" value={editOrder.expectedDelivery} onChange={(e) => setEditOrder({ ...editOrder, expectedDelivery: e.target.value })} required />
                </div>
                <div className="space-y-1.5">
                  <Label>Total Amount</Label>
                  <Input type="number" step="0.01" value={editOrder.totalAmount} onChange={(e) => setEditOrder({ ...editOrder, totalAmount: parseFloat(e.target.value) || 0 })} required />
                </div>
                <div className="space-y-1.5">
                  <Label>Payment Status</Label>
                  <select value={editOrder.paymentStatus} onChange={(e) => setEditOrder({ ...editOrder, paymentStatus: e.target.value })} className="w-full px-3 py-2.5 rounded-lg border border-border bg-background text-sm">
                    <option value="unpaid">Unpaid</option>
                    <option value="partial">Partial</option>
                    <option value="paid">Paid</option>
                  </select>
                </div>
              </div>
              <div className="space-y-1.5">
                <Label>Notes</Label>
                <Textarea rows={3} value={editOrder.notes || ""} onChange={(e) => setEditOrder({ ...editOrder, notes: e.target.value })} placeholder="Order notes..." />
              </div>
              <DialogFooter>
                <Button type="button" variant="outline" onClick={() => setEditOrder(null)}>Cancel</Button>
                <Button type="submit">Save Changes</Button>
              </DialogFooter>
            </form>
          )}
        </DialogContent>
      </Dialog>

      {/* Cancel Confirmation Dialog */}
      <Dialog open={!!cancelOrder} onOpenChange={() => setCancelOrder(null)}>
        <DialogContent className="max-w-sm">
          <DialogHeader>
            <DialogTitle>Cancel Order?</DialogTitle>
          </DialogHeader>
          <p className="text-sm text-muted-foreground">Are you sure you want to cancel <strong>{cancelOrder?.orderNumber}</strong>? This action cannot be undone.</p>
          <DialogFooter>
            <Button variant="outline" onClick={() => setCancelOrder(null)}>No, Keep It</Button>
            <Button variant="destructive" onClick={handleCancel}>Yes, Cancel Order</Button>
          </DialogFooter>
        </DialogContent>
      </Dialog>

      {/* Delete Confirmation Dialog */}
      <Dialog open={!!deleteOrder} onOpenChange={() => setDeleteOrder(null)}>
        <DialogContent className="max-w-sm">
          <DialogHeader>
            <DialogTitle>Delete Order?</DialogTitle>
          </DialogHeader>
          <p className="text-sm text-muted-foreground">Are you sure you want to delete <strong>{deleteOrder?.orderNumber}</strong>? This will permanently remove the order.</p>
          <DialogFooter>
            <Button variant="outline" onClick={() => setDeleteOrder(null)}>No, Keep It</Button>
            <Button variant="destructive" onClick={handleDelete}>Yes, Delete</Button>
          </DialogFooter>
        </DialogContent>
      </Dialog>

      {/* New Order Dialog */}
      <Dialog open={openAdd} onOpenChange={setOpenAdd}>
        <DialogContent className="max-w-2xl">
          <DialogHeader>
            <DialogTitle>Create New Purchase Order</DialogTitle>
          </DialogHeader>
          <form onSubmit={handleSubmit} className="space-y-4">
            <div className="grid grid-cols-1 sm:grid-cols-2 gap-4">
              <div className="space-y-1.5">
                <Label>Supplier</Label>
                <select name="supplierName" className="w-full px-3 py-2.5 rounded-lg border border-border bg-background text-sm focus:outline-none focus:ring-2 focus:ring-accent/30">
                  <option value="PharmaCorp Distribution">PharmaCorp Distribution</option>
                  <option value="GlobalMed Supply">GlobalMed Supply</option>
                  <option value="HealthFirst Pharmacy">HealthFirst Pharmacy</option>
                  <option value="MediCare Distributors">MediCare Distributors</option>
                  <option value="BioGenix Labs">BioGenix Labs</option>
                  <option value="NutriPharm Supplies">NutriPharm Supplies</option>
                </select>
              </div>
              <div className="space-y-1.5">
                <Label>Expected Delivery Date</Label>
                <Input name="expectedDelivery" type="date" required />
              </div>
            </div>
            <div className="space-y-1.5">
              <Label>Notes</Label>
              <Textarea name="notes" rows={3} placeholder="Optional notes..." />
            </div>
            <DialogFooter>
              <Button type="button" variant="outline" onClick={() => setOpenAdd(false)}>Cancel</Button>
              <Button type="submit">Create Order</Button>
            </DialogFooter>
          </form>
        </DialogContent>
      </Dialog>
    </div>
  );
}
