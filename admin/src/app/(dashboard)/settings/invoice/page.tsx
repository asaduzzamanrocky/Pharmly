"use client";

import { useState } from "react";
import { Button } from "@/components/ui/button";
import { Save } from "lucide-react";

export default function InvoiceSettingsPage() {
  const [prefix, setPrefix] = useState("PH");
  const [nextNumber, setNextNumber] = useState("1001");
  const [showLogo, setShowLogo] = useState(true);
  const [showTaxBreakdown, setShowTaxBreakdown] = useState(true);
  const [showDiscount, setShowDiscount] = useState(true);
  const [showSignature, setShowSignature] = useState(false);
  const [footerText, setFooterText] = useState("Thank you for your purchase! Please retain this receipt for your records.");
  const [paperSize, setPaperSize] = useState("thermal");
  const [autoPrint, setAutoPrint] = useState(true);

  return (
    <div className="space-y-6">
      <div className="flex flex-col sm:flex-row sm:items-center sm:justify-between gap-4">
        <div>
          <h1 className="text-2xl font-bold text-foreground">Invoice Settings</h1>
          <p className="text-muted-foreground mt-1">Customize your invoice format and layout</p>
        </div>
        <Button><Save className="h-4 w-4 mr-2" /> Save Changes</Button>
      </div>

      <div className="bg-card rounded-xl border border-border p-6 space-y-6">
        <h2 className="font-semibold text-foreground text-lg">Invoice Numbering</h2>
        <div className="grid grid-cols-1 sm:grid-cols-2 gap-4">
          <div>
            <label className="text-sm font-medium text-foreground mb-1.5 block">Invoice Prefix</label>
            <input type="text" value={prefix} onChange={(e) => setPrefix(e.target.value)} className="w-full px-3 py-2.5 rounded-lg border border-border bg-background text-sm focus:outline-none focus:ring-2 focus:ring-accent/30" />
          </div>
          <div>
            <label className="text-sm font-medium text-foreground mb-1.5 block">Next Invoice Number</label>
            <input type="number" value={nextNumber} onChange={(e) => setNextNumber(e.target.value)} className="w-full px-3 py-2.5 rounded-lg border border-border bg-background text-sm focus:outline-none focus:ring-2 focus:ring-accent/30" />
          </div>
        </div>
        <p className="text-xs text-muted-foreground">Preview: <span className="font-mono font-medium text-foreground">{prefix}24{String(new Date().getMonth() + 1).padStart(2, "0")}-{nextNumber}</span></p>
      </div>

      <div className="bg-card rounded-xl border border-border p-6 space-y-6">
        <h2 className="font-semibold text-foreground text-lg">Display Options</h2>
        <div className="space-y-4">
          {[
            { label: "Show pharmacy logo", desc: "Display logo at the top of invoices", enabled: showLogo, setEnabled: setShowLogo },
            { label: "Show tax breakdown", desc: "Display detailed tax information on invoice", enabled: showTaxBreakdown, setEnabled: setShowTaxBreakdown },
            { label: "Show discount lines", desc: "Show individual discount amounts", enabled: showDiscount, setEnabled: setShowDiscount },
            { label: "Show pharmacist signature", desc: "Include signature line on prescriptions", enabled: showSignature, setEnabled: setShowSignature },
            { label: "Auto-print after sale", desc: "Automatically print receipt after POS transaction", enabled: autoPrint, setEnabled: setAutoPrint },
          ].map((opt) => (
            <div key={opt.label} className="flex items-center justify-between p-3 rounded-lg hover:bg-muted/30 transition-colors">
              <div>
                <p className="text-sm font-medium text-foreground">{opt.label}</p>
                <p className="text-xs text-muted-foreground">{opt.desc}</p>
              </div>
              <button onClick={() => opt.setEnabled(!opt.enabled)} className="relative">
                <div className={`w-11 h-6 rounded-full transition-colors ${opt.enabled ? "bg-primary" : "bg-border"}`} />
                <div className={`absolute left-0.5 top-0.5 w-5 h-5 rounded-full bg-white transition-transform ${opt.enabled ? "translate-x-5" : ""}`} />
              </button>
            </div>
          ))}
        </div>
      </div>

      <div className="bg-card rounded-xl border border-border p-6 space-y-6">
        <h2 className="font-semibold text-foreground text-lg">Receipt Settings</h2>
        <div className="grid grid-cols-1 sm:grid-cols-2 gap-4">
          <div>
            <label className="text-sm font-medium text-foreground mb-1.5 block">Paper Size</label>
            <select value={paperSize} onChange={(e) => setPaperSize(e.target.value)} className="w-full px-3 py-2.5 rounded-lg border border-border bg-background text-sm focus:outline-none focus:ring-2 focus:ring-accent/30">
              <option value="thermal">Thermal (80mm)</option>
              <option value="a5">A5</option>
              <option value="a4">A4</option>
            </select>
          </div>
        </div>
        <div>
          <label className="text-sm font-medium text-foreground mb-1.5 block">Footer Text</label>
          <textarea value={footerText} onChange={(e) => setFooterText(e.target.value)} rows={2} className="w-full px-3 py-2.5 rounded-lg border border-border bg-background text-sm focus:outline-none focus:ring-2 focus:ring-accent/30 focus:border-accent transition-all resize-none" />
        </div>
      </div>
    </div>
  );
}
