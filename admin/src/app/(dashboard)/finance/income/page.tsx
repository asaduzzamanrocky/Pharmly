"use client";

import { useState } from "react";
import { cn, formatCurrency, formatDate } from "@/lib/utils";
import { Button } from "@/components/ui/button";
import { Search, Download, ChevronLeft, ChevronRight, TrendingUp, DollarSign, ShoppingCart, CreditCard } from "lucide-react";

interface IncomeEntry {
  id: string;
  incomeNumber: string;
  source: string;
  description: string;
  amount: number;
  paymentMethod: string;
  date: string;
  reference: string;
}

const demoIncome: IncomeEntry[] = [
  { id: "1", incomeNumber: "INC-2024-001", source: "Sales", description: "Daily POS sales revenue", amount: 4280.00, paymentMethod: "Mixed", date: "2024-12-15", reference: "POS-DAILY-1215" },
  { id: "2", incomeNumber: "INC-2024-002", source: "Sales", description: "Online order deliveries", amount: 1850.00, paymentMethod: "Online", date: "2024-12-15", reference: "ONL-1215" },
  { id: "3", incomeNumber: "INC-2024-003", source: "Services", description: "Health consultation fees", amount: 350.00, paymentMethod: "Cash", date: "2024-12-15", reference: "SVC-1215-001" },
  { id: "4", incomeNumber: "INC-2024-004", source: "Sales", description: "Daily POS sales revenue", amount: 3920.00, paymentMethod: "Mixed", date: "2024-12-14", reference: "POS-DAILY-1214" },
  { id: "5", incomeNumber: "INC-2024-005", source: "Refunds", description: "Supplier refund - damaged goods", amount: 450.00, paymentMethod: "Bank Transfer", date: "2024-12-14", reference: "REF-SUP-001" },
  { id: "6", incomeNumber: "INC-2024-006", source: "Services", description: "Blood pressure monitoring service", amount: 120.00, paymentMethod: "Cash", date: "2024-12-14", reference: "SVC-1214-002" },
  { id: "7", incomeNumber: "INC-2024-007", source: "Sales", description: "Daily POS sales revenue", amount: 4150.00, paymentMethod: "Mixed", date: "2024-12-13", reference: "POS-DAILY-1213" },
  { id: "8", incomeNumber: "INC-2024-008", source: "Other", description: "Commission from insurance partner", amount: 780.00, paymentMethod: "Bank Transfer", date: "2024-12-13", reference: "COMM-Q4-001" },
];

const sourceColors: Record<string, string> = {
  Sales: "bg-success/10 text-success border-success/20",
  Services: "bg-info/10 text-info border-info/20",
  Refunds: "bg-warning/10 text-warning border-warning/20",
  Other: "bg-primary/10 text-primary border-primary/20",
};

const sources = ["All", "Sales", "Services", "Refunds", "Other"];

