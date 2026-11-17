"use client";

import { useState } from "react";
import { cn, formatCurrency, formatDate } from "@/lib/utils";
import { Button } from "@/components/ui/button";
import { Search, Plus, Eye, Download, ChevronLeft, ChevronRight } from "lucide-react";
import { Dialog, DialogContent, DialogHeader, DialogTitle, DialogFooter } from "@/components/ui/dialog";
import { Input } from "@/components/ui/input";
import { Label } from "@/components/ui/label";
import { Textarea } from "@/components/ui/textarea";
import { toast } from "sonner";

interface Quotation {
  id: string;
  quoteNumber: string;
  customerName: string;
  date: string;
  validUntil: string;
  grandTotal: number;
  status: string;
  items: number;
}

const demoQuotations: Quotation[] = [
  { id: "1", quoteNumber: "QUO-001", customerName: "City Hospital", date: "2024-12-15", validUntil: "2024-12-30", grandTotal: 4520.00, status: "pending", items: 15 },
  { id: "2", quoteNumber: "QUO-002", customerName: "Wellness Clinic", date: "2024-12-14", validUntil: "2024-12-29", grandTotal: 1890.50, status: "accepted", items: 8 },
  { id: "3", quoteNumber: "QUO-003", customerName: "Care Pharmacy Chain", date: "2024-12-13", validUntil: "2024-12-28", grandTotal: 12350.00, status: "pending", items: 25 },
  { id: "4", quoteNumber: "QUO-004", customerName: "HealthPlus Medical", date: "2024-12-12", validUntil: "2024-12-27", grandTotal: 780.00, status: "expired", items: 5 },
  { id: "5", quoteNumber: "QUO-005", customerName: "Metro General Hospital", date: "2024-12-11", validUntil: "2024-12-26", grandTotal: 8900.00, status: "accepted", items: 18 },
];

const statusColors: Record<string, string> = {
  pending: "bg-warning/10 text-warning border-warning/20",
  accepted: "bg-success/10 text-success border-success/20",
  rejected: "bg-destructive/10 text-destructive border-destructive/20",
  expired: "bg-muted text-muted-foreground border-border",
};

export default function QuotationsPage() {
  const [search, setSearch] = useState("");
  const [openAdd, setOpenAdd] = useState(false);

  const handleSubmit = (e: React.FormEvent<HTMLFormElement>) => {
    e.preventDefault();
    toast.success("Quotation created successfully!");
    setOpenAdd(false);
  };

  const filtered = demoQuotations.filter((q) =>
    q.quoteNumber.toLowerCase().includes(search.toLowerCase()) || q.customerName.toLowerCase().includes(search.toLowerCase())
  );

  return (
    <div className="space-y-6">
      <div className="flex flex-col sm:flex-row sm:items-center sm:justify-between gap-4">
        <div>
          <h1 className="text-2xl font-bold text-foreground">Quotations</h1>
          <p className="text-muted-foreground mt-1">Create and manage price quotations</p>
        </div>
        <Button onClick={() => setOpenAdd(true)}><Plus className="h-4 w-4 mr-2" /> New Quotation</Button>
      </div>

      <div className="bg-card rounded-xl border border-border p-4">
        <div className="relative">
          <Search className="absolute left-3 top-1/2 -translate-y-1/2 h-4 w-4 text-muted-foreground" />
          <input type="text" placeholder="Search quotations..." value={search} onChange={(e) => setSearch(e.target.value)} className="w-full pl-9 pr-4 py-2.5 rounded-lg border border-border bg-background text-sm focus:outline-none focus:ring-2 focus:ring-accent/30" />
        </div>
      </div>

      <div className="bg-card rounded-xl border border-border overflow-hidden">
        <div className="overflow-x-auto">
          <table className="w-full">
            <thead>
              <tr className="border-b border-border">
                <th className="text-left text-xs font-medium text-muted-foreground uppercase tracking-wider px-5 py-3">Quote #</th>
                <th className="text-left text-xs font-medium text-muted-foreground uppercase tracking-wider px-5 py-3">Customer</th>
                <th className="text-left text-xs font-medium text-muted-foreground uppercase tracking-wider px-5 py-3 hidden md:table-cell">Date</th>
                <th className="text-left text-xs font-medium text-muted-foreground uppercase tracking-wider px-5 py-3 hidden lg:table-cell">Valid Until</th>
                <th className="text-center text-xs font-medium text-muted-foreground uppercase tracking-wider px-5 py-3 hidden sm:table-cell">Items</th>
                <th className="text-right text-xs font-medium text-muted-foreground uppercase tracking-wider px-5 py-3">Total</th>
                <th className="text-center text-xs font-medium text-muted-foreground uppercase tracking-wider px-5 py-3">Status</th>
                <th className="text-right text-xs font-medium text-muted-foreground uppercase tracking-wider px-5 py-3">Actions</th>
              </tr>
            </thead>
            <tbody className="divide-y divide-border">
              {filtered.map((q) => (
                <tr key={q.id} className="hover:bg-muted/30 transition-colors">
                  <td className="px-5 py-3.5"><span className="text-sm font-medium text-foreground">{q.quoteNumber}</span></td>
                  <td className="px-5 py-3.5"><span className="text-sm text-foreground">{q.customerName}</span></td>
                  <td className="px-5 py-3.5 hidden md:table-cell"><span className="text-sm text-muted-foreground">{formatDate(q.date)}</span></td>
                  <td className="px-5 py-3.5 hidden lg:table-cell"><span className="text-sm text-muted-foreground">{formatDate(q.validUntil)}</span></td>
                  <td className="px-5 py-3.5 text-center hidden sm:table-cell"><span className="text-sm text-foreground">{q.items}</span></td>
                  <td className="px-5 py-3.5 text-right"><span className="text-sm font-semibold text-foreground">{formatCurrency(q.grandTotal)}</span></td>
                  <td className="px-5 py-3.5 text-center"><span className={cn("inline-flex items-center px-2.5 py-0.5 rounded-full text-xs font-medium border capitalize", statusColors[q.status])}>{q.status}</span></td>
                  <td className="px-5 py-3.5 text-right"><button className="p-1 rounded-lg hover:bg-muted"><Eye className="h-4 w-4 text-muted-foreground" /></button></td>
                </tr>
              ))}
            </tbody>
          </table>
        </div>
      </div>

      <Dialog open={openAdd} onOpenChange={setOpenAdd}>
        <DialogContent className="max-w-2xl">
          <DialogHeader>
            <DialogTitle>Create New Quotation</DialogTitle>
          </DialogHeader>
          <form onSubmit={handleSubmit} className="space-y-4">
            <div className="grid grid-cols-1 sm:grid-cols-2 gap-4">
              <div className="space-y-1.5">
                <Label>Customer Name</Label>
                <Input name="customerName" required placeholder="Enter customer name" />
              </div>
              <div className="space-y-1.5">
                <Label>Valid Until</Label>
                <Input name="validUntil" type="date" required />
              </div>
            </div>
            <div className="space-y-1.5">
              <Label>Notes</Label>
              <Textarea name="notes" rows={3} placeholder="Optional notes..." />
            </div>
            <DialogFooter>
              <Button type="button" variant="outline" onClick={() => setOpenAdd(false)}>Cancel</Button>
              <Button type="submit">Create Quotation</Button>
            </DialogFooter>
          </form>
        </DialogContent>
      </Dialog>
    </div>
  );
}
