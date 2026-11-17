"use client";

import { useState } from "react";
import { formatCurrency } from "@/lib/utils";
import { Button } from "@/components/ui/button";
import { Download, Calendar, TrendingDown, Package, DollarSign, Truck } from "lucide-react";

const monthlyPurchases = [
  { month: "Jul", amount: 18200, orders: 8 },
  { month: "Aug", amount: 21400, orders: 10 },
  { month: "Sep", amount: 19800, orders: 9 },
  { month: "Oct", amount: 22800, orders: 11 },
  { month: "Nov", amount: 24100, orders: 12 },
  { month: "Dec", amount: 26300, orders: 13 },
];

const topSuppliers = [
  { name: "PharmaCorp Distribution", orders: 8, amount: 42500.00 },
  { name: "GlobalMed Supply", orders: 5, amount: 23200.50 },
  { name: "HealthFirst Pharmacy", orders: 4, amount: 18900.00 },
  { name: "MediCare Distributors", orders: 3, amount: 12400.00 },
  { name: "NutriPharm Supplies", orders: 2, amount: 8500.00 },
];

const categoryPurchases = [
  { category: "Antibiotics", amount: 28500, percent: 24 },
  { category: "Cardiovascular", amount: 22100, percent: 19 },
  { category: "Analgesics", amount: 18700, percent: 16 },
  { category: "Diabetes", amount: 15400, percent: 13 },
  { category: "Gastrointestinal", amount: 12800, percent: 11 },
  { category: "Others", amount: 19600, percent: 17 },
];

export default function PurchaseReportsPage() {
  const [dateFrom, setDateFrom] = useState("2024-07-01");
  const [dateTo, setDateTo] = useState("2024-12-31");
  const maxAmount = Math.max(...monthlyPurchases.map((d) => d.amount));

  return (
    <div className="space-y-6">
      <div className="flex flex-col sm:flex-row sm:items-center sm:justify-between gap-4">
        <div>
          <h1 className="text-2xl font-bold text-foreground">Purchase Reports</h1>
          <p className="text-muted-foreground mt-1">Analyze your purchase patterns and supplier performance</p>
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
            <div className="w-10 h-10 rounded-lg bg-info/10 flex items-center justify-center"><DollarSign className="h-5 w-5 text-info" /></div>
            <div><p className="text-xs font-medium text-muted-foreground">Total Purchases</p><p className="text-xl font-bold text-foreground">{formatCurrency(132600)}</p></div>
          </div>
        </div>
        <div className="bg-card rounded-xl border border-border p-4">
          <div className="flex items-center gap-3">
            <div className="w-10 h-10 rounded-lg bg-primary/10 flex items-center justify-center"><Package className="h-5 w-5 text-primary" /></div>
            <div><p className="text-xs font-medium text-muted-foreground">Total Orders</p><p className="text-xl font-bold text-foreground">63</p></div>
          </div>
        </div>
        <div className="bg-card rounded-xl border border-border p-4">
          <div className="flex items-center gap-3">
            <div className="w-10 h-10 rounded-lg bg-success/10 flex items-center justify-center"><Truck className="h-5 w-5 text-success" /></div>
            <div><p className="text-xs font-medium text-muted-foreground">Avg. Order</p><p className="text-xl font-bold text-foreground">{formatCurrency(2104.76)}</p></div>
          </div>
        </div>
        <div className="bg-card rounded-xl border border-border p-4">
          <div className="flex items-center gap-3">
            <div className="w-10 h-10 rounded-lg bg-destructive/10 flex items-center justify-center"><TrendingDown className="h-5 w-5 text-destructive" /></div>
            <div><p className="text-xs font-medium text-muted-foreground">vs Last Period</p><p className="text-xl font-bold text-success">+5.3%</p></div>
          </div>
        </div>
      </div>

      <div className="bg-card rounded-xl border border-border p-5">
        <h2 className="font-semibold text-foreground mb-4">Monthly Purchase Trend</h2>
        <div className="flex items-end gap-3 h-48">
          {monthlyPurchases.map((d) => (
            <div key={d.month} className="flex-1 flex flex-col items-center gap-1">
              <span className="text-xs font-medium text-foreground">{formatCurrency(d.amount)}</span>
              <div className="w-full bg-info/30 rounded-t-lg transition-all" style={{ height: `${(d.amount / maxAmount) * 100}%` }} />
              <span className="text-xs text-muted-foreground">{d.month}</span>
            </div>
          ))}
        </div>
      </div>

      <div className="grid grid-cols-1 lg:grid-cols-2 gap-6">
        <div className="bg-card rounded-xl border border-border overflow-hidden">
          <div className="px-5 py-4 border-b border-border"><h2 className="font-semibold text-foreground">Top Suppliers</h2></div>
          <div className="overflow-x-auto">
          <table className="w-full">
            <thead><tr className="border-b border-border"><th className="text-left text-xs font-medium text-muted-foreground uppercase px-5 py-3">#</th><th className="text-left text-xs font-medium text-muted-foreground uppercase px-5 py-3">Supplier</th><th className="text-right text-xs font-medium text-muted-foreground uppercase px-5 py-3">Orders</th><th className="text-right text-xs font-medium text-muted-foreground uppercase px-5 py-3">Amount</th></tr></thead>
            <tbody className="divide-y divide-border">
              {topSuppliers.map((s, i) => (
                <tr key={i} className="hover:bg-muted/30"><td className="px-5 py-3 text-sm text-muted-foreground">{i + 1}</td><td className="px-5 py-3 text-sm font-medium text-foreground">{s.name}</td><td className="px-5 py-3 text-right text-sm text-foreground">{s.orders}</td><td className="px-5 py-3 text-right text-sm font-semibold text-foreground">{formatCurrency(s.amount)}</td></tr>
              ))}
            </tbody>
          </table>
          </div>
        </div>

        <div className="bg-card rounded-xl border border-border overflow-hidden">
          <div className="px-5 py-4 border-b border-border"><h2 className="font-semibold text-foreground">Purchases by Category</h2></div>
          <div className="p-5 space-y-4">
            {categoryPurchases.map((c, i) => (
              <div key={i}>
                <div className="flex items-center justify-between mb-1">
                  <span className="text-sm text-foreground">{c.category}</span>
                  <span className="text-sm font-medium text-foreground">{formatCurrency(c.amount)} ({c.percent}%)</span>
                </div>
                <div className="w-full bg-muted rounded-full h-2">
                  <div className="bg-primary rounded-full h-2 transition-all" style={{ width: `${c.percent}%` }} />
                </div>
              </div>
            ))}
          </div>
        </div>
      </div>
    </div>
  );
}
