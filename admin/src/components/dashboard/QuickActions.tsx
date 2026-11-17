"use client";

import Link from "next/link";
import {
  ShoppingCart,
  Pill,
  ClipboardList,
  Users,
  Truck,
  AlertTriangle,
} from "lucide-react";

const actions = [
  {
    label: "New Sale",
    href: "/sales/pos",
    icon: ShoppingCart,
    color: "bg-accent text-accent-foreground",
  },
  {
    label: "Add Medicine",
    href: "/inventory/medicines",
    icon: Pill,
    color: "bg-accent text-accent-foreground",
  },
  {
    label: "Create PO",
    href: "/purchases/orders",
    icon: ClipboardList,
    color: "bg-info text-white",
  },
  {
    label: "Add Customer",
    href: "/customers/all",
    icon: Users,
    color: "bg-success text-white",
  },
  {
    label: "Add Supplier",
    href: "/purchases/suppliers",
    icon: Truck,
    color: "bg-warning text-white",
  },
  {
    label: "Expiry Alerts",
    href: "/inventory/expiry",
    icon: AlertTriangle,
    color: "bg-destructive text-white",
  },
];

export default function QuickActions() {
  return (
    <div className="bg-card rounded-xl border border-border p-5">
      <h3 className="font-semibold text-foreground mb-4">Quick Actions</h3>
      <div className="grid grid-cols-3 sm:grid-cols-6 gap-3">
        {actions.map((action) => (
          <Link
            key={action.label}
            href={action.href}
            className="flex flex-col items-center gap-2 p-3 rounded-xl hover:bg-muted transition-colors group"
          >
            <div
              className={`w-11 h-11 rounded-xl flex items-center justify-center ${action.color} group-hover:scale-105 transition-transform`}
            >
              <action.icon className="h-5 w-5" />
            </div>
            <span className="text-xs font-medium text-foreground text-center leading-tight">
              {action.label}
            </span>
          </Link>
        ))}
      </div>
    </div>
  );
}
