"use client";

import { useState } from "react";
import { cn, formatCurrency, formatDate } from "@/lib/utils";
import { Button } from "@/components/ui/button";
import { Search, Download, ChevronLeft, ChevronRight, Eye, ArrowUpCircle, ArrowDownCircle, Filter } from "lucide-react";

interface Transaction {
  id: string;
  transactionNumber: string;
  type: string;
  category: string;
  description: string;
  amount: number;
  paymentMethod: string;
  reference: string;
  date: string;
}

const demoTransactions: Transaction[] = [
  { id: "1", transactionNumber: "TXN-2024-001", type: "income", category: "Sales", description: "POS Sale - Invoice PH2401-0001", amount: 151.25, paymentMethod: "Cash", reference: "PH2401-0001", date: "2024-12-15" },
  { id: "2", transactionNumber: "TXN-2024-002", type: "income", category: "Sales", description: "POS Sale - Invoice PH2401-0002", amount: 93.50, paymentMethod: "Card", reference: "PH2401-0002", date: "2024-12-15" },
  { id: "3", transactionNumber: "TXN-2024-003", type: "expense", category: "Supplies", description: "Packaging materials purchase", amount: -150.00, paymentMethod: "Cash", reference: "EXP-2024-005", date: "2024-12-15" },
  { id: "4", transactionNumber: "TXN-2024-004", type: "income", category: "Payments", description: "Customer payment - John Smith", amount: 200.00, paymentMethod: "Cash", reference: "PAY-2024-001", date: "2024-12-15" },
  { id: "5", transactionNumber: "TXN-2024-005", type: "expense", category: "Utilities", description: "Internet bill payment", amount: -120.00, paymentMethod: "Online", reference: "EXP-2024-008", date: "2024-12-14" },
  { id: "6", transactionNumber: "TXN-2024-006", type: "income", category: "Sales", description: "POS Sale - Invoice PH2401-0003", amount: 231.00, paymentMethod: "Cash", reference: "PH2401-0003", date: "2024-12-14" },
  { id: "7", transactionNumber: "TXN-2024-007", type: "expense", category: "Rent", description: "Monthly pharmacy rent", amount: -3500.00, paymentMethod: "Bank Transfer", reference: "EXP-2024-001", date: "2024-12-14" },
  { id: "8", transactionNumber: "TXN-2024-008", type: "income", category: "Services", description: "Health consultation fee", amount: 350.00, paymentMethod: "Cash", reference: "SVC-1215-001", date: "2024-12-13" },
  { id: "9", transactionNumber: "TXN-2024-009", type: "expense", category: "Salaries", description: "Staff salary payment", amount: -4200.00, paymentMethod: "Bank Transfer", reference: "EXP-2024-003", date: "2024-12-13" },
  { id: "10", transactionNumber: "TXN-2024-010", type: "income", category: "Sales", description: "POS Sale - Invoice PH2401-0005", amount: 311.30, paymentMethod: "Bank Transfer", reference: "PH2401-0005", date: "2024-12-13" },
];

