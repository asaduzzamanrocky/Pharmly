"use client";

import { useState } from "react";
import { cn, formatDate, getExpiryStatus } from "@/lib/utils";
import { Button } from "@/components/ui/button";
import { Search, Download, ChevronLeft, ChevronRight } from "lucide-react";

interface Batch {
  id: string;
  medicineName: string;
  batchNumber: string;
  manufacturer: string;
  supplier: string;
  manufacturingDate: string;
  expiryDate: string;
  purchaseQuantity: number;
  remainingQuantity: number;
  purchasePrice: number;
  sellingPrice: number;
  status: "active" | "expired" | "depleted" | "quarantined";
}

const demoBatches: Batch[] = [
  { id: "1", medicineName: "Amoxicillin 500mg", batchNumber: "BAT-2024-001", manufacturer: "PharmaCorp", supplier: "PharmaCorp Distribution", manufacturingDate: "2024-01-15", expiryDate: "2025-01-15", purchaseQuantity: 500, remainingQuantity: 156, purchasePrice: 8.50, sellingPrice: 12.99, status: "active" },
  { id: "2", medicineName: "Paracetamol 500mg", batchNumber: "BAT-2024-002", manufacturer: "HealthFirst", supplier: "GlobalMed Supply", manufacturingDate: "2024-03-20", expiryDate: "2026-03-20", purchaseQuantity: 1000, remainingQuantity: 420, purchasePrice: 3.20, sellingPrice: 5.99, status: "active" },
  { id: "3", medicineName: "Ibuprofen 400mg", batchNumber: "BAT-2023-015", manufacturer: "HealthFirst", supplier: "GlobalMed Supply", manufacturingDate: "2023-06-10", expiryDate: "2024-06-10", purchaseQuantity: 300, remainingQuantity: 0, purchasePrice: 4.00, sellingPrice: 6.99, status: "expired" },
  { id: "4", medicineName: "Omeprazole 20mg", batchNumber: "BAT-2024-003", manufacturer: "MediCare", supplier: "MediCare Distributors", manufacturingDate: "2024-02-28", expiryDate: "2026-02-28", purchaseQuantity: 400, remainingQuantity: 89, purchasePrice: 12.00, sellingPrice: 18.50, status: "active" },
  { id: "5", medicineName: "Metformin 500mg", batchNumber: "BAT-2024-004", manufacturer: "PharmaCorp", supplier: "PharmaCorp Distribution", manufacturingDate: "2024-04-12", expiryDate: "2025-04-12", purchaseQuantity: 250, remainingQuantity: 45, purchasePrice: 10.00, sellingPrice: 15.99, status: "active" },
  { id: "6", medicineName: "Cetirizine 10mg", batchNumber: "BAT-2024-005", manufacturer: "MediCare", supplier: "MediCare Distributors", manufacturingDate: "2024-05-01", expiryDate: "2026-05-01", purchaseQuantity: 600, remainingQuantity: 210, purchasePrice: 4.50, sellingPrice: 7.99, status: "active" },
  { id: "7", medicineName: "Amoxicillin 250mg", batchNumber: "BAT-2024-006", manufacturer: "PharmaCorp", supplier: "PharmaCorp Distribution", manufacturingDate: "2024-06-15", expiryDate: "2024-12-22", purchaseQuantity: 200, remainingQuantity: 45, purchasePrice: 6.00, sellingPrice: 9.99, status: "active" },
  { id: "8", medicineName: "Salbutamol Inhaler", batchNumber: "BAT-2024-007", manufacturer: "GlobalMed", supplier: "GlobalMed Supply", manufacturingDate: "2024-01-20", expiryDate: "2025-01-20", purchaseQuantity: 100, remainingQuantity: 34, purchasePrice: 25.00, sellingPrice: 38.99, status: "active" },
  { id: "9", medicineName: "Paracetamol Syrup", batchNumber: "BAT-2023-020", manufacturer: "HealthFirst", supplier: "GlobalMed Supply", manufacturingDate: "2023-08-10", expiryDate: "2024-08-10", purchaseQuantity: 150, remainingQuantity: 0, purchasePrice: 5.00, sellingPrice: 8.50, status: "expired" },
  { id: "10", medicineName: "Vitamin D3 1000IU", batchNumber: "BAT-2024-008", manufacturer: "NutriPharm", supplier: "HealthFirst Pharmacy", manufacturingDate: "2024-07-01", expiryDate: "2026-07-01", purchaseQuantity: 500, remainingQuantity: 167, purchasePrice: 6.00, sellingPrice: 9.99, status: "active" },
];

const statusColors: Record<string, string> = {
  active: "bg-success/10 text-success border-success/20",
  expired: "bg-destructive/10 text-destructive border-destructive/20",
  depleted: "bg-muted text-muted-foreground border-border",
  quarantined: "bg-warning/10 text-warning border-warning/20",
};

