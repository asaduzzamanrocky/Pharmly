"use client";

import { useState } from "react";
import { formatCurrency } from "@/lib/utils";
import { Button } from "@/components/ui/button";
import { Download, Package, AlertTriangle, Ban, TrendingUp, BarChart3 } from "lucide-react";

const categoryStock = [
  { category: "Antibiotics", items: 45, value: 12800 },
  { category: "Analgesics", items: 38, value: 8400 },
  { category: "Cardiovascular", items: 32, value: 15600 },
  { category: "Diabetes", items: 28, value: 11200 },
  { category: "Respiratory", items: 24, value: 9800 },
  { category: "Antihistamines", items: 22, value: 4500 },
  { category: "Gastrointestinal", items: 30, value: 8900 },
  { category: "Vitamins", items: 35, value: 6200 },
];

const lowStockItems = [
  { name: "Losartan 50mg", stock: 8, reorder: 20, category: "Cardiovascular" },
  { name: "Azithromycin 250mg", stock: 3, reorder: 15, category: "Antibiotics" },
  { name: "Metformin 500mg", stock: 45, reorder: 50, category: "Diabetes" },
  { name: "Salbutamol Inhaler", stock: 34, reorder: 40, category: "Respiratory" },
];

const topValueItems = [
  { name: "Atorvastatin 20mg", stock: 95, unitPrice: 23.99, totalValue: 2279.05 },
  { name: "Amlodipine 5mg", stock: 78, unitPrice: 19.99, totalValue: 1559.22 },
  { name: "Pantoprazole 40mg", stock: 92, unitPrice: 20.99, totalValue: 1931.08 },
  { name: "Salbutamol Inhaler", stock: 34, unitPrice: 38.99, totalValue: 1325.66 },
  { name: "Omeprazole 20mg", stock: 89, unitPrice: 18.50, totalValue: 1646.50 },
];

