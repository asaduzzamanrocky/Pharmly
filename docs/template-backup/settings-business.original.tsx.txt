"use client";

import { useState } from "react";
import { Button } from "@/components/ui/button";
import { Save } from "lucide-react";

export default function BusinessSettingsPage() {
  const [businessType, setBusinessType] = useState("retail");
  const [operatingHours, setOperatingHours] = useState("08:00");
  const [closingTime, setClosingTime] = useState("22:00");
  const [weekendHours, setWeekendHours] = useState("09:00 - 20:00");
  const [reorderLevel, setReorderLevel] = useState("10");
  const [taxRate, setTaxRate] = useState("10");
  const [discountLimit, setDiscountLimit] = useState("25");
  const [receiptFooter, setReceiptFooter] = useState("Thank you for choosing PharmaLy Pharmacy. Your health is our priority!");

  return (
    <div className="space-y-6">
      <div className="flex flex-col sm:flex-row sm:items-center sm:justify-between gap-4">
        <div>
          <h1 className="text-2xl font-bold text-foreground">Business Settings</h1>
          <p className="text-muted-foreground mt-1">Configure your business operations and policies</p>
        </div>
        <Button><Save className="h-4 w-4 mr-2" /> Save Changes</Button>
      </div>

      <div className="bg-card rounded-xl border border-border p-6 space-y-6">
        <h2 className="font-semibold text-foreground text-lg">Business Type</h2>
        <div className="grid grid-cols-1 sm:grid-cols-2 gap-4">
          <div>
            <label className="text-sm font-medium text-foreground mb-1.5 block">Business Type</label>
            <select value={businessType} onChange={(e) => setBusinessType(e.target.value)} className="w-full px-3 py-2.5 rounded-lg border border-border bg-background text-sm focus:outline-none focus:ring-2 focus:ring-accent/30">
              <option value="retail">Retail Pharmacy</option>
              <option value="hospital">Hospital Pharmacy</option>
              <option value="wholesale">Wholesale Pharmacy</option>
              <option value="online">Online Pharmacy</option>
            </select>
          </div>
        </div>
      </div>

      <div className="bg-card rounded-xl border border-border p-6 space-y-6">
        <h2 className="font-semibold text-foreground text-lg">Operating Hours</h2>
        <div className="grid grid-cols-1 sm:grid-cols-3 gap-4">
          <div>
            <label className="text-sm font-medium text-foreground mb-1.5 block">Opening Time</label>
            <input type="time" value={operatingHours} onChange={(e) => setOperatingHours(e.target.value)} className="w-full px-3 py-2.5 rounded-lg border border-border bg-background text-sm focus:outline-none focus:ring-2 focus:ring-accent/30" />
          </div>
          <div>
            <label className="text-sm font-medium text-foreground mb-1.5 block">Closing Time</label>
            <input type="time" value={closingTime} onChange={(e) => setClosingTime(e.target.value)} className="w-full px-3 py-2.5 rounded-lg border border-border bg-background text-sm focus:outline-none focus:ring-2 focus:ring-accent/30" />
          </div>
          <div>
            <label className="text-sm font-medium text-foreground mb-1.5 block">Weekend Hours</label>
            <input type="text" value={weekendHours} onChange={(e) => setWeekendHours(e.target.value)} className="w-full px-3 py-2.5 rounded-lg border border-border bg-background text-sm focus:outline-none focus:ring-2 focus:ring-accent/30" />
          </div>
        </div>
      </div>

      <div className="bg-card rounded-xl border border-border p-6 space-y-6">
        <h2 className="font-semibold text-foreground text-lg">Policies &amp; Limits</h2>
        <div className="grid grid-cols-1 sm:grid-cols-3 gap-4">
          <div>
            <label className="text-sm font-medium text-foreground mb-1.5 block">Default Reorder Level</label>
            <input type="number" value={reorderLevel} onChange={(e) => setReorderLevel(e.target.value)} className="w-full px-3 py-2.5 rounded-lg border border-border bg-background text-sm focus:outline-none focus:ring-2 focus:ring-accent/30" />
          </div>
          <div>
            <label className="text-sm font-medium text-foreground mb-1.5 block">Default Tax Rate (%)</label>
            <input type="number" value={taxRate} onChange={(e) => setTaxRate(e.target.value)} className="w-full px-3 py-2.5 rounded-lg border border-border bg-background text-sm focus:outline-none focus:ring-2 focus:ring-accent/30" />
          </div>
          <div>
            <label className="text-sm font-medium text-foreground mb-1.5 block">Max Discount Allowed (%)</label>
            <input type="number" value={discountLimit} onChange={(e) => setDiscountLimit(e.target.value)} className="w-full px-3 py-2.5 rounded-lg border border-border bg-background text-sm focus:outline-none focus:ring-2 focus:ring-accent/30" />
          </div>
        </div>
      </div>

      <div className="bg-card rounded-xl border border-border p-6 space-y-6">
        <h2 className="font-semibold text-foreground text-lg">Receipt Settings</h2>
        <div>
          <label className="text-sm font-medium text-foreground mb-1.5 block">Receipt Footer Message</label>
          <textarea value={receiptFooter} onChange={(e) => setReceiptFooter(e.target.value)} rows={3} className="w-full px-3 py-2.5 rounded-lg border border-border bg-background text-sm focus:outline-none focus:ring-2 focus:ring-accent/30 focus:border-accent transition-all resize-none" />
        </div>
      </div>
    </div>
  );
}
