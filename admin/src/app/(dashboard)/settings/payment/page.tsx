"use client";

import { useState } from "react";
import { Button } from "@/components/ui/button";
import { Save, CreditCard, Banknote, Smartphone, Building } from "lucide-react";

export default function PaymentSettingsPage() {
  const [cashEnabled, setCashEnabled] = useState(true);
  const [cardEnabled, setCardEnabled] = useState(true);
  const [mobileEnabled, setMobileEnabled] = useState(true);
  const [bankEnabled, setBankEnabled] = useState(true);
  const [creditEnabled, setCreditEnabled] = useState(true);
  const [bankName, setBankName] = useState("National Bank");
  const [accountNumber, setAccountNumber] = useState("****4567");
  const [routingNumber, setRoutingNumber] = useState("021000021");

  return (
    <div className="space-y-6">
      <div className="flex flex-col sm:flex-row sm:items-center sm:justify-between gap-4">
        <div>
          <h1 className="text-2xl font-bold text-foreground">Payment Settings</h1>
          <p className="text-muted-foreground mt-1">Configure payment methods and gateway settings</p>
        </div>
        <Button><Save className="h-4 w-4 mr-2" /> Save Changes</Button>
      </div>

      <div className="bg-card rounded-xl border border-border p-6 space-y-6">
        <h2 className="font-semibold text-foreground text-lg">Payment Methods</h2>
        <div className="space-y-4">
          {[
            { name: "Cash", icon: Banknote, enabled: cashEnabled, setEnabled: setCashEnabled, desc: "Accept cash payments at the counter" },
            { name: "Card (Visa/Mastercard)", icon: CreditCard, enabled: cardEnabled, setEnabled: setCardEnabled, desc: "Accept credit and debit card payments" },
            { name: "Mobile Payments", icon: Smartphone, enabled: mobileEnabled, setEnabled: setMobileEnabled, desc: "Apple Pay, Google Pay, and other mobile wallets" },
            { name: "Bank Transfer", icon: Building, enabled: bankEnabled, setEnabled: setBankEnabled, desc: "Accept direct bank transfers" },
            { name: "Store Credit", icon: CreditCard, enabled: creditEnabled, setEnabled: setCreditEnabled, desc: "Allow customers to use store credit balance" },
          ].map((method) => (
            <div key={method.name} className="flex items-center justify-between p-4 rounded-lg border border-border hover:bg-muted/30 transition-colors">
              <div className="flex items-center gap-4">
                <div className="w-10 h-10 rounded-lg bg-primary/10 flex items-center justify-center"><method.icon className="h-5 w-5 text-primary" /></div>
                <div>
                  <p className="text-sm font-medium text-foreground">{method.name}</p>
                  <p className="text-xs text-muted-foreground">{method.desc}</p>
                </div>
              </div>
              <button onClick={() => method.setEnabled(!method.enabled)} className="relative">
                <div className={`w-11 h-6 rounded-full transition-colors ${method.enabled ? "bg-primary" : "bg-border"}`} />
                <div className={`absolute left-0.5 top-0.5 w-5 h-5 rounded-full bg-white transition-transform ${method.enabled ? "translate-x-5" : ""}`} />
              </button>
            </div>
          ))}
        </div>
      </div>

      <div className="bg-card rounded-xl border border-border p-6 space-y-6">
        <h2 className="font-semibold text-foreground text-lg">Bank Account Details</h2>
        <div className="grid grid-cols-1 sm:grid-cols-3 gap-4">
          <div>
            <label className="text-sm font-medium text-foreground mb-1.5 block">Bank Name</label>
            <input type="text" value={bankName} onChange={(e) => setBankName(e.target.value)} className="w-full px-3 py-2.5 rounded-lg border border-border bg-background text-sm focus:outline-none focus:ring-2 focus:ring-accent/30" />
          </div>
          <div>
            <label className="text-sm font-medium text-foreground mb-1.5 block">Account Number</label>
            <input type="text" value={accountNumber} onChange={(e) => setAccountNumber(e.target.value)} className="w-full px-3 py-2.5 rounded-lg border border-border bg-background text-sm focus:outline-none focus:ring-2 focus:ring-accent/30" />
          </div>
          <div>
            <label className="text-sm font-medium text-foreground mb-1.5 block">Routing Number</label>
            <input type="text" value={routingNumber} onChange={(e) => setRoutingNumber(e.target.value)} className="w-full px-3 py-2.5 rounded-lg border border-border bg-background text-sm focus:outline-none focus:ring-2 focus:ring-accent/30" />
          </div>
        </div>
      </div>
    </div>
  );
}
