"use client";

import { useState } from "react";
import { formatCurrency } from "@/lib/utils";
import { Button } from "@/components/ui/button";
import { Download, TrendingUp, TrendingDown, DollarSign, Percent } from "lucide-react";

const monthlyPL = [
  { month: "Jul", revenue: 26700, cogs: 15600, grossProfit: 11100, expenses: 8200, netProfit: 2900 },
  { month: "Aug", revenue: 31200, cogs: 18200, grossProfit: 13000, expenses: 8800, netProfit: 4200 },
  { month: "Sep", revenue: 29800, cogs: 17400, grossProfit: 12400, expenses: 8500, netProfit: 3900 },
  { month: "Oct", revenue: 33500, cogs: 19500, grossProfit: 14000, expenses: 9100, netProfit: 4900 },
  { month: "Nov", revenue: 35200, cogs: 20400, grossProfit: 14800, expenses: 9400, netProfit: 5400 },
  { month: "Dec", revenue: 38100, cogs: 22100, grossProfit: 16000, expenses: 9800, netProfit: 6200 },
];

const expenseBreakdown = [
  { category: "Rent", amount: 3500, percent: 35.7 },
  { category: "Salaries", amount: 4200, percent: 42.9 },
  { category: "Utilities", amount: 570, percent: 5.8 },
  { category: "Insurance", amount: 1200, percent: 12.2 },
  { category: "Supplies", amount: 150, percent: 1.5 },
  { category: "Marketing", amount: 180, percent: 1.8 },
];

const totalRevenue = monthlyPL.reduce((s, m) => s + m.revenue, 0);
const totalCOGS = monthlyPL.reduce((s, m) => s + m.cogs, 0);
const totalGrossProfit = monthlyPL.reduce((s, m) => s + m.grossProfit, 0);
const totalExpenses = monthlyPL.reduce((s, m) => s + m.expenses, 0);
const totalNetProfit = monthlyPL.reduce((s, m) => s + m.netProfit, 0);
const maxRevenue = Math.max(...monthlyPL.map((m) => m.revenue));

