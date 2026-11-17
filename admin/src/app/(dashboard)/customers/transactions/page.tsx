"use client";

import { useState } from "react";
import { cn, formatCurrency, formatDate } from "@/lib/utils";
import { Button } from "@/components/ui/button";
import { Search, Download, Eye, ChevronLeft, ChevronRight, Filter } from "lucide-react";

interface Transaction {
  id: string;
  transactionNumber: string;
  customerName: string;
  type: string;
  amount: number;
  paymentMethod: string;
  reference: string;
  date: string;
  description: string;
}

const demoTransactions: Transaction[] = [
  { id: "1", transactionNumber: "TXN-2024-001", customerName: "John Smith", type: "purchase", amount: 151.25, paymentMethod: "Cash", reference: "PH2401-0001", date: "2024-12-15", description: "Medicine purchase" },
  { id: "2", transactionNumber: "TXN-2024-002", customerName: "Emily Davis", type: "payment", amount: 120.00, paymentMethod: "Card", reference: "PAY-2024-001", date: "2024-12-15", description: "Outstanding balance payment" },
  { id: "3", transactionNumber: "TXN-2024-003", customerName: "Robert Wilson", type: "purchase", amount: 231.00, paymentMethod: "Cash", reference: "PH2401-0003", date: "2024-12-14", description: "Medicine purchase" },
  { id: "4", transactionNumber: "TXN-2024-004", customerName: "Maria Garcia", type: "refund", amount: -70.40, paymentMethod: "Cash", reference: "REF-2024-001", date: "2024-12-14", description: "Return refund processed" },
  { id: "5", transactionNumber: "TXN-2024-005", customerName: "David Brown", type: "purchase", amount: 311.30, paymentMethod: "Bank Transfer", reference: "PH2401-0005", date: "2024-12-13", description: "Medicine purchase" },
  { id: "6", transactionNumber: "TXN-2024-006", customerName: "Sarah Johnson", type: "payment", amount: 250.00, paymentMethod: "Mobile", reference: "PAY-2024-002", date: "2024-12-13", description: "Partial payment for invoice" },
  { id: "7", transactionNumber: "TXN-2024-007", customerName: "Michael Lee", type: "purchase", amount: 176.00, paymentMethod: "Card", reference: "PH2401-0007", date: "2024-12-12", description: "Medicine purchase" },
  { id: "8", transactionNumber: "TXN-2024-008", customerName: "Jennifer White", type: "credit", amount: 96.80, paymentMethod: "Credit", reference: "CRD-2024-001", date: "2024-12-12", description: "Store credit applied" },
  { id: "9", transactionNumber: "TXN-2024-009", customerName: "John Smith", type: "purchase", amount: 89.50, paymentMethod: "Cash", reference: "PH2401-0009", date: "2024-12-11", description: "Medicine purchase" },
  { id: "10", transactionNumber: "TXN-2024-010", customerName: "Emily Davis", type: "purchase", amount: 42.89, paymentMethod: "Cash", reference: "PH2401-0010", date: "2024-12-11", description: "Medicine purchase" },
];

const typeColors: Record<string, string> = {
  purchase: "bg-info/10 text-info border-info/20",
  payment: "bg-success/10 text-success border-success/20",
  refund: "bg-warning/10 text-warning border-warning/20",
  credit: "bg-primary/10 text-primary border-primary/20",
};

