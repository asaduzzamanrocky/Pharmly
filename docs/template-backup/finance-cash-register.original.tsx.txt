"use client";

import { useState } from "react";
import { cn, formatCurrency, formatDateTime } from "@/lib/utils";
import { Button } from "@/components/ui/button";
import { Plus, Search, Download, Eye, ChevronLeft, ChevronRight, Lock, Unlock, ArrowUpCircle, ArrowDownCircle, DollarSign, Clock } from "lucide-react";

interface CashRegisterEntry {
  id: string;
  type: string;
  amount: number;
  description: string;
  performedBy: string;
  date: string;
  balance: number;
}

const registerInfo = {
  registerId: "CR-2024-001",
  openedBy: "Sarah Wilson",
  openTime: "2024-12-15 08:00 AM",
  openingBalance: 500.00,
  currentBalance: 2847.50,
  status: "open",
};

const demoEntries: CashRegisterEntry[] = [
  { id: "1", type: "opening", amount: 500.00, description: "Opening balance", performedBy: "Sarah Wilson", date: "2024-12-15 08:00 AM", balance: 500.00 },
  { id: "2", type: "sale", amount: 151.25, description: "Sale - PH2401-0001", performedBy: "Sarah Wilson", date: "2024-12-15 08:45 AM", balance: 651.25 },
  { id: "3", type: "sale", amount: 93.50, description: "Sale - PH2401-0002", performedBy: "Sarah Wilson", date: "2024-12-15 09:30 AM", balance: 744.75 },
  { id: "4", type: "payment", amount: 200.00, description: "Customer payment - John Smith", performedBy: "Sarah Wilson", date: "2024-12-15 10:15 AM", balance: 944.75 },
  { id: "5", type: "sale", amount: 231.00, description: "Sale - PH2401-0003", performedBy: "Mike Johnson", date: "2024-12-15 11:00 AM", balance: 1175.75 },
  { id: "6", type: "expense", amount: -45.00, description: "Office supplies", performedBy: "Sarah Wilson", date: "2024-12-15 11:30 AM", balance: 1130.75 },
  { id: "7", type: "sale", amount: 70.40, description: "Sale - PH2401-0004", performedBy: "Mike Johnson", date: "2024-12-15 12:15 PM", balance: 1201.15 },
  { id: "8", type: "withdrawal", amount: -100.00, description: "Cash withdrawal for petty cash", performedBy: "Admin", date: "2024-12-15 01:00 PM", balance: 1101.15 },
  { id: "9", type: "sale", amount: 1546.35, description: "Multiple sales batch", performedBy: "Sarah Wilson", date: "2024-12-15 02:00 PM", balance: 2647.50 },
  { id: "10", type: "payment", amount: 200.00, description: "Customer payment - Emily Davis", performedBy: "Sarah Wilson", date: "2024-12-15 03:00 PM", balance: 2847.50 },
];

const typeConfig: Record<string, { color: string; icon: typeof ArrowUpCircle }> = {
  opening: { color: "bg-info/10 text-info", icon: DollarSign },
  sale: { color: "bg-success/10 text-success", icon: ArrowUpCircle },
  payment: { color: "bg-success/10 text-success", icon: ArrowUpCircle },
  expense: { color: "bg-destructive/10 text-destructive", icon: ArrowDownCircle },
  withdrawal: { color: "bg-destructive/10 text-destructive", icon: ArrowDownCircle },
};

