"use client";

import { useState } from "react";
import { cn } from "@/lib/utils";
import { Button } from "@/components/ui/button";
import { Save, Shield, Package, ShoppingCart, Users, FileText, Settings, BarChart3, CreditCard } from "lucide-react";

interface PermissionGroup {
  name: string;
  icon: typeof Package;
  permissions: { label: string; key: string }[];
}

const permissionGroups: PermissionGroup[] = [
  { name: "Inventory", icon: Package, permissions: [
    { label: "View Medicines", key: "inventory.view" },
    { label: "Add Medicine", key: "inventory.add" },
    { label: "Edit Medicine", key: "inventory.edit" },
    { label: "Delete Medicine", key: "inventory.delete" },
    { label: "Manage Categories", key: "inventory.categories" },
    { label: "Manage Batches", key: "inventory.batches" },
    { label: "Stock Adjustments", key: "inventory.adjustments" },
    { label: "Stock Transfers", key: "inventory.transfers" },
    { label: "Barcode Management", key: "inventory.barcodes" },
  ]},
  { name: "Sales", icon: ShoppingCart, permissions: [
    { label: "POS Access", key: "sales.pos" },
    { label: "View Sales", key: "sales.view" },
    { label: "Create Sales", key: "sales.create" },
    { label: "Edit Sales", key: "sales.edit" },
    { label: "Process Returns", key: "sales.returns" },
    { label: "Manage Invoices", key: "sales.invoices" },
    { label: "Manage Quotations", key: "sales.quotations" },
  ]},
  { name: "Purchases", icon: FileText, permissions: [
    { label: "View Purchases", key: "purchases.view" },
    { label: "Create Purchase Orders", key: "purchases.create" },
    { label: "Approve Orders", key: "purchases.approve" },
    { label: "Manage Suppliers", key: "purchases.suppliers" },
    { label: "Process Returns", key: "purchases.returns" },
  ]},
  { name: "Customers", icon: Users, permissions: [
    { label: "View Customers", key: "customers.view" },
    { label: "Add Customer", key: "customers.add" },
    { label: "Edit Customer", key: "customers.edit" },
    { label: "Manage Groups", key: "customers.groups" },
    { label: "View Transactions", key: "customers.transactions" },
  ]},
  { name: "Finance", icon: CreditCard, permissions: [
    { label: "View Payments", key: "finance.payments" },
    { label: "Record Payments", key: "finance.record" },
    { label: "Manage Expenses", key: "finance.expenses" },
    { label: "Cash Register", key: "finance.cashier" },
    { label: "View Transactions", key: "finance.transactions" },
  ]},
  { name: "Reports", icon: BarChart3, permissions: [
    { label: "Sales Reports", key: "reports.sales" },
    { label: "Purchase Reports", key: "reports.purchases" },
    { label: "Inventory Reports", key: "reports.inventory" },
    { label: "Profit & Loss", key: "reports.profitloss" },
    { label: "Tax Reports", key: "reports.tax" },
  ]},
  { name: "Settings", icon: Settings, permissions: [
    { label: "General Settings", key: "settings.general" },
    { label: "Manage Staff", key: "settings.staff" },
    { label: "Manage Roles", key: "settings.roles" },
    { label: "Payment Settings", key: "settings.payment" },
    { label: "Invoice Settings", key: "settings.invoice" },
  ]},
];

export default function PermissionsPage() {
  const [selectedRole, setSelectedRole] = useState("Pharmacist");
  const [permissions, setPermissions] = useState<Record<string, boolean>>({
    "inventory.view": true, "inventory.add": true, "inventory.edit": true, "inventory.delete": false,
    "inventory.categories": true, "inventory.batches": true, "inventory.adjustments": true,
    "inventory.transfers": false, "inventory.barcodes": true,
    "sales.pos": true, "sales.view": true, "sales.create": true, "sales.edit": false,
    "sales.returns": true, "sales.invoices": true, "sales.quotations": false,
    "purchases.view": true, "purchases.create": false, "purchases.approve": false,
    "purchases.suppliers": true, "purchases.returns": false,
    "customers.view": true, "customers.add": true, "customers.edit": true,
    "customers.groups": false, "customers.transactions": true,
    "finance.payments": true, "finance.record": true, "finance.expenses": false,
    "finance.cashier": false, "finance.transactions": true,
    "reports.sales": true, "reports.purchases": true, "reports.inventory": true,
    "reports.profitloss": false, "reports.tax": false,
    "settings.general": false, "settings.staff": false, "settings.roles": false,
    "settings.payment": false, "settings.invoice": false,
  });

  const togglePermission = (key: string) => {
    setPermissions((prev) => ({ ...prev, [key]: !prev[key] }));
  };

  const roles = ["Administrator", "Pharmacist", "Cashier", "Inventory Clerk", "Manager"];

  return (
    <div className="space-y-6">
      <div className="flex flex-col sm:flex-row sm:items-center sm:justify-between gap-4">
        <div>
          <h1 className="text-2xl font-bold text-foreground">Permissions</h1>
          <p className="text-muted-foreground mt-1">Configure role-based access control</p>
        </div>
        <Button><Save className="h-4 w-4 mr-2" /> Save Changes</Button>
      </div>

      <div className="bg-card rounded-xl border border-border p-4">
        <label className="text-sm font-medium text-foreground mb-2 block">Select Role</label>
        <div className="flex flex-wrap gap-2">
          {roles.map((r) => (
            <button key={r} onClick={() => setSelectedRole(r)} className={cn("px-4 py-2 rounded-lg text-sm font-medium transition-colors", selectedRole === r ? "bg-accent text-accent-foreground" : "bg-muted text-muted-foreground hover:bg-muted/80")}>{r}</button>
          ))}
        </div>
      </div>

      <div className="space-y-4">
        {permissionGroups.map((group) => {
          const Icon = group.icon;
          const allChecked = group.permissions.every((p) => permissions[p.key]);
          return (
            <div key={group.name} className="bg-card rounded-xl border border-border overflow-hidden">
              <div className="flex items-center justify-between px-5 py-4 border-b border-border">
                <div className="flex items-center gap-2">
                  <Icon className="h-5 w-5 text-primary" />
                  <h2 className="font-semibold text-foreground">{group.name}</h2>
                </div>
                <button onClick={() => {
                  const newPerms = { ...permissions };
                  group.permissions.forEach((p) => { newPerms[p.key] = !allChecked; });
                  setPermissions(newPerms);
                }} className={cn("text-xs font-medium px-3 py-1 rounded-full transition-colors", allChecked ? "bg-success/10 text-success" : "bg-muted text-muted-foreground")}>
                  {allChecked ? "All Selected" : "Select All"}
                </button>
              </div>
              <div className="p-5 grid grid-cols-1 sm:grid-cols-2 lg:grid-cols-3 gap-3">
                {group.permissions.map((p) => (
                  <label key={p.key} className="flex items-center gap-3 cursor-pointer p-2 rounded-lg hover:bg-muted/30 transition-colors">
                    <div className={cn("w-5 h-5 rounded border-2 flex items-center justify-center transition-colors", permissions[p.key] ? "bg-primary border-primary" : "border-border")}>
                      {permissions[p.key] && <svg className="w-3 h-3 text-white" fill="none" viewBox="0 0 24 24" stroke="currentColor"><path strokeLinecap="round" strokeLinejoin="round" strokeWidth={3} d="M5 13l4 4L19 7" /></svg>}
                    </div>
                    <span className="text-sm text-foreground">{p.label}</span>
                  </label>
                ))}
              </div>
            </div>
          );
        })}
      </div>
    </div>
  );
}
