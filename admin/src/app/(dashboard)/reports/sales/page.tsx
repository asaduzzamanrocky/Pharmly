"use client";

import { useState } from "react";
import { cn, formatCurrency, formatDate } from "@/lib/utils";
import { Button } from "@/components/ui/button";
import { Download, Calendar, TrendingUp, ShoppingCart, DollarSign, BarChart3 } from "lucide-react";

const salesData = [
  { month: "Jul", sales: 26700, orders: 145 },
  { month: "Aug", sales: 31200, orders: 168 },
  { month: "Sep", sales: 29800, orders: 155 },
  { month: "Oct", sales: 33500, orders: 178 },
  { month: "Nov", sales: 35200, orders: 192 },
  { month: "Dec", sales: 38100, orders: 205 },
];

const topMedicines = [
  { name: "Paracetamol 500mg", unitsSold: 312, revenue: 1560.00 },
  { name: "Vitamin D3 1000IU", unitsSold: 234, revenue: 1872.00 },
  { name: "Amoxicillin 500mg", unitsSold: 245, revenue: 2450.00 },
  { name: "Cetirizine 10mg", unitsSold: 198, revenue: 1188.00 },
  { name: "Omeprazole 20mg", unitsSold: 189, revenue: 2835.00 },
];

const topCashiers = [
  { name: "Sarah Wilson", sales: 42, amount: 6850.00 },
  { name: "Mike Johnson", sales: 35, amount: 5420.00 },
  { name: "Admin", sales: 28, amount: 4100.00 },
];

export default function SalesReportsPage() {
  const [dateFrom, setDateFrom] = useState("2024-07-01");
  const [dateTo, setDateTo] = useState("2024-12-31");

  const maxSales = Math.max(...salesData.map((d) => d.sales));

  return (
    <div className="space-y-6">
      <div className="flex flex-col sm:flex-row sm:items-center sm:justify-between gap-4">
        <div>
          <h1 className="text-2xl font-bold text-foreground">Sales Reports</h1>
          <p className="text-muted-foreground mt-1">Analyze your pharmacy sales performance</p>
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
          <Button><Calendar className="h-4 w-4 mr-2" /> Apply</Button>
        </div>
      </div>

      <div className="grid grid-cols-1 sm:grid-cols-4 gap-4">
        <div className="bg-card rounded-xl border border-border p-4">
          <div className="flex items-center gap-3">
            <div className="w-10 h-10 rounded-lg bg-success/10 flex items-center justify-center"><DollarSign className="h-5 w-5 text-success" /></div>
            <div><p className="text-xs font-medium text-muted-foreground">Total Sales</p><p className="text-xl font-bold text-foreground">{formatCurrency(194500)}</p></div>
          </div>
        </div>
        <div className="bg-card rounded-xl border border-border p-4">
          <div className="flex items-center gap-3">
            <div className="w-10 h-10 rounded-lg bg-info/10 flex items-center justify-center"><ShoppingCart className="h-5 w-5 text-info" /></div>
            <div><p className="text-xs font-medium text-muted-foreground">Total Orders</p><p className="text-xl font-bold text-foreground">1,043</p></div>
          </div>
        </div>
        <div className="bg-card rounded-xl border border-border p-4">
          <div className="flex items-center gap-3">
            <div className="w-10 h-10 rounded-lg bg-primary/10 flex items-center justify-center"><BarChart3 className="h-5 w-5 text-primary" /></div>
            <div><p className="text-xs font-medium text-muted-foreground">Avg. Order</p><p className="text-xl font-bold text-foreground">{formatCurrency(186.48)}</p></div>
          </div>
        </div>
        <div className="bg-card rounded-xl border border-border p-4">
          <div className="flex items-center gap-3">
            <div className="w-10 h-10 rounded-lg bg-accent/20 flex items-center justify-center"><TrendingUp className="h-5 w-5 text-accent-foreground" /></div>
            <div><p className="text-xs font-medium text-muted-foreground">Growth</p><p className="text-xl font-bold text-success">+8.2%</p></div>
          </div>
        </div>
      </div>

      {/* Chart */}
      <div className="bg-card rounded-xl border border-border p-5">
        <h2 className="font-semibold text-foreground mb-4">Monthly Sales Trend</h2>
        <div className="flex items-end gap-3 h-48">
          {salesData.map((d) => (
            <div key={d.month} className="flex-1 flex flex-col items-center gap-1">
              <span className="text-xs font-medium text-foreground">{formatCurrency(d.sales)}</span>
              <div className="w-full bg-accent/30 rounded-t-lg transition-all" style={{ height: `${(d.sales / maxSales) * 100}%` }} />
              <span className="text-xs text-muted-foreground">{d.month}</span>
            </div>
          ))}
        </div>
      </div>

      <div className="grid grid-cols-1 lg:grid-cols-2 gap-6">
        <div className="bg-card rounded-xl border border-border overflow-hidden">
          <div className="px-5 py-4 border-b border-border"><h2 className="font-semibold text-foreground">Top Selling Medicines</h2></div>
          <div className="overflow-x-auto">
          <table className="w-full">
            <thead><tr className="border-b border-border"><th className="text-left text-xs font-medium text-muted-foreground uppercase px-5 py-3">#</th><th className="text-left text-xs font-medium text-muted-foreground uppercase px-5 py-3">Medicine</th><th className="text-right text-xs font-medium text-muted-foreground uppercase px-5 py-3">Units</th><th className="text-right text-xs font-medium text-muted-foreground uppercase px-5 py-3">Revenue</th></tr></thead>
            <tbody className="divide-y divide-border">
              {topMedicines.map((m, i) => (
                <tr key={i} className="hover:bg-muted/30"><td className="px-5 py-3 text-sm text-muted-foreground">{i + 1}</td><td className="px-5 py-3 text-sm font-medium text-foreground">{m.name}</td><td className="px-5 py-3 text-right text-sm text-foreground">{m.unitsSold}</td><td className="px-5 py-3 text-right text-sm font-semibold text-foreground">{formatCurrency(m.revenue)}</td></tr>
              ))}
            </tbody>
          </table>
          </div>
        </div>

        <div className="bg-card rounded-xl border border-border overflow-hidden">
          <div className="px-5 py-4 border-b border-border"><h2 className="font-semibold text-foreground">Sales by Cashier</h2></div>
          <div className="overflow-x-auto">
          <table className="w-full">
            <thead><tr className="border-b border-border"><th className="text-left text-xs font-medium text-muted-foreground uppercase px-5 py-3">Cashier</th><th className="text-right text-xs font-medium text-muted-foreground uppercase px-5 py-3">Sales</th><th className="text-right text-xs font-medium text-muted-foreground uppercase px-5 py-3">Amount</th></tr></thead>
            <tbody className="divide-y divide-border">
              {topCashiers.map((c, i) => (
                <tr key={i} className="hover:bg-muted/30"><td className="px-5 py-3 text-sm font-medium text-foreground">{c.name}</td><td className="px-5 py-3 text-right text-sm text-foreground">{c.sales}</td><td className="px-5 py-3 text-right text-sm font-semibold text-foreground">{formatCurrency(c.amount)}</td></tr>
              ))}
            </tbody>
          </table>
          </div>
        </div>
      </div>
    </div>
  );
}
