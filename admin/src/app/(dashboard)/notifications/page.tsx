"use client";

import { useState } from "react";
import { cn, formatDateTime } from "@/lib/utils";
import { Button } from "@/components/ui/button";
import { Bell, Check, CheckCheck, Filter, AlertTriangle, Clock, ShoppingCart, Package, Trash2 } from "lucide-react";

interface Notification {
  id: string;
  type: string;
  title: string;
  message: string;
  time: string;
  read: boolean;
}

const demoNotifications: Notification[] = [
  { id: "1", type: "expiry", title: "Expiry Alert", message: "Amoxicillin 250mg (BAT-2024-006) expires in 7 days", time: "2024-12-15 08:00", read: false },
  { id: "2", type: "low-stock", title: "Low Stock Alert", message: "Losartan 50mg is running low (8 units remaining)", time: "2024-12-15 07:30", read: false },
  { id: "3", type: "sale", title: "Sale Completed", message: "Invoice PH2401-0001 completed - $151.25", time: "2024-12-15 08:45", read: false },
  { id: "4", type: "purchase", title: "Purchase Received", message: "PO-2024-001 received - 12 items from PharmaCorp", time: "2024-12-15 10:00", read: true },
  { id: "5", type: "expiry", title: "Expiry Warning", message: "Paracetamol Syrup (BAT-2023-020) expires in 13 days", time: "2024-12-14 08:00", read: true },
  { id: "6", type: "low-stock", title: "Low Stock Alert", message: "Azithromycin 250mg is critically low (3 units)", time: "2024-12-14 07:30", read: true },
  { id: "7", type: "sale", title: "Large Sale", message: "Invoice PH2401-0005 - $311.30 (unpaid)", time: "2024-12-13 14:30", read: true },
  { id: "8", type: "system", title: "System Update", message: "PharmaLy system updated to v2.4.1", time: "2024-12-13 02:00", read: true },
  { id: "9", type: "purchase", title: "PO Approved", message: "PO-2024-003 approved and sent to supplier", time: "2024-12-12 11:00", read: true },
  { id: "10", type: "sale", title: "Payment Received", message: "Payment of $200 received from John Smith", time: "2024-12-12 09:15", read: true },
];

const typeIcons: Record<string, typeof Bell> = {
  expiry: AlertTriangle,
  "low-stock": AlertTriangle,
  sale: ShoppingCart,
  purchase: Package,
  system: Bell,
};

const typeColors: Record<string, string> = {
  expiry: "bg-destructive/10 text-destructive",
  "low-stock": "bg-warning/10 text-warning",
  sale: "bg-success/10 text-success",
  purchase: "bg-info/10 text-info",
  system: "bg-primary/10 text-primary",
};

export default function NotificationsPage() {
  const [notifications, setNotifications] = useState(demoNotifications);
  const [filter, setFilter] = useState("all");

  const filtered = notifications.filter((n) => {
    if (filter === "all") return true;
    if (filter === "unread") return !n.read;
    return n.type === filter;
  });

  const markAsRead = (id: string) => {
    setNotifications((prev) => prev.map((n) => n.id === id ? { ...n, read: true } : n));
  };

  const markAllAsRead = () => {
    setNotifications((prev) => prev.map((n) => ({ ...n, read: true })));
  };

  const deleteNotification = (id: string) => {
    setNotifications((prev) => prev.filter((n) => n.id !== id));
  };

  const unreadCount = notifications.filter((n) => !n.read).length;

  return (
    <div className="space-y-6">
      <div className="flex flex-col sm:flex-row sm:items-center sm:justify-between gap-4">
        <div>
          <h1 className="text-2xl font-bold text-foreground">Notifications</h1>
          <p className="text-muted-foreground mt-1">
            Stay updated with pharmacy alerts and activities
            {unreadCount > 0 && <span className="ml-2 inline-flex items-center px-2 py-0.5 rounded-full text-xs font-medium bg-destructive text-white">{unreadCount} unread</span>}
          </p>
        </div>
        <Button variant="outline" onClick={markAllAsRead}><CheckCheck className="h-4 w-4 mr-2" /> Mark All Read</Button>
      </div>

      <div className="flex flex-wrap gap-2">
        {["all", "unread", "expiry", "low-stock", "sale", "purchase", "system"].map((f) => (
          <button key={f} onClick={() => setFilter(f)} className={cn("px-3 py-1.5 text-xs font-medium rounded-full transition-colors capitalize", filter === f ? "bg-accent text-accent-foreground" : "bg-muted text-muted-foreground hover:bg-muted/80")}>
            {f === "all" ? "All" : f.replace("-", " ")}
          </button>
        ))}
      </div>

      <div className="space-y-2">
        {filtered.length === 0 ? (
          <div className="bg-card rounded-xl border border-border p-12 text-center">
            <Bell className="h-12 w-12 text-muted-foreground/30 mx-auto mb-3" />
            <p className="text-sm text-muted-foreground">No notifications to show</p>
          </div>
        ) : (
          filtered.map((n) => {
            const Icon = typeIcons[n.type] || Bell;
            return (
              <div key={n.id} className={cn("bg-card rounded-xl border border-border p-4 flex items-start gap-4 transition-colors", !n.read && "border-l-4 border-l-accent")}>
                <div className={cn("w-10 h-10 rounded-lg flex items-center justify-center shrink-0", typeColors[n.type])}>
                  <Icon className="h-5 w-5" />
                </div>
                <div className="flex-1 min-w-0">
                  <div className="flex items-center gap-2">
                    <h3 className={cn("text-sm", n.read ? "font-medium text-foreground" : "font-semibold text-foreground")}>{n.title}</h3>
                    {!n.read && <div className="w-2 h-2 rounded-full bg-accent" />}
                  </div>
                  <p className="text-sm text-muted-foreground mt-0.5">{n.message}</p>
                  <p className="text-xs text-muted-foreground mt-1">{n.time}</p>
                </div>
                <div className="flex items-center gap-1 shrink-0">
                  {!n.read && (
                    <button onClick={() => markAsRead(n.id)} className="p-1.5 rounded-lg hover:bg-muted transition-colors" title="Mark as read">
                      <Check className="h-4 w-4 text-muted-foreground" />
                    </button>
                  )}
                  <button onClick={() => deleteNotification(n.id)} className="p-1.5 rounded-lg hover:bg-muted transition-colors" title="Delete">
                    <Trash2 className="h-4 w-4 text-muted-foreground" />
                  </button>
                </div>
              </div>
            );
          })
        )}
      </div>
    </div>
  );
}
