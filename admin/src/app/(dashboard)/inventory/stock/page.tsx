"use client";

import { useState } from "react";
import { cn } from "@/lib/utils";
import { Button } from "@/components/ui/button";
import { Search, Download, ChevronLeft, ChevronRight } from "lucide-react";

interface StockItem {
  id: string;
  medicineName: string;
  sku: string;
  location: string;
  available: number;
  reserved: number;
  reorderLevel: number;
  status: string;
  lastUpdated: string;
}

const demoStock: StockItem[] = [
  { id: "1", medicineName: "Amoxicillin 500mg", sku: "MED-001", location: "Shelf A1", available: 156, reserved: 10, reorderLevel: 50, status: "in-stock", lastUpdated: "2024-12-15" },
  { id: "2", medicineName: "Paracetamol 500mg", sku: "MED-002", location: "Shelf A2", available: 420, reserved: 20, reorderLevel: 100, status: "in-stock", lastUpdated: "2024-12-15" },
  { id: "3", medicineName: "Metformin 500mg", sku: "MED-004", location: "Shelf B1", available: 45, reserved: 5, reorderLevel: 50, status: "low-stock", lastUpdated: "2024-12-14" },
  { id: "4", medicineName: "Ciprofloxacin 500mg", sku: "MED-009", location: "Shelf A3", available: 0, reserved: 0, reorderLevel: 30, status: "out-of-stock", lastUpdated: "2024-12-13" },
  { id: "5", medicineName: "Losartan 50mg", sku: "MED-011", location: "Shelf C1", available: 8, reserved: 2, reorderLevel: 25, status: "low-stock", lastUpdated: "2024-12-12" },
  { id: "6", medicineName: "Azithromycin 250mg", sku: "MED-013", location: "Shelf A4", available: 3, reserved: 0, reorderLevel: 20, status: "low-stock", lastUpdated: "2024-12-11" },
  { id: "7", medicineName: "Omeprazole 20mg", sku: "MED-003", location: "Shelf B2", available: 89, reserved: 8, reorderLevel: 30, status: "in-stock", lastUpdated: "2024-12-15" },
  { id: "8", medicineName: "Amlodipine 5mg", sku: "MED-005", location: "Shelf C2", available: 78, reserved: 5, reorderLevel: 30, status: "in-stock", lastUpdated: "2024-12-14" },
  { id: "9", medicineName: "Cetirizine 10mg", sku: "MED-006", location: "Shelf D1", available: 210, reserved: 15, reorderLevel: 50, status: "in-stock", lastUpdated: "2024-12-15" },
  { id: "10", medicineName: "Vitamin D3 1000IU", sku: "MED-008", location: "Shelf E1", available: 167, reserved: 10, reorderLevel: 40, status: "in-stock", lastUpdated: "2024-12-14" },
];

const statusColors: Record<string, string> = {
  "in-stock": "bg-success/10 text-success border-success/20",
  "low-stock": "bg-warning/10 text-warning border-warning/20",
  "out-of-stock": "bg-destructive/10 text-destructive border-destructive/20",
};

export default function StockPage() {
  const [search, setSearch] = useState("");
  const [filter, setFilter] = useState("all");
  const [page, setPage] = useState(1);

  const filtered = demoStock.filter((s) => {
    const matchSearch = s.medicineName.toLowerCase().includes(search.toLowerCase()) || s.sku.toLowerCase().includes(search.toLowerCase());
    const matchFilter = filter === "all" || s.status === filter;
    return matchSearch && matchFilter;
  });

  return (
    <div className="space-y-6">
      <div className="flex flex-col sm:flex-row sm:items-center sm:justify-between gap-4">
        <div>
          <h1 className="text-2xl font-bold text-foreground">Stock Levels</h1>
          <p className="text-muted-foreground mt-1">Monitor current inventory levels across all locations</p>
        </div>
        <Button variant="outline"><Download className="h-4 w-4 mr-2" /> Export</Button>
      </div>

      <div className="bg-card rounded-xl border border-border p-4">
        <div className="flex flex-col sm:flex-row gap-3">
          <div className="relative flex-1">
            <Search className="absolute left-3 top-1/2 -translate-y-1/2 h-4 w-4 text-muted-foreground" />
            <input type="text" placeholder="Search..." value={search} onChange={(e) => setSearch(e.target.value)} className="w-full pl-9 pr-4 py-2.5 rounded-lg border border-border bg-background text-sm focus:outline-none focus:ring-2 focus:ring-accent/30" />
          </div>
          <select value={filter} onChange={(e) => setFilter(e.target.value)} className="px-3 py-2.5 rounded-lg border border-border bg-background text-sm">
            <option value="all">All Status</option>
            <option value="in-stock">In Stock</option>
            <option value="low-stock">Low Stock</option>
            <option value="out-of-stock">Out of Stock</option>
          </select>
        </div>
      </div>

      <div className="bg-card rounded-xl border border-border overflow-hidden">
        <div className="overflow-x-auto">
          <table className="w-full">
            <thead>
              <tr className="border-b border-border">
                <th className="text-left text-xs font-medium text-muted-foreground uppercase tracking-wider px-5 py-3">Medicine</th>
                <th className="text-left text-xs font-medium text-muted-foreground uppercase tracking-wider px-5 py-3 hidden md:table-cell">Location</th>
                <th className="text-right text-xs font-medium text-muted-foreground uppercase tracking-wider px-5 py-3">Available</th>
                <th className="text-right text-xs font-medium text-muted-foreground uppercase tracking-wider px-5 py-3 hidden sm:table-cell">Reserved</th>
                <th className="text-right text-xs font-medium text-muted-foreground uppercase tracking-wider px-5 py-3 hidden sm:table-cell">Reorder</th>
                <th className="text-center text-xs font-medium text-muted-foreground uppercase tracking-wider px-5 py-3">Status</th>
              </tr>
            </thead>
            <tbody className="divide-y divide-border">
              {filtered.map((item) => (
                <tr key={item.id} className="hover:bg-muted/30 transition-colors">
                  <td className="px-5 py-3.5">
                    <p className="text-sm font-medium text-foreground">{item.medicineName}</p>
                    <p className="text-xs text-muted-foreground font-mono">{item.sku}</p>
                  </td>
                  <td className="px-5 py-3.5 hidden md:table-cell"><span className="text-sm text-foreground">{item.location}</span></td>
                  <td className="px-5 py-3.5 text-right"><span className={cn("text-sm font-semibold", item.available === 0 ? "text-destructive" : item.available <= item.reorderLevel ? "text-warning" : "text-foreground")}>{item.available}</span></td>
                  <td className="px-5 py-3.5 text-right hidden sm:table-cell"><span className="text-sm text-muted-foreground">{item.reserved}</span></td>
                  <td className="px-5 py-3.5 text-right hidden sm:table-cell"><span className="text-sm text-muted-foreground">{item.reorderLevel}</span></td>
                  <td className="px-5 py-3.5 text-center"><span className={cn("inline-flex items-center px-2.5 py-0.5 rounded-full text-xs font-medium border capitalize", statusColors[item.status])}>{item.status.replace("-", " ")}</span></td>
                </tr>
              ))}
            </tbody>
          </table>
        </div>
      </div>
    </div>
  );
}