export default function CustomerTransactionsPage() {
  const [search, setSearch] = useState("");
  const [typeFilter, setTypeFilter] = useState("all");
  const [currentPage, setCurrentPage] = useState(1);
  const itemsPerPage = 8;

  const filtered = demoTransactions.filter((t) => {
    const matchSearch =
      t.customerName.toLowerCase().includes(search.toLowerCase()) ||
      t.transactionNumber.toLowerCase().includes(search.toLowerCase()) ||
      t.reference.toLowerCase().includes(search.toLowerCase());
    const matchType = typeFilter === "all" || t.type === typeFilter;
    return matchSearch && matchType;
  });

  const totalPages = Math.ceil(filtered.length / itemsPerPage);
  const paginated = filtered.slice((currentPage - 1) * itemsPerPage, currentPage * itemsPerPage);

  const totalAmount = filtered.reduce((sum, t) => sum + t.amount, 0);

  return (
    <div className="space-y-6">
      <div className="flex flex-col sm:flex-row sm:items-center sm:justify-between gap-4">
        <div>
          <h1 className="text-2xl font-bold text-foreground">Customer Transactions</h1>
          <p className="text-muted-foreground mt-1">View all customer financial transactions ({filtered.length} transactions)</p>
        </div>
        <Button variant="outline"><Download className="h-4 w-4 mr-2" /> Export</Button>
      </div>

      <div className="grid grid-cols-1 sm:grid-cols-4 gap-4">
        <div className="bg-card rounded-xl border border-border p-4">
          <p className="text-xs font-medium text-muted-foreground">Total Transactions</p>
          <p className="text-2xl font-bold text-foreground mt-1">{filtered.length}</p>
        </div>
        <div className="bg-card rounded-xl border border-border p-4">
          <p className="text-xs font-medium text-muted-foreground">Total Amount</p>
          <p className="text-2xl font-bold text-success mt-1">{formatCurrency(totalAmount)}</p>
        </div>
        <div className="bg-card rounded-xl border border-border p-4">
          <p className="text-xs font-medium text-muted-foreground">Purchases</p>
          <p className="text-2xl font-bold text-info mt-1">{demoTransactions.filter((t) => t.type === "purchase").length}</p>
        </div>
        <div className="bg-card rounded-xl border border-border p-4">
          <p className="text-xs font-medium text-muted-foreground">Payments</p>
          <p className="text-2xl font-bold text-success mt-1">{demoTransactions.filter((t) => t.type === "payment").length}</p>
        </div>
      </div>

      <div className="bg-card rounded-xl border border-border p-4">
        <div className="flex flex-col sm:flex-row gap-3">
          <div className="relative flex-1">
            <Search className="absolute left-3 top-1/2 -translate-y-1/2 h-4 w-4 text-muted-foreground" />
            <input type="text" placeholder="Search by customer, transaction #, or reference..." value={search} onChange={(e) => { setSearch(e.target.value); setCurrentPage(1); }} className="w-full pl-9 pr-4 py-2.5 rounded-lg border border-border bg-background text-sm focus:outline-none focus:ring-2 focus:ring-accent/30 focus:border-accent transition-all" />
          </div>
          <select value={typeFilter} onChange={(e) => { setTypeFilter(e.target.value); setCurrentPage(1); }} className="px-3 py-2.5 rounded-lg border border-border bg-background text-sm">
            <option value="all">All Types</option>
            <option value="purchase">Purchase</option>
            <option value="payment">Payment</option>
            <option value="refund">Refund</option>
            <option value="credit">Credit</option>
          </select>
        </div>
      </div>

      <div className="bg-card rounded-xl border border-border overflow-hidden">
        <div className="overflow-x-auto">
          <table className="w-full">
            <thead>
              <tr className="border-b border-border">
                <th className="text-left text-xs font-medium text-muted-foreground uppercase tracking-wider px-5 py-3">Transaction #</th>
                <th className="text-left text-xs font-medium text-muted-foreground uppercase tracking-wider px-5 py-3">Customer</th>
                <th className="text-center text-xs font-medium text-muted-foreground uppercase tracking-wider px-5 py-3">Type</th>
                <th className="text-left text-xs font-medium text-muted-foreground uppercase tracking-wider px-5 py-3 hidden md:table-cell">Reference</th>
                <th className="text-right text-xs font-medium text-muted-foreground uppercase tracking-wider px-5 py-3">Amount</th>
                <th className="text-center text-xs font-medium text-muted-foreground uppercase tracking-wider px-5 py-3 hidden sm:table-cell">Payment</th>
                <th className="text-left text-xs font-medium text-muted-foreground uppercase tracking-wider px-5 py-3 hidden lg:table-cell">Date</th>
                <th className="text-right text-xs font-medium text-muted-foreground uppercase tracking-wider px-5 py-3">Actions</th>
              </tr>
            </thead>
            <tbody className="divide-y divide-border">
              {paginated.map((t) => (
                <tr key={t.id} className="hover:bg-muted/30 transition-colors">
                  <td className="px-5 py-3.5"><span className="text-sm font-medium text-foreground">{t.transactionNumber}</span></td>
                  <td className="px-5 py-3.5"><span className="text-sm text-foreground">{t.customerName}</span></td>
                  <td className="px-5 py-3.5 text-center"><span className={cn("inline-flex items-center px-2.5 py-0.5 rounded-full text-xs font-medium border capitalize", typeColors[t.type])}>{t.type}</span></td>
                  <td className="px-5 py-3.5 hidden md:table-cell"><span className="text-sm font-mono text-muted-foreground">{t.reference}</span></td>
                  <td className="px-5 py-3.5 text-right"><span className={cn("text-sm font-semibold", t.amount >= 0 ? "text-foreground" : "text-destructive")}>{t.amount >= 0 ? formatCurrency(t.amount) : `-${formatCurrency(Math.abs(t.amount))}`}</span></td>
                  <td className="px-5 py-3.5 text-center hidden sm:table-cell"><span className="text-sm text-muted-foreground">{t.paymentMethod}</span></td>
                  <td className="px-5 py-3.5 hidden lg:table-cell"><span className="text-sm text-muted-foreground">{formatDate(t.date)}</span></td>
                  <td className="px-5 py-3.5 text-right"><button className="p-1 rounded-lg hover:bg-muted transition-colors"><Eye className="h-4 w-4 text-muted-foreground" /></button></td>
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
    </div>
  );
}
