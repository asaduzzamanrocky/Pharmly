"use client";

import { useState } from "react";
import { formatCurrency } from "@/lib/utils";
import { Button } from "@/components/ui/button";
import { Download, Users, UserPlus, DollarSign, TrendingUp } from "lucide-react";

const topCustomers = [
  { name: "Sarah Johnson", totalPurchases: 7800, transactions: 42, group: "Premium" },
  { name: "Emily Davis", totalPurchases: 5680, transactions: 35, group: "Premium" },
  { name: "Maria Garcia", totalPurchases: 3200, transactions: 28, group: "Senior" },
  { name: "John Smith", totalPurchases: 2450, transactions: 22, group: "Regular" },
  { name: "Jennifer White", totalPurchases: 2100, transactions: 18, group: "Senior" },
  { name: "Robert Wilson", totalPurchases: 1890, transactions: 15, group: "Regular" },
];

const groupStats = [
  { group: "Premium", customers: 42, revenue: 128500, avgSpend: 3059.52 },
  { group: "Regular", customers: 156, revenue: 45200, avgSpend: 289.74 },
  { group: "Senior Citizen", customers: 67, revenue: 34800, avgSpend: 519.40 },
  { group: "Corporate", customers: 23, revenue: 89400, avgSpend: 3886.96 },
  { group: "Wholesale", customers: 15, revenue: 234600, avgSpend: 15640.00 },
  { group: "Insurance", customers: 89, revenue: 67300, avgSpend: 756.18 },
];

const monthlyNewCustomers = [
  { month: "Jul", count: 12 }, { month: "Aug", count: 15 }, { month: "Sep", count: 18 },
  { month: "Oct", count: 14 }, { month: "Nov", count: 20 }, { month: "Dec", count: 22 },
];
const maxCount = Math.max(...monthlyNewCustomers.map((m) => m.count));

export default function CustomerReportsPage() {
  const [dateFrom, setDateFrom] = useState("2024-07-01");
  const [dateTo, setDateTo] = useState("2024-12-31");
  const totalCustomers = 392;
  const totalRevenue = 599800;

  return (
    <div className="space-y-6">
      <div className="flex flex-col sm:flex-row sm:items-center sm:justify-between gap-4">
        <div>
          <h1 className="text-2xl font-bold text-foreground">Customer Reports</h1>
          <p className="text-muted-foreground mt-1">Analyze customer demographics and purchasing behavior</p>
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
            <div className="w-10 h-10 rounded-lg bg-primary/10 flex items-center justify-center"><Users className="h-5 w-5 text-primary" /></div>
            <div><p className="text-xs font-medium text-muted-foreground">Total Customers</p><p className="text-xl font-bold text-foreground">{totalCustomers}</p></div>
          </div>
        </div>
        <div className="bg-card rounded-xl border border-border p-4">
          <div className="flex items-center gap-3">
            <div className="w-10 h-10 rounded-lg bg-success/10 flex items-center justify-center"><UserPlus className="h-5 w-5 text-success" /></div>
            <div><p className="text-xs font-medium text-muted-foreground">New This Period</p><p className="text-xl font-bold text-success">101</p></div>
          </div>
        </div>
        <div className="bg-card rounded-xl border border-border p-4">
          <div className="flex items-center gap-3">
            <div className="w-10 h-10 rounded-lg bg-info/10 flex items-center justify-center"><DollarSign className="h-5 w-5 text-info" /></div>
            <div><p className="text-xs font-medium text-muted-foreground">Total Revenue</p><p className="text-xl font-bold text-foreground">{formatCurrency(totalRevenue)}</p></div>
          </div>
        </div>
        <div className="bg-card rounded-xl border border-border p-4">
          <div className="flex items-center gap-3">
            <div className="w-10 h-10 rounded-lg bg-accent/20 flex items-center justify-center"><TrendingUp className="h-5 w-5 text-accent-foreground" /></div>
            <div><p className="text-xs font-medium text-muted-foreground">Avg. Spend</p><p className="text-xl font-bold text-foreground">{formatCurrency(1530.10)}</p></div>
          </div>
        </div>
      </div>

      <div className="bg-card rounded-xl border border-border p-5">
        <h2 className="font-semibold text-foreground mb-4">New Customers per Month</h2>
        <div className="flex items-end gap-3 h-40">
          {monthlyNewCustomers.map((m) => (
            <div key={m.month} className="flex-1 flex flex-col items-center gap-1">
              <span className="text-xs font-medium text-foreground">{m.count}</span>
              <div className="w-full bg-accent/30 rounded-t-lg transition-all" style={{ height: `${(m.count / maxCount) * 100}%` }} />
              <span className="text-xs text-muted-foreground">{m.month}</span>
            </div>
          ))}
        </div>
      </div>

      <div className="grid grid-cols-1 lg:grid-cols-2 gap-6">
        <div className="bg-card rounded-xl border border-border overflow-hidden">
          <div className="px-5 py-4 border-b border-border"><h2 className="font-semibold text-foreground">Top Customers</h2></div>
          <div className="overflow-x-auto">
          <table className="w-full">
            <thead><tr className="border-b border-border"><th className="text-left text-xs font-medium text-muted-foreground uppercase px-5 py-3">#</th><th className="text-left text-xs font-medium text-muted-foreground uppercase px-5 py-3">Customer</th><th className="text-right text-xs font-medium text-muted-foreground uppercase px-5 py-3">Purchases</th></tr></thead>
            <tbody className="divide-y divide-border">
              {topCustomers.map((c, i) => (
                <tr key={i} className="hover:bg-muted/30"><td className="px-5 py-3 text-sm text-muted-foreground">{i + 1}</td><td className="px-5 py-3"><p className="text-sm font-medium text-foreground">{c.name}</p><p className="text-xs text-muted-foreground">{c.group}</p></td><td className="px-5 py-3 text-right text-sm font-semibold text-foreground">{formatCurrency(c.totalPurchases)}</td></tr>
              ))}
            </tbody>
          </table>
          </div>
        </div>

        <div className="bg-card rounded-xl border border-border overflow-hidden">
          <div className="px-5 py-4 border-b border-border"><h2 className="font-semibold text-foreground">Revenue by Group</h2></div>
          <div className="p-5 space-y-3">
            {groupStats.map((g, i) => (
              <div key={i}>
                <div className="flex items-center justify-between mb-1">
                  <span className="text-sm text-foreground">{g.group}</span>
                  <span className="text-sm font-medium text-foreground">{formatCurrency(g.revenue)}</span>
                </div>
                <div className="w-full bg-muted rounded-full h-2">
                  <div className="bg-primary rounded-full h-2 transition-all" style={{ width: `${(g.revenue / 234600) * 100}%` }} />
                </div>
              </div>
            ))}
          </div>
        </div>
      </div>
    </div>
  );
}