export default function InventoryReportsPage() {
  const [dateFrom, setDateFrom] = useState("2024-07-01");
  const [dateTo, setDateTo] = useState("2024-12-31");
  const totalItems = categoryStock.reduce((sum, c) => sum + c.items, 0);
  const totalValue = categoryStock.reduce((sum, c) => sum + c.value, 0);
  const maxItems = Math.max(...categoryStock.map((c) => c.items));

  return (
    <div className="space-y-6">
      <div className="flex flex-col sm:flex-row sm:items-center sm:justify-between gap-4">
        <div>
          <h1 className="text-2xl font-bold text-foreground">Inventory Reports</h1>
          <p className="text-muted-foreground mt-1">Monitor stock levels and inventory value</p>
        </div>
        <Button variant="outline"><Download className="h-4 w-4 mr-2" /> Export Report</Button>
      </div>

      <div className="bg-card rounded-xl border border-border p-4">
        <div className="flex flex-col sm:flex-row gap-3 items-end">
          <div className="flex-1">
            <label className="text-xs font-medium text-muted-foreground mb-1 block">From</label>
            <input type="date" value={dateFrom} onChange={(e) => setDateFrom(e.target.value)} className="w-full px-3 py-2.5 rounded-lg border border-border bg-background text-sm focus:outline-none focus:ring-2 focus:ring-accent/30" />
          </div>
          <div className="flex-1">
            <label className="text-xs font-medium text-muted-foreground mb-1 block">To</label>
            <input type="date" value={dateTo} onChange={(e) => setDateTo(e.target.value)} className="w-full px-3 py-2.5 rounded-lg border border-border bg-background text-sm focus:outline-none focus:ring-2 focus:ring-accent/30" />
          </div>
          <Button>Apply</Button>
        </div>
      </div>

      <div className="grid grid-cols-1 sm:grid-cols-4 gap-4">
        <div className="bg-card rounded-xl border border-border p-4">
          <div className="flex items-center gap-3">
            <div className="w-10 h-10 rounded-lg bg-primary/10 flex items-center justify-center"><Package className="h-5 w-5 text-primary" /></div>
            <div><p className="text-xs font-medium text-muted-foreground">Total Items</p><p className="text-xl font-bold text-foreground">{totalItems}</p></div>
          </div>
        </div>
        <div className="bg-card rounded-xl border border-border p-4">
          <div className="flex items-center gap-3">
            <div className="w-10 h-10 rounded-lg bg-success/10 flex items-center justify-center"><BarChart3 className="h-5 w-5 text-success" /></div>
            <div><p className="text-xs font-medium text-muted-foreground">Inventory Value</p><p className="text-xl font-bold text-foreground">{formatCurrency(totalValue)}</p></div>
          </div>
        </div>
        <div className="bg-card rounded-xl border border-border p-4">
          <div className="flex items-center gap-3">
            <div className="w-10 h-10 rounded-lg bg-warning/10 flex items-center justify-center"><AlertTriangle className="h-5 w-5 text-warning" /></div>
            <div><p className="text-xs font-medium text-muted-foreground">Low Stock</p><p className="text-xl font-bold text-warning">{lowStockItems.length}</p></div>
          </div>
        </div>
        <div className="bg-card rounded-xl border border-border p-4">
          <div className="flex items-center gap-3">
            <div className="w-10 h-10 rounded-lg bg-destructive/10 flex items-center justify-center"><Ban className="h-5 w-5 text-destructive" /></div>
            <div><p className="text-xs font-medium text-muted-foreground">Out of Stock</p><p className="text-xl font-bold text-destructive">7</p></div>
          </div>
        </div>
      </div>

      <div className="bg-card rounded-xl border border-border p-5">
        <h2 className="font-semibold text-foreground mb-4">Stock by Category</h2>
        <div className="flex items-end gap-3 h-48">
          {categoryStock.map((c) => (
            <div key={c.category} className="flex-1 flex flex-col items-center gap-1">
              <span className="text-xs font-medium text-foreground">{c.items}</span>
              <div className="w-full bg-primary/20 rounded-t-lg transition-all" style={{ height: `${(c.items / maxItems) * 100}%` }} />
              <span className="text-xs text-muted-foreground truncate w-full text-center">{c.category.slice(0, 5)}</span>
            </div>
          ))}
        </div>
      </div>

      <div className="grid grid-cols-1 lg:grid-cols-2 gap-6">
        <div className="bg-card rounded-xl border border-border overflow-hidden">
          <div className="px-5 py-4 border-b border-border"><h2 className="font-semibold text-foreground">Low Stock Alert</h2></div>
          <div className="overflow-x-auto">
          <table className="w-full">
            <thead><tr className="border-b border-border"><th className="text-left text-xs font-medium text-muted-foreground uppercase px-5 py-3">Medicine</th><th className="text-right text-xs font-medium text-muted-foreground uppercase px-5 py-3">Stock</th><th className="text-right text-xs font-medium text-muted-foreground uppercase px-5 py-3">Reorder</th></tr></thead>
            <tbody className="divide-y divide-border">
              {lowStockItems.map((item, i) => (
                <tr key={i} className="hover:bg-muted/30">
                  <td className="px-5 py-3"><p className="text-sm font-medium text-foreground">{item.name}</p><p className="text-xs text-muted-foreground">{item.category}</p></td>
                  <td className="px-5 py-3 text-right"><span className="text-sm font-semibold text-warning">{item.stock}</span></td>
                  <td className="px-5 py-3 text-right"><span className="text-sm text-muted-foreground">{item.reorder}</span></td>
                </tr>
              ))}
            </tbody>
          </table>
          </div>
        </div>

        <div className="bg-card rounded-xl border border-border overflow-hidden">
          <div className="px-5 py-4 border-b border-border"><h2 className="font-semibold text-foreground">Top Inventory Value</h2></div>
          <div className="overflow-x-auto">
          <table className="w-full">
            <thead><tr className="border-b border-border"><th className="text-left text-xs font-medium text-muted-foreground uppercase px-5 py-3">Medicine</th><th className="text-right text-xs font-medium text-muted-foreground uppercase px-5 py-3">Stock</th><th className="text-right text-xs font-medium text-muted-foreground uppercase px-5 py-3">Value</th></tr></thead>
            <tbody className="divide-y divide-border">
              {topValueItems.map((item, i) => (
                <tr key={i} className="hover:bg-muted/30">
                  <td className="px-5 py-3 text-sm font-medium text-foreground">{item.name}</td>
                  <td className="px-5 py-3 text-right text-sm text-foreground">{item.stock}</td>
                  <td className="px-5 py-3 text-right text-sm font-semibold text-foreground">{formatCurrency(item.totalValue)}</td>
                </tr>
              ))}
            </tbody>
          </table>
          </div>
        </div>
      </div>
    </div>
  );
}