export default function CashRegisterPage() {
  const [search, setSearch] = useState("");
  const [currentPage, setCurrentPage] = useState(1);
  const itemsPerPage = 8;

  const filtered = demoEntries.filter((e) =>
    e.description.toLowerCase().includes(search.toLowerCase())
  );

  const totalPages = Math.ceil(filtered.length / itemsPerPage);
  const paginated = filtered.slice((currentPage - 1) * itemsPerPage, currentPage * itemsPerPage);

  return (
    <div className="space-y-6">
      <div className="flex flex-col sm:flex-row sm:items-center sm:justify-between gap-4">
        <div>
          <h1 className="text-2xl font-bold text-foreground">Cash Register</h1>
          <p className="text-muted-foreground mt-1">Manage cash register sessions and transactions</p>
        </div>
        <div className="flex gap-2">
          <Button variant="outline"><Download className="h-4 w-4 mr-2" /> Export</Button>
          <Button variant="outline" className="text-destructive"><Lock className="h-4 w-4 mr-2" /> Close Register</Button>
        </div>
      </div>

      <div className="grid grid-cols-1 sm:grid-cols-4 gap-4">
        <div className="bg-card rounded-xl border border-border p-4">
          <p className="text-xs font-medium text-muted-foreground">Opening Balance</p>
          <p className="text-2xl font-bold text-foreground mt-1">{formatCurrency(registerInfo.openingBalance)}</p>
        </div>
        <div className="bg-card rounded-xl border border-border p-4">
          <p className="text-xs font-medium text-muted-foreground">Current Balance</p>
          <p className="text-2xl font-bold text-success mt-1">{formatCurrency(registerInfo.currentBalance)}</p>
        </div>
        <div className="bg-card rounded-xl border border-border p-4">
          <p className="text-xs font-medium text-muted-foreground">Status</p>
          <div className="flex items-center gap-2 mt-1">
            <div className="w-2 h-2 rounded-full bg-success animate-pulse" />
            <span className="text-lg font-bold text-foreground capitalize">{registerInfo.status}</span>
          </div>
        </div>
        <div className="bg-card rounded-xl border border-border p-4">
          <p className="text-xs font-medium text-muted-foreground">Opened By</p>
          <p className="text-sm font-semibold text-foreground mt-1">{registerInfo.openedBy}</p>
          <div className="flex items-center gap-1 mt-0.5">
            <Clock className="h-3 w-3 text-muted-foreground" />
            <p className="text-xs text-muted-foreground">{registerInfo.openTime}</p>
          </div>
        </div>
      </div>

      <div className="bg-card rounded-xl border border-border p-4">
        <div className="relative">
          <Search className="absolute left-3 top-1/2 -translate-y-1/2 h-4 w-4 text-muted-foreground" />
          <input type="text" placeholder="Search entries..." value={search} onChange={(e) => { setSearch(e.target.value); setCurrentPage(1); }} className="w-full pl-9 pr-4 py-2.5 rounded-lg border border-border bg-background text-sm focus:outline-none focus:ring-2 focus:ring-accent/30 focus:border-accent transition-all" />
        </div>
      </div>

      <div className="bg-card rounded-xl border border-border overflow-hidden">
        <div className="overflow-x-auto">
          <table className="w-full">
            <thead>
              <tr className="border-b border-border">
                <th className="text-left text-xs font-medium text-muted-foreground uppercase tracking-wider px-5 py-3">Type</th>
                <th className="text-left text-xs font-medium text-muted-foreground uppercase tracking-wider px-5 py-3">Description</th>
                <th className="text-left text-xs font-medium text-muted-foreground uppercase tracking-wider px-5 py-3 hidden md:table-cell">By</th>
                <th className="text-right text-xs font-medium text-muted-foreground uppercase tracking-wider px-5 py-3">Amount</th>
                <th className="text-right text-xs font-medium text-muted-foreground uppercase tracking-wider px-5 py-3 hidden sm:table-cell">Balance</th>
                <th className="text-left text-xs font-medium text-muted-foreground uppercase tracking-wider px-5 py-3 hidden lg:table-cell">Date</th>
              </tr>
            </thead>
            <tbody className="divide-y divide-border">
              {paginated.map((e) => {
                const config = typeConfig[e.type] || typeConfig.sale;
                const Icon = config.icon;
                return (
                  <tr key={e.id} className="hover:bg-muted/30 transition-colors">
                    <td className="px-5 py-3.5">
                      <div className="flex items-center gap-2">
                        <div className={cn("w-8 h-8 rounded-lg flex items-center justify-center", config.color)}>
                          <Icon className="h-4 w-4" />
                        </div>
                        <span className="text-sm font-medium text-foreground capitalize">{e.type}</span>
                      </div>
                    </td>
                    <td className="px-5 py-3.5"><span className="text-sm text-foreground">{e.description}</span></td>
                    <td className="px-5 py-3.5 hidden md:table-cell"><span className="text-sm text-muted-foreground">{e.performedBy}</span></td>
                    <td className="px-5 py-3.5 text-right"><span className={cn("text-sm font-semibold", e.amount >= 0 ? "text-success" : "text-destructive")}>{e.amount >= 0 ? "+" : ""}{formatCurrency(e.amount)}</span></td>
                    <td className="px-5 py-3.5 text-right hidden sm:table-cell"><span className="text-sm font-semibold text-foreground">{formatCurrency(e.balance)}</span></td>
                    <td className="px-5 py-3.5 hidden lg:table-cell"><span className="text-sm text-muted-foreground">{e.date}</span></td>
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
    </div>
  );
}
