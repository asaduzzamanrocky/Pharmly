"use client";

import { useState } from "react";
import { cn, formatDate, getExpiryStatus } from "@/lib/utils";
import { Button } from "@/components/ui/button";
import { Download, AlertTriangle, Clock, Ban, Package } from "lucide-react";

const expiryData = [
  { id: "1", medicineName: "Amoxicillin 250mg", batchNumber: "BAT-2024-006", expiryDate: "2024-12-22", quantity: 45, category: "Antibiotics", value: 405 },
  { id: "2", medicineName: "Paracetamol Syrup", batchNumber: "BAT-2023-020", expiryDate: "2024-12-28", quantity: 30, category: "Analgesics", value: 180 },
  { id: "3", medicineName: "Ibuprofen 400mg", batchNumber: "BAT-2023-015", expiryDate: "2024-06-10", quantity: 0, category: "Analgesics", value: 0 },
  { id: "4", medicineName: "Cough Syrup DX", batchNumber: "BAT-2024-009", expiryDate: "2025-01-12", quantity: 23, category: "Respiratory", value: 345 },
  { id: "5", medicineName: "Vitamin B Complex", batchNumber: "BAT-2024-010", expiryDate: "2025-01-18", quantity: 89, category: "Vitamins", value: 623 },
  { id: "6", medicineName: "Omeprazole 10mg", batchNumber: "BAT-2024-011", expiryDate: "2025-02-05", quantity: 67, category: "Gastrointestinal", value: 1005 },
  { id: "7", medicineName: "Cetirizine 10mg", batchNumber: "BAT-2024-012", expiryDate: "2025-03-15", quantity: 120, category: "Antihistamines", value: 720 },
  { id: "8", medicineName: "Metformin 250mg", batchNumber: "BAT-2024-013", expiryDate: "2025-04-20", quantity: 55, category: "Diabetes", value: 550 },
  { id: "9", medicineName: "Atorvastatin 10mg", batchNumber: "BAT-2024-014", expiryDate: "2025-05-10", quantity: 40, category: "Cardiovascular", value: 800 },
  { id: "10", medicineName: "Losartan 25mg", batchNumber: "BAT-2024-016", expiryDate: "2025-06-30", quantity: 35, category: "Cardiovascular", value: 612 },
];

const summaryCards = [
  { label: "Expired", value: expiryData.filter((e) => getExpiryStatus(e.expiryDate).daysUntil < 0).length, icon: Ban, color: "text-destructive", bg: "bg-destructive/10" },
  { label: "Expiring in 7 days", value: expiryData.filter((e) => { const d = getExpiryStatus(e.expiryDate).daysUntil; return d >= 0 && d <= 7; }).length, icon: AlertTriangle, color: "text-destructive", bg: "bg-destructive/10" },
  { label: "Expiring in 30 days", value: expiryData.filter((e) => { const d = getExpiryStatus(e.expiryDate).daysUntil; return d > 7 && d <= 30; }).length, icon: AlertTriangle, color: "text-warning", bg: "bg-warning/10" },
  { label: "Total at Risk", value: expiryData.filter((e) => getExpiryStatus(e.expiryDate).daysUntil <= 90).length, icon: Clock, color: "text-info", bg: "bg-info/10" },
];

export default function ExpiryReportsPage() {
  const [dateFrom, setDateFrom] = useState("2024-07-01");
  const [dateTo, setDateTo] = useState("2025-06-30");

  return (
    <div className="space-y-6">
      <div className="flex flex-col sm:flex-row sm:items-center sm:justify-between gap-4">
        <div>
          <h1 className="text-2xl font-bold text-foreground">Expiry Reports</h1>
          <p className="text-muted-foreground mt-1">Monitor medicine expiry dates and minimize losses</p>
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

      <div className="grid grid-cols-2 lg:grid-cols-4 gap-4">
        {summaryCards.map((card) => (
          <div key={card.label} className="bg-card rounded-xl border border-border p-4">
            <div className="flex items-center gap-3">
              <div className={cn("w-10 h-10 rounded-lg flex items-center justify-center", card.bg)}><card.icon className={cn("h-5 w-5", card.color)} /></div>
              <div><p className="text-xs font-medium text-muted-foreground">{card.label}</p><p className={cn("text-xl font-bold", card.color)}>{card.value}</p></div>
            </div>
          </div>
        ))}
      </div>

      <div className="bg-card rounded-xl border border-border overflow-hidden">
        <div className="px-5 py-4 border-b border-border"><h2 className="font-semibold text-foreground">Expiring Medicines Detail</h2></div>
        <div className="overflow-x-auto">
          <table className="w-full">
            <thead>
              <tr className="border-b border-border">
                <th className="text-left text-xs font-medium text-muted-foreground uppercase tracking-wider px-5 py-3">Medicine</th>
                <th className="text-left text-xs font-medium text-muted-foreground uppercase tracking-wider px-5 py-3 hidden md:table-cell">Batch</th>
                <th className="text-left text-xs font-medium text-muted-foreground uppercase tracking-wider px-5 py-3">Expiry Date</th>
                <th className="text-center text-xs font-medium text-muted-foreground uppercase tracking-wider px-5 py-3">Qty</th>
                <th className="text-right text-xs font-medium text-muted-foreground uppercase tracking-wider px-5 py-3 hidden sm:table-cell">Value</th>
                <th className="text-center text-xs font-medium text-muted-foreground uppercase tracking-wider px-5 py-3">Status</th>
              </tr>
            </thead>
            <tbody className="divide-y divide-border">
              {expiryData.map((item) => {
                const status = getExpiryStatus(item.expiryDate);
                return (
                  <tr key={item.id} className="hover:bg-muted/30 transition-colors">
                    <td className="px-5 py-3.5">
                      <p className="text-sm font-medium text-foreground">{item.medicineName}</p>
                      <p className="text-xs text-muted-foreground">{item.category}</p>
                    </td>
                    <td className="px-5 py-3.5 hidden md:table-cell"><span className="text-sm font-mono text-muted-foreground">{item.batchNumber}</span></td>
                    <td className="px-5 py-3.5"><span className="text-sm text-foreground">{formatDate(item.expiryDate)}</span></td>
                    <td className="px-5 py-3.5 text-center"><span className="text-sm font-semibold text-foreground">{item.quantity}</span></td>
                    <td className="px-5 py-3.5 text-right hidden sm:table-cell"><span className="text-sm text-foreground">${item.value.toFixed(2)}</span></td>
                    <td className="px-5 py-3.5 text-center"><span className={cn("inline-flex items-center px-2.5 py-0.5 rounded-full text-xs font-medium", status.color)}>{status.label}</span></td>
                  </tr>
                );
              })}
            </tbody>
          </table>
        </div>
      </div>
    </div>
  );
}