export default function BatchesPage() {
  const [search, setSearch] = useState("");
  const [statusFilter, setStatusFilter] = useState("all");
  const [currentPage, setCurrentPage] = useState(1);
  const itemsPerPage = 10;

  const filtered = demoBatches.filter((b) => {
    const matchSearch = b.medicineName.toLowerCase().includes(search.toLowerCase()) ||
      b.batchNumber.toLowerCase().includes(search.toLowerCase());
    const matchStatus = statusFilter === "all" || b.status === statusFilter;
    return matchSearch && matchStatus;
  });

  const totalPages = Math.ceil(filtered.length / itemsPerPage);
  const paginated = filtered.slice((currentPage - 1) * itemsPerPage, currentPage * itemsPerPage);

  return (
    <div className="space-y-6">
      <div className="flex flex-col sm:flex-row sm:items-center sm:justify-between gap-4">
        <div>
          <h1 className="text-2xl font-bold text-foreground">Batches</h1>
          <p className="text-muted-foreground mt-1">Track medicine batches and expiry dates ({filtered.length} batches)</p>
        </div>
        <div className="flex gap-2">
          <Button variant="outline"><Download className="h-4 w-4 mr-2" /> Export</Button>
        </div>
      </div>

      <div className="bg-card rounded-xl border border-border p-4">
        <div className="flex flex-col sm:flex-row gap-3">
          <div className="relative flex-1">
            <Search className="absolute left-3 top-1/2 -translate-y-1/2 h-4 w-4 text-muted-foreground" />
            <input type="text" placeholder="Search by medicine name or batch number..." value={search} onChange={(e) => { setSearch(e.target.value); setCurrentPage(1); }} className="w-full pl-9 pr-4 py-2.5 rounded-lg border border-border bg-background text-sm focus:outline-none focus:ring-2 focus:ring-accent/30 focus:border-accent transition-all" />
          </div>
          <select value={statusFilter} onChange={(e) => { setStatusFilter(e.target.value); setCurrentPage(1); }} className="px-3 py-2.5 rounded-lg border border-border bg-background text-sm focus:outline-none focus:ring-2 focus:ring-accent/30">
            <option value="all">All Status</option>
            <option value="active">Active</option>
            <option value="expired">Expired</option>
            <option value="depleted">Depleted</option>
            <option value="quarantined">Quarantined</option>
          </select>
        </div>
      </div>

      <div className="bg-card rounded-xl border border-border overflow-hidden">
        <div className="overflow-x-auto">
          <table className="w-full">
            <thead>
              <tr className="border-b border-border">
                <th className="text-left text-xs font-medium text-muted-foreground uppercase tracking-wider px-5 py-3">Medicine</th>
                <th className="text-left text-xs font-medium text-muted-foreground uppercase tracking-wider px-5 py-3 hidden md:table-cell">Batch No.</th>
                <th className="text-left text-xs font-medium text-muted-foreground uppercase tracking-wider px-5 py-3 hidden lg:table-cell">Expiry</th>
                <th className="text-right text-xs font-medium text-muted-foreground uppercase tracking-wider px-5 py-3">Remaining</th>
                <th className="text-right text-xs font-medium text-muted-foreground uppercase tracking-wider px-5 py-3 hidden sm:table-cell">Price</th>
                <th className="text-center text-xs font-medium text-muted-foreground uppercase tracking-wider px-5 py-3">Status</th>
              </tr>
            </thead>
            <tbody className="divide-y divide-border">
              {paginated.map((batch) => {
                const expiryStatus = getExpiryStatus(batch.expiryDate);
                return (
                  <tr key={batch.id} className="hover:bg-muted/30 transition-colors">
                    <td className="px-5 py-3.5">
                      <p className="text-sm font-medium text-foreground">{batch.medicineName}</p>
                      <p className="text-xs text-muted-foreground">{batch.supplier}</p>
                    </td>
                    <td className="px-5 py-3.5 hidden md:table-cell">
                      <span className="text-sm font-mono text-foreground">{batch.batchNumber}</span>
                    </td>
                    <td className="px-5 py-3.5 hidden lg:table-cell">
                      <div>
                        <p className="text-sm text-foreground">{formatDate(batch.expiryDate)}</p>
                        <span className={cn("text-xs", expiryStatus.color.split(" ")[1])}>{expiryStatus.label}</span>
                      </div>
                    </td>
                    <td className="px-5 py-3.5 text-right">
                      <span className="text-sm font-semibold text-foreground">{batch.remainingQuantity}</span>
                      <span className="text-xs text-muted-foreground"> / {batch.purchaseQuantity}</span>
                    </td>
                    <td className="px-5 py-3.5 text-right hidden sm:table-cell">
                      <span className="text-sm text-foreground">${batch.sellingPrice.toFixed(2)}</span>
                    </td>
                    <td className="px-5 py-3.5 text-center">
                      <span className={cn("inline-flex items-center px-2.5 py-0.5 rounded-full text-xs font-medium border capitalize", statusColors[batch.status])}>
                        {batch.status}
                      </span>
                    </td>
                  </tr>
                );
              })}
            </tbody>
          </table>
        </div>
        <div className="flex items-center justify-between px-5 py-3 border-t border-border">
          <p className="text-sm text-muted-foreground">Showing {((currentPage - 1) * itemsPerPage) + 1} to {Math.min(currentPage * itemsPerPage, filtered.length)} of {filtered.length}</p>
          <div className="flex items-center gap-1">
            <button onClick={() => setCurrentPage(Math.max(1, currentPage - 1))} disabled={currentPage === 1} className="p-2 rounded-lg hover:bg-muted disabled:opacity-50"><ChevronLeft className="h-4 w-4" /></button>
            <span className="text-sm text-foreground px-2">{currentPage} / {totalPages}</span>
            <button onClick={() => setCurrentPage(Math.min(totalPages, currentPage + 1))} disabled={currentPage === totalPages} className="p-2 rounded-lg hover:bg-muted disabled:opacity-50"><ChevronRight className="h-4 w-4" /></button>
          </div>
        </div>
      </div>
    </div>
  );
}