export default function ProfitLossPage() {
  const [dateFrom, setDateFrom] = useState("2024-07-01");
  const [dateTo, setDateTo] = useState("2024-12-31");

  return (
    <div className="space-y-6">
      <div className="flex flex-col sm:flex-row sm:items-center sm:justify-between gap-4">
        <div>
          <h1 className="text-2xl font-bold text-foreground">Profit &amp; Loss</h1>
          <p className="text-muted-foreground mt-1">Comprehensive profit and loss statement</p>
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
            <div className="w-10 h-10 rounded-lg bg-success/10 flex items-center justify-center"><DollarSign className="h-5 w-5 text-success" /></div>
            <div><p className="text-xs font-medium text-muted-foreground">Revenue</p><p className="text-xl font-bold text-success">{formatCurrency(totalRevenue)}</p></div>
          </div>
        </div>
        <div className="bg-card rounded-xl border border-border p-4">
          <div className="flex items-center gap-3">
            <div className="w-10 h-10 rounded-lg bg-warning/10 flex items-center justify-center"><TrendingDown className="h-5 w-5 text-warning" /></div>
            <div><p className="text-xs font-medium text-muted-foreground">COGS</p><p className="text-xl font-bold text-foreground">{formatCurrency(totalCOGS)}</p></div>
          </div>
        </div>
        <div className="bg-card rounded-xl border border-border p-4">
          <div className="flex items-center gap-3">
            <div className="w-10 h-10 rounded-lg bg-info/10 flex items-center justify-center"><TrendingUp className="h-5 w-5 text-info" /></div>
            <div><p className="text-xs font-medium text-muted-foreground">Gross Profit</p><p className="text-xl font-bold text-foreground">{formatCurrency(totalGrossProfit)}</p></div>
          </div>
        </div>
        <div className="bg-card rounded-xl border border-border p-4">
          <div className="flex items-center gap-3">
            <div className="w-10 h-10 rounded-lg bg-primary/10 flex items-center justify-center"><Percent className="h-5 w-5 text-primary" /></div>
            <div><p className="text-xs font-medium text-muted-foreground">Net Profit</p><p className="text-xl font-bold text-success">{formatCurrency(totalNetProfit)}</p></div>
          </div>
        </div>
      </div>

      <div className="bg-card rounded-xl border border-border p-5">
        <h2 className="font-semibold text-foreground mb-4">Monthly Trend</h2>
        <div className="overflow-x-auto">
          <table className="w-full min-w-[600px]">
            <thead>
              <tr className="border-b border-border">
                <th className="text-left text-xs font-medium text-muted-foreground uppercase px-4 py-2">Month</th>
                <th className="text-right text-xs font-medium text-muted-foreground uppercase px-4 py-2">Revenue</th>
                <th className="text-right text-xs font-medium text-muted-foreground uppercase px-4 py-2">COGS</th>
                <th className="text-right text-xs font-medium text-muted-foreground uppercase px-4 py-2">Gross Profit</th>
                <th className="text-right text-xs font-medium text-muted-foreground uppercase px-4 py-2">Expenses</th>
                <th className="text-right text-xs font-medium text-muted-foreground uppercase px-4 py-2">Net Profit</th>
              </tr>
            </thead>
            <tbody className="divide-y divide-border">
              {monthlyPL.map((m) => (
                <tr key={m.month} className="hover:bg-muted/30">
                  <td className="px-4 py-3 text-sm font-medium text-foreground">{m.month}</td>
                  <td className="px-4 py-3 text-right text-sm text-success">{formatCurrency(m.revenue)}</td>
                  <td className="px-4 py-3 text-right text-sm text-foreground">{formatCurrency(m.cogs)}</td>
                  <td className="px-4 py-3 text-right text-sm text-foreground">{formatCurrency(m.grossProfit)}</td>
                  <td className="px-4 py-3 text-right text-sm text-destructive">{formatCurrency(m.expenses)}</td>
                  <td className="px-4 py-3 text-right text-sm font-semibold text-success">{formatCurrency(m.netProfit)}</td>
                </tr>
              ))}
            </tbody>
            <tfoot>
              <tr className="border-t-2 border-border bg-muted/30">
                <td className="px-4 py-3 text-sm font-bold text-foreground">Total</td>
                <td className="px-4 py-3 text-right text-sm font-bold text-success">{formatCurrency(totalRevenue)}</td>
                <td className="px-4 py-3 text-right text-sm font-bold text-foreground">{formatCurrency(totalCOGS)}</td>
                <td className="px-4 py-3 text-right text-sm font-bold text-foreground">{formatCurrency(totalGrossProfit)}</td>
                <td className="px-4 py-3 text-right text-sm font-bold text-destructive">{formatCurrency(totalExpenses)}</td>
                <td className="px-4 py-3 text-right text-sm font-bold text-success">{formatCurrency(totalNetProfit)}</td>
              </tr>
            </tfoot>
          </table>
        </div>
      </div>

      <div className="bg-card rounded-xl border border-border p-5">
        <h2 className="font-semibold text-foreground mb-4">Expense Breakdown</h2>
        <div className="space-y-3">
          {expenseBreakdown.map((e) => (
            <div key={e.category}>
              <div className="flex items-center justify-between mb-1">
                <span className="text-sm text-foreground">{e.category}</span>
                <span className="text-sm font-medium text-foreground">{formatCurrency(e.amount)} ({e.percent}%)</span>
              </div>
              <div className="w-full bg-muted rounded-full h-2">
                <div className="bg-primary rounded-full h-2 transition-all" style={{ width: `${e.percent}%` }} />
              </div>
            </div>
          ))}
        </div>
      </div>
    </div>
  );
}