export default function IncomePage() {
  const [search, setSearch] = useState("");
  const [sourceFilter, setSourceFilter] = useState("All");
  const [currentPage, setCurrentPage] = useState(1);
  const itemsPerPage = 8;

  const filtered = demoIncome.filter((i) => {
    const matchSearch =
      i.incomeNumber.toLowerCase().includes(search.toLowerCase()) ||
      i.description.toLowerCase().includes(search.toLowerCase());
    const matchSource = sourceFilter === "All" || i.source === sourceFilter;
    return matchSearch && matchSource;
  });

  const totalPages = Math.ceil(filtered.length / itemsPerPage);
  const paginated = filtered.slice((currentPage - 1) * itemsPerPage, currentPage * itemsPerPage);
  const totalIncome = filtered.reduce((sum, i) => sum + i.amount, 0);

  return (
    <div className="space-y-6">
      <div className="flex flex-col sm:flex-row sm:items-center sm:justify-between gap-4">
        <div>
          <h1 className="text-2xl font-bold text-foreground">Income</h1>
          <p className="text-muted-foreground mt-1">Track all revenue and income sources ({filtered.length} entries)</p>
        </div>
        <Button variant="outline"><Download className="h-4 w-4 mr-2" /> Export</Button>
      </div>

      <div className="grid grid-cols-1 sm:grid-cols-4 gap-4">
        <div className="bg-card rounded-xl border border-border p-4">
          <div className="flex items-center gap-3">
            <div className="w-10 h-10 rounded-lg bg-success/10 flex items-center justify-center"><DollarSign className="h-5 w-5 text-success" /></div>
            <div><p className="text-xs font-medium text-muted-foreground">Total Income</p><p className="text-xl font-bold text-success">{formatCurrency(totalIncome)}</p></div>
          </div>
        </div>
        <div className="bg-card rounded-xl border border-border p-4">
          <div className="flex items-center gap-3">
            <div className="w-10 h-10 rounded-lg bg-info/10 flex items-center justify-center"><ShoppingCart className="h-5 w-5 text-info" /></div>
            <div><p className="text-xs font-medium text-muted-foreground">Sales</p><p className="text-xl font-bold text-foreground">{formatCurrency(demoIncome.filter((i) => i.source === "Sales").reduce((s, i) => s + i.amount, 0))}</p></div>
          </div>
        </div>
        <div className="bg-card rounded-xl border border-border p-4">
          <div className="flex items-center gap-3">
            <div className="w-10 h-10 rounded-lg bg-primary/10 flex items-center justify-center"><CreditCard className="h-5 w-5 text-primary" /></div>
            <div><p className="text-xs font-medium text-muted-foreground">Services</p><p className="text-xl font-bold text-foreground">{formatCurrency(demoIncome.filter((i) => i.source === "Services").reduce((s, i) => s + i.amount, 0))}</p></div>
          </div>
        </div>
        <div className="bg-card rounded-xl border border-border p-4">
          <div className="flex items-center gap-3">
            <div className="w-10 h-10 rounded-lg bg-warning/10 flex items-center justify-center"><TrendingUp className="h-5 w-5 text-warning" /></div>
            <div><p className="text-xs font-medium text-muted-foreground">Other</p><p className="text-xl font-bold text-foreground">{formatCurrency(demoIncome.filter((i) => i.source === "Other" || i.source === "Refunds").reduce((s, i) => s + i.amount, 0))}</p></div>
          </div>
        </div>
      </div>

      <div className="bg-card rounded-xl border border-border p-4">
        <div className="flex flex-col sm:flex-row gap-3">
          <div className="relative flex-1">
            <Search className="absolute left-3 top-1/2 -translate-y-1/2 h-4 w-4 text-muted-foreground" />
            <input type="text" placeholder="Search income..." value={search} onChange={(e) => { setSearch(e.target.value); setCurrentPage(1); }} className="w-full pl-9 pr-4 py-2.5 rounded-lg border border-border bg-background text-sm focus:outline-none focus:ring-2 focus:ring-accent/30 focus:border-accent transition-all" />
          </div>
          <select value={sourceFilter} onChange={(e) => { setSourceFilter(e.target.value); setCurrentPage(1); }} className="px-3 py-2.5 rounded-lg border border-border bg-background text-sm">
            {sources.map((s) => (<option key={s} value={s}>{s}</option>))}
          </select>
        </div>
      </div>

      <div className="bg-card rounded-xl border border-border overflow-hidden">
        <div className="overflow-x-auto">
          <table className="w-full">
            <thead>
              <tr className="border-b border-border">
                <th className="text-left text-xs font-medium text-muted-foreground uppercase tracking-wider px-5 py-3">Income #</th>
                <th className="text-left text-xs font-medium text-muted-foreground uppercase tracking-wider px-5 py-3">Description</th>
                <th className="text-center text-xs font-medium text-muted-foreground uppercase tracking-wider px-5 py-3 hidden md:table-cell">Source</th>
                <th className="text-right text-xs font-medium text-muted-foreground uppercase tracking-wider px-5 py-3">Amount</th>
                <th className="text-center text-xs font-medium text-muted-foreground uppercase tracking-wider px-5 py-3 hidden sm:table-cell">Method</th>
                <th className="text-left text-xs font-medium text-muted-foreground uppercase tracking-wider px-5 py-3 hidden lg:table-cell">Date</th>
              </tr>
            </thead>
            <tbody className="divide-y divide-border">
              {paginated.map((i) => (
                <tr key={i.id} className="hover:bg-muted/30 transition-colors">
                  <td className="px-5 py-3.5"><span className="text-sm font-medium text-foreground">{i.incomeNumber}</span></td>
                  <td className="px-5 py-3.5">
                    <p className="text-sm font-medium text-foreground">{i.description}</p>
                    <p className="text-xs text-muted-foreground font-mono">{i.reference}</p>
                  </td>
                  <td className="px-5 py-3.5 text-center hidden md:table-cell"><span className={cn("inline-flex items-center px-2.5 py-0.5 rounded-full text-xs font-medium border", sourceColors[i.source])}>{i.source}</span></td>
                  <td className="px-5 py-3.5 text-right"><span className="text-sm font-semibold text-success">{formatCurrency(i.amount)}</span></td>
                  <td className="px-5 py-3.5 text-center hidden sm:table-cell"><span className="text-sm text-muted-foreground">{i.paymentMethod}</span></td>
                  <td className="px-5 py-3.5 hidden lg:table-cell"><span className="text-sm text-muted-foreground">{formatDate(i.date)}</span></td>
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
