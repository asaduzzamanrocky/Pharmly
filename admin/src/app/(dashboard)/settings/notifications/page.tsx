"use client";

import { useState } from "react";
import { Button } from "@/components/ui/button";
import { Save, Bell, Mail, MessageSquare, Smartphone } from "lucide-react";

export default function NotificationSettingsPage() {
  const [lowStockEmail, setLowStockEmail] = useState(true);
  const [lowStockApp, setLowStockApp] = useState(true);
  const [expiryEmail, setExpiryEmail] = useState(true);
  const [expiryApp, setExpiryApp] = useState(true);
  const [salesEmail, setSalesEmail] = useState(false);
  const [salesApp, setSalesApp] = useState(true);
  const [purchaseEmail, setPurchaseEmail] = useState(true);
  const [purchaseApp, setPurchaseApp] = useState(true);
  const [paymentEmail, setPaymentEmail] = useState(true);
  const [paymentApp, setPaymentApp] = useState(true);
  const [dailyDigest, setDailyDigest] = useState(true);
  const [weeklyReport, setWeeklyReport] = useState(true);

  const Toggle = ({ enabled, setEnabled }: { enabled: boolean; setEnabled: (v: boolean) => void }) => (
    <button onClick={() => setEnabled(!enabled)} className="relative">
      <div className={`w-11 h-6 rounded-full transition-colors ${enabled ? "bg-primary" : "bg-border"}`} />
      <div className={`absolute left-0.5 top-0.5 w-5 h-5 rounded-full bg-white transition-transform ${enabled ? "translate-x-5" : ""}`} />
    </button>
  );

  const notifications = [
    { name: "Low Stock Alerts", desc: "When inventory falls below reorder level", email: lowStockEmail, setEmail: setLowStockEmail, app: lowStockApp, setApp: setLowStockApp },
    { name: "Expiry Warnings", desc: "When medicines are approaching expiry", email: expiryEmail, setEmail: setExpiryEmail, app: expiryApp, setApp: setExpiryApp },
    { name: "Sales Notifications", desc: "New sale completions and large transactions", email: salesEmail, setEmail: setSalesEmail, app: salesApp, setApp: setSalesApp },
    { name: "Purchase Updates", desc: "PO approvals, deliveries, and returns", email: purchaseEmail, setEmail: setPurchaseEmail, app: purchaseApp, setApp: setPurchaseApp },
    { name: "Payment Alerts", desc: "Payment received, overdue invoices", email: paymentEmail, setEmail: setPaymentEmail, app: paymentApp, setApp: setPaymentApp },
  ];

  return (
    <div className="space-y-6">
      <div className="flex flex-col sm:flex-row sm:items-center sm:justify-between gap-4">
        <div>
          <h1 className="text-2xl font-bold text-foreground">Notification Settings</h1>
          <p className="text-muted-foreground mt-1">Configure how and when you receive notifications</p>
        </div>
        <Button><Save className="h-4 w-4 mr-2" /> Save Changes</Button>
      </div>

      <div className="bg-card rounded-xl border border-border overflow-hidden">
        <div className="px-5 py-4 border-b border-border">
          <h2 className="font-semibold text-foreground">Notification Preferences</h2>
        </div>
        <div className="overflow-x-auto">
        <table className="w-full">
          <thead>
            <tr className="border-b border-border">
              <th className="text-left text-xs font-medium text-muted-foreground uppercase px-5 py-3">Notification</th>
              <th className="text-center text-xs font-medium text-muted-foreground uppercase px-5 py-3 w-24"><Mail className="h-4 w-4 mx-auto" /></th>
              <th className="text-center text-xs font-medium text-muted-foreground uppercase px-5 py-3 w-24"><Bell className="h-4 w-4 mx-auto" /></th>
            </tr>
          </thead>
          <tbody className="divide-y divide-border">
            {notifications.map((n) => (
              <tr key={n.name} className="hover:bg-muted/30">
                <td className="px-5 py-3.5">
                  <p className="text-sm font-medium text-foreground">{n.name}</p>
                  <p className="text-xs text-muted-foreground">{n.desc}</p>
                </td>
                <td className="px-5 py-3.5 text-center"><Toggle enabled={n.email} setEnabled={n.setEmail} /></td>
                <td className="px-5 py-3.5 text-center"><Toggle enabled={n.app} setEnabled={n.setApp} /></td>
              </tr>
            ))}
          </tbody>
        </table>
        </div>
      </div>

      <div className="bg-card rounded-xl border border-border p-6 space-y-6">
        <h2 className="font-semibold text-foreground text-lg">Digest &amp; Reports</h2>
        <div className="space-y-4">
          <div className="flex items-center justify-between p-3 rounded-lg hover:bg-muted/30 transition-colors">
            <div>
              <p className="text-sm font-medium text-foreground">Daily Digest</p>
              <p className="text-xs text-muted-foreground">Receive a daily summary of pharmacy activities</p>
            </div>
            <Toggle enabled={dailyDigest} setEnabled={setDailyDigest} />
          </div>
          <div className="flex items-center justify-between p-3 rounded-lg hover:bg-muted/30 transition-colors">
            <div>
              <p className="text-sm font-medium text-foreground">Weekly Report</p>
              <p className="text-xs text-muted-foreground">Receive weekly sales and inventory summary</p>
            </div>
            <Toggle enabled={weeklyReport} setEnabled={setWeeklyReport} />
          </div>
        </div>
      </div>
    </div>
  );
}