export default function FinancialTransactionsPage() {
  const [search, setSearch] = useState("");
  const [typeFilter, setTypeFilter] = useState("all");
  const [currentPage, setCurrentPage] = useState(1);
  const itemsPerPage = 8;

  const filtered = demoTransactions.filter((t) => {
    const matchSearch =
      t.transactionNumber.toLowerCase().includes(search.toLowerCase()) ||
      t.description.toLowerCase().includes(search.toLowerCase()) ||
      t.reference.toLowerCase().includes(search.toLowerCase());
    const matchType = typeFilter === "all" || t.type === typeFilter;
    return matchSearch && matchType;
  });

  const totalPages = Math.ceil(filtered.length / itemsPerPage);
  const paginated = filtered.slice((currentPage - 1) * itemsPerPage, currentPage * itemsPerPage);

  const totalIncome = filtered.filter((t) => t.type === "income").reduce((sum, t) => sum + t.amount, 0);
  const totalExpenses = Math.abs(filtered.filter((t) => t.type === "expense").reduce((sum, t) => sum + t.amount, 0));

  return (
    <div className="space-y-6">
      <div className="flex flex-col sm:flex-row sm:items-center sm:justify-between gap-4">
        <div>
          <h1 className="text-2xl font-bold text-foreground">Financial Transactions</h1>
          <p className="text-muted-foreground mt-1">Complete view of all financial transactions ({filtered.length} transactions)</p>
        </div>
        <Button variant="outline"><Download className="h-4 w-4 mr-2" /> Export</Button>
      </div>

      <div className="grid grid-cols-1 sm:grid-cols-3 gap-4">
        <div className="bg-card rounded-xl border border-border p-4">
          <p className="text-xs font-medium text-muted-foreground">Total Income</p>
          <p className="text-2xl font-bold text-success mt-1">{formatCurrency(totalIncome)}</p>
        </div>
        <div className="bg-card rounded-xl border border-border p-4">
          <p className="text-xs font-medium text-muted-foreground">Total Expenses</p>
          <p className="text-2xl font-bold text-destructive mt-1">{formatCurrency(totalExpenses)}</p>
        </div>
        <div className="bg-card rounded-xl border border-border p-4">
          <p className="text-xs font-medium text-muted-foreground">Net Balance</p>
          <p className={cn("text-2xl font-bold mt-1", totalIncome - totalExpenses >= 0 ? "text-success" : "text-destructive")}>{formatCurrency(totalIncome - totalExpenses)}</p>
        </div>
      </div>

      <div className="bg-card rounded-xl border border-border p-4">
        <div className="flex flex-col sm:flex-row gap-3">
          <div className="relative flex-1">
            <Search className="absolute left-3 top-1/2 -translate-y-1/2 h-4 w-4 text-muted-foreground" />
            <input type="text" placeholder="Search transactions..." value={search} onChange={(e) => { setSearch(e.target.value); setCurrentPage(1); }} className="w-full pl-9 pr-4 py-2.5 rounded-lg border border-border bg-background text-sm focus:outline-none focus:ring-2 focus:ring-accent/30 focus:border-accent transition-all" />
          </div>
          <select value={typeFilter} onChange={(e) => { setTypeFilter(e.target.value); setCurrentPage(1); }} className="px-3 py-2.5 rounded-lg border border-border bg-background text-sm">
            <option value="all">All Types</option>
            <option value="income">Income</option>
            <option value="expense">Expense</option>
          </select>
        </div>
      </div>

      <div className="bg-card rounded-xl border border-border overflow-hidden">
        <div className="overflow-x-auto">
          <table className="w-full">
            <thead>
              <tr className="border-b border-border">
                <th className="text-left text-xs font-medium text-muted-foreground uppercase tracking-wider px-5 py-3">TXN #</th>
                <th className="text-left text-xs font-medium text-muted-foreground uppercase tracking-wider px-5 py-3">Description</th>
                <th className="text-center text-xs font-medium text-muted-foreground uppercase tracking-wider px-5 py-3 hidden md:table-cell">Category</th>
                <th className="text-right text-xs font-medium text-muted-foreground uppercase tracking-wider px-5 py-3">Amount</th>
                <th className="text-center text-xs font-medium text-muted-foreground uppercase tracking-wider px-5 py-3 hidden sm:table-cell">Method</th>
                <th className="text-left text-xs font-medium text-muted-foreground uppercase tracking-wider px-5 py-3 hidden lg:table-cell">Date</th>
                <th className="text-right text-xs font-medium text-muted-foreground uppercase tracking-wider px-5 py-3">Action</th>
              </tr>
            </thead>
            <tbody className="divide-y divide-border">
              {paginated.map((t) => (
                <tr key={t.id} className="hover:bg-muted/30 transition-colors">
                  <td className="px-5 py-3.5"><span className="text-sm font-medium text-foreground">{t.transactionNumber}</span></td>
                  <td className="px-5 py-3.5">
                    <div className="flex items-center gap-2">
                      {t.type === "income" ? <ArrowUpCircle className="h-4 w-4 text-success shrink-0" /> : <ArrowDownCircle className="h-4 w-4 text-destructive shrink-0" />}
                      <div>
                        <p className="text-sm font-medium text-foreground">{t.description}</p>
                        <p className="text-xs text-muted-foreground font-mono">{t.reference}</p>
                      </div>
                    </div>
                  </td>
                  <td className="px-5 py-3.5 text-center hidden md:table-cell"><span className="text-sm text-muted-foreground">{t.category}</span></td>
                  <td className="px-5 py-3.5 text-right"><span className={cn("text-sm font-semibold", t.type === "income" ? "text-success" : "text-destructive")}>{t.type === "income" ? "+" : ""}{formatCurrency(t.amount)}</span></td>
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
