"use client";

import { useState } from "react";
import { formatCurrency } from "@/lib/utils";
import { Button } from "@/components/ui/button";
import { Download, Receipt, DollarSign, FileText } from "lucide-react";

const monthlyTax = [
  { month: "Jul", salesTax: 2670, purchaseTax: 1560, netTax: 1110 },
  { month: "Aug", salesTax: 3120, purchaseTax: 1820, netTax: 1300 },
  { month: "Sep", salesTax: 2980, purchaseTax: 1740, netTax: 1240 },
  { month: "Oct", salesTax: 3350, purchaseTax: 1950, netTax: 1400 },
  { month: "Nov", salesTax: 3520, purchaseTax: 2040, netTax: 1480 },
  { month: "Dec", salesTax: 3810, purchaseTax: 2210, netTax: 1600 },
];

const totalSalesTax = monthlyTax.reduce((s, m) => s + m.salesTax, 0);
const totalPurchaseTax = monthlyTax.reduce((s, m) => s + m.purchaseTax, 0);
const totalNetTax = monthlyTax.reduce((s, m) => s + m.netTax, 0);

export default function TaxReportsPage() {
  const [dateFrom, setDateFrom] = useState("2024-07-01");
  const [dateTo, setDateTo] = useState("2024-12-31");

  return (
    <div className="space-y-6">
      <div className="flex flex-col sm:flex-row sm:items-center sm:justify-between gap-4">
        <div>
          <h1 className="text-2xl font-bold text-foreground">Tax Reports</h1>
          <p className="text-muted-foreground mt-1">Track sales tax collected and purchase tax paid</p>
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

      <div className="grid grid-cols-1 sm:grid-cols-3 gap-4">
        <div className="bg-card rounded-xl border border-border p-4">
          <div className="flex items-center gap-3">
            <div className="w-10 h-10 rounded-lg bg-success/10 flex items-center justify-center"><DollarSign className="h-5 w-5 text-success" /></div>
            <div><p className="text-xs font-medium text-muted-foreground">Sales Tax Collected</p><p className="text-xl font-bold text-success">{formatCurrency(totalSalesTax)}</p></div>
          </div>
        </div>
        <div className="bg-card rounded-xl border border-border p-4">
          <div className="flex items-center gap-3">
            <div className="w-10 h-10 rounded-lg bg-destructive/10 flex items-center justify-center"><Receipt className="h-5 w-5 text-destructive" /></div>
            <div><p className="text-xs font-medium text-muted-foreground">Purchase Tax Paid</p><p className="text-xl font-bold text-destructive">{formatCurrency(totalPurchaseTax)}</p></div>
          </div>
        </div>
        <div className="bg-card rounded-xl border border-border p-4">
          <div className="flex items-center gap-3">
            <div className="w-10 h-10 rounded-lg bg-primary/10 flex items-center justify-center"><FileText className="h-5 w-5 text-primary" /></div>
            <div><p className="text-xs font-medium text-muted-foreground">Net Tax Liability</p><p className="text-xl font-bold text-foreground">{formatCurrency(totalNetTax)}</p></div>
          </div>
        </div>
      </div>

      <div className="bg-card rounded-xl border border-border overflow-hidden">
        <div className="px-5 py-4 border-b border-border"><h2 className="font-semibold text-foreground">Monthly Tax Summary (10% rate)</h2></div>
        <div className="overflow-x-auto">
          <table className="w-full">
            <thead>
              <tr className="border-b border-border">
                <th className="text-left text-xs font-medium text-muted-foreground uppercase px-5 py-3">Month</th>
                <th className="text-right text-xs font-medium text-muted-foreground uppercase px-5 py-3">Sales Tax</th>
                <th className="text-right text-xs font-medium text-muted-foreground uppercase px-5 py-3">Purchase Tax</th>
                <th className="text-right text-xs font-medium text-muted-foreground uppercase px-5 py-3">Net Tax</th>
              </tr>
            </thead>
            <tbody className="divide-y divide-border">
              {monthlyTax.map((m) => (
                <tr key={m.month} className="hover:bg-muted/30">
                  <td className="px-5 py-3.5 text-sm font-medium text-foreground">{m.month} 2024</td>
                  <td className="px-5 py-3.5 text-right text-sm text-success">{formatCurrency(m.salesTax)}</td>
                  <td className="px-5 py-3.5 text-right text-sm text-destructive">{formatCurrency(m.purchaseTax)}</td>
                  <td className="px-5 py-3.5 text-right text-sm font-semibold text-foreground">{formatCurrency(m.netTax)}</td>
                </tr>
              ))}
            </tbody>
            <tfoot>
              <tr className="border-t-2 border-border bg-muted/30">
                <td className="px-5 py-3.5 text-sm font-bold text-foreground">Total</td>
                <td className="px-5 py-3.5 text-right text-sm font-bold text-success">{formatCurrency(totalSalesTax)}</td>
                <td className="px-5 py-3.5 text-right text-sm font-bold text-destructive">{formatCurrency(totalPurchaseTax)}</td>
                <td className="px-5 py-3.5 text-right text-sm font-bold text-foreground">{formatCurrency(totalNetTax)}</td>
              </tr>
            </tfoot>
          </table>
        </div>
      </div>
    </div>
  );
}
