"use client";

import { useState } from "react";
import { formatCurrency } from "@/lib/utils";
import { Button } from "@/components/ui/button";
import { Dialog, DialogContent, DialogHeader, DialogTitle, DialogFooter } from "@/components/ui/dialog";
import { Input } from "@/components/ui/input";
import { Label } from "@/components/ui/label";
import { Textarea } from "@/components/ui/textarea";
import ActionMenu from "@/components/ui/action-menu";
import { Search, Plus, Eye, Edit, Trash2, Users } from "lucide-react";
import { toast } from "sonner";

interface Customer {
  id: string;
  name: string;
  customerId: string;
  phone: string;
  email: string;
  group: string;
  totalPurchases: number;
  balance: number;
  status: string;
}

const demoCustomers: Customer[] = [
  { id: "1", name: "John Smith", customerId: "CUS-001", phone: "+1-555-1001", email: "john@email.com", group: "Regular", totalPurchases: 2450.00, balance: 0, status: "active" },
  { id: "2", name: "Emily Davis", customerId: "CUS-002", phone: "+1-555-1002", email: "emily@email.com", group: "Premium", totalPurchases: 5680.00, balance: 120.00, status: "active" },
  { id: "3", name: "Robert Wilson", customerId: "CUS-003", phone: "+1-555-1003", email: "robert@email.com", group: "Regular", totalPurchases: 1890.00, balance: 231.00, status: "active" },
  { id: "4", name: "Maria Garcia", customerId: "CUS-004", phone: "+1-555-1004", email: "maria@email.com", group: "Senior", totalPurchases: 3200.00, balance: 0, status: "active" },
  { id: "5", name: "David Brown", customerId: "CUS-005", phone: "+1-555-1005", email: "david@email.com", group: "Regular", totalPurchases: 890.00, balance: 311.30, status: "active" },
  { id: "6", name: "Sarah Johnson", customerId: "CUS-006", phone: "+1-555-1006", email: "sarah@email.com", group: "Premium", totalPurchases: 7800.00, balance: 0, status: "active" },
  { id: "7", name: "Michael Lee", customerId: "CUS-007", phone: "+1-555-1007", email: "michael@email.com", group: "Regular", totalPurchases: 1560.00, balance: 0, status: "active" },
  { id: "8", name: "Jennifer White", customerId: "CUS-008", phone: "+1-555-1008", email: "jennifer@email.com", group: "Senior", totalPurchases: 2100.00, balance: 96.80, status: "inactive" },
];

export default function CustomersPage() {
  const [search, setSearch] = useState("");
  const [openMenu, setOpenMenu] = useState<string | null>(null);
  const [openAdd, setOpenAdd] = useState(false);
  const [viewItem, setViewItem] = useState<Customer | null>(null);
  const [editItem, setEditItem] = useState<Customer | null>(null);
  const [deleteItem, setDeleteItem] = useState<Customer | null>(null);

  const filtered = demoCustomers.filter((c) =>
    c.name.toLowerCase().includes(search.toLowerCase()) || c.customerId.toLowerCase().includes(search.toLowerCase())
  );

  return (
    <div className="space-y-6">
      <div className="flex flex-col sm:flex-row sm:items-center sm:justify-between gap-4">
        <div>
          <h1 className="text-2xl font-bold text-foreground">Customers</h1>
          <p className="text-muted-foreground mt-1">Manage your customer directory ({filtered.length} customers)</p>
        </div>
        <Button onClick={() => setOpenAdd(true)}><Plus className="h-4 w-4 mr-2" /> Add Customer</Button>
      </div>

      <div className="bg-card rounded-xl border border-border p-4">
        <div className="relative">
          <Search className="absolute left-3 top-1/2 -translate-y-1/2 h-4 w-4 text-muted-foreground" />
          <input type="text" placeholder="Search customers..." value={search} onChange={(e) => setSearch(e.target.value)} className="w-full pl-9 pr-4 py-2.5 rounded-lg border border-border bg-background text-sm focus:outline-none focus:ring-2 focus:ring-accent/30" />
        </div>
      </div>

      <div className="bg-card rounded-xl border border-border overflow-hidden">
        <div className="overflow-x-auto">
          <table className="w-full">
            <thead>
              <tr className="border-b border-border">
                <th className="text-left text-xs font-medium text-muted-foreground uppercase tracking-wider px-5 py-3">Customer</th>
                <th className="text-left text-xs font-medium text-muted-foreground uppercase tracking-wider px-5 py-3 hidden md:table-cell">Phone</th>
                <th className="text-left text-xs font-medium text-muted-foreground uppercase tracking-wider px-5 py-3 hidden lg:table-cell">Group</th>
                <th className="text-right text-xs font-medium text-muted-foreground uppercase tracking-wider px-5 py-3">Total Purchases</th>
                <th className="text-right text-xs font-medium text-muted-foreground uppercase tracking-wider px-5 py-3 hidden sm:table-cell">Balance</th>
                <th className="text-center text-xs font-medium text-muted-foreground uppercase tracking-wider px-5 py-3">Status</th>
                <th className="text-right text-xs font-medium text-muted-foreground uppercase tracking-wider px-5 py-3">Actions</th>
              </tr>
            </thead>
            <tbody className="divide-y divide-border">
              {filtered.map((customer) => (
                <tr key={customer.id} className="hover:bg-muted/30 transition-colors">
                  <td className="px-5 py-3.5">
                    <div className="flex items-center gap-3">
                      <div className="w-9 h-9 rounded-full bg-primary/10 flex items-center justify-center text-primary text-sm font-semibold">{customer.name.split(" ").map((n) => n[0]).join("")}</div>
                      <div><p className="text-sm font-medium text-foreground">{customer.name}</p><p className="text-xs text-muted-foreground">{customer.customerId}</p></div>
                    </div>
                  </td>
                  <td className="px-5 py-3.5 hidden md:table-cell"><span className="text-sm text-foreground">{customer.phone}</span></td>
                  <td className="px-5 py-3.5 hidden lg:table-cell"><span className="inline-flex items-center px-2.5 py-0.5 rounded-full text-xs font-medium bg-primary/10 text-primary">{customer.group}</span></td>
                  <td className="px-5 py-3.5 text-right"><span className="text-sm font-semibold text-foreground">{formatCurrency(customer.totalPurchases)}</span></td>
                  <td className="px-5 py-3.5 text-right hidden sm:table-cell"><span className={`text-sm font-semibold ${customer.balance > 0 ? "text-warning" : "text-foreground"}`}>{formatCurrency(customer.balance)}</span></td>
                  <td className="px-5 py-3.5 text-center"><span className={`inline-flex items-center px-2.5 py-0.5 rounded-full text-xs font-medium border ${customer.status === "active" ? "bg-success/10 text-success border-success/20" : "bg-muted text-muted-foreground border-border"}`}>{customer.status}</span></td>
                  <td className="px-5 py-3.5 text-right">
                    <ActionMenu
                      activeMenu={openMenu}
                      menuId={customer.id}
                      setActiveMenu={setOpenMenu}
                      items={[
                        { label: "View", icon: Eye, onClick: () => setViewItem(customer) },
                        { label: "Edit", icon: Edit, onClick: () => setEditItem(customer) },
                        { label: "Delete", icon: Trash2, onClick: () => setDeleteItem(customer), destructive: true },
                      ]}
                    />
                  </td>
                </tr>
              ))}
            </tbody>
          </table>
        </div>
      </div>

      {/* View Dialog */}
      <Dialog open={!!viewItem} onOpenChange={() => setViewItem(null)}>
        <DialogContent>
          <DialogHeader><DialogTitle>Customer Details</DialogTitle></DialogHeader>
          {viewItem && (
            <div className="space-y-4">
              <div className="flex items-center gap-4">
                <div className="w-14 h-14 rounded-full bg-primary/10 flex items-center justify-center text-primary text-lg font-bold">{viewItem.name.split(" ").map((n) => n[0]).join("")}</div>
                <div><p className="text-lg font-semibold">{viewItem.name}</p><p className="text-sm text-muted-foreground">{viewItem.customerId}</p></div>
              </div>
              <div className="grid grid-cols-2 gap-4">
                <div><p className="text-xs text-muted-foreground">Phone</p><p className="text-sm font-medium">{viewItem.phone}</p></div>
                <div><p className="text-xs text-muted-foreground">Email</p><p className="text-sm font-medium">{viewItem.email}</p></div>
                <div><p className="text-xs text-muted-foreground">Group</p><p className="text-sm font-medium">{viewItem.group}</p></div>
                <div><p className="text-xs text-muted-foreground">Status</p><p className="text-sm font-medium capitalize">{viewItem.status}</p></div>
                <div><p className="text-xs text-muted-foreground">Total Purchases</p><p className="text-sm font-semibold">{formatCurrency(viewItem.totalPurchases)}</p></div>
                <div><p className="text-xs text-muted-foreground">Outstanding Balance</p><p className="text-sm font-semibold">{formatCurrency(viewItem.balance)}</p></div>
              </div>
              <DialogFooter><Button variant="outline" onClick={() => setViewItem(null)}>Close</Button></DialogFooter>
            </div>
          )}
        </DialogContent>
      </Dialog>

      {/* Edit Dialog */}
      <Dialog open={!!editItem} onOpenChange={() => setEditItem(null)}>
        <DialogContent>
          <DialogHeader><DialogTitle>Edit Customer</DialogTitle></DialogHeader>
          {editItem && (
            <form onSubmit={(e) => { e.preventDefault(); toast.success("Customer updated successfully!"); setEditItem(null); }}>
              <div className="grid grid-cols-1 sm:grid-cols-2 gap-4 py-4">
                <div className="space-y-2"><Label>Full Name</Label><Input defaultValue={editItem.name} required /></div>
                <div className="space-y-2"><Label>Phone</Label><Input defaultValue={editItem.phone} required /></div>
                <div className="space-y-2"><Label>Email</Label><Input type="email" defaultValue={editItem.email} required /></div>
                <div className="space-y-2"><Label>Group</Label>
                  <select defaultValue={editItem.group} className="w-full px-3 py-2.5 rounded-lg border border-border bg-background text-sm focus:outline-none focus:ring-2 focus:ring-accent/30">
                    <option value="Regular">Regular</option><option value="Premium">Premium</option><option value="Senior">Senior</option><option value="Corporate">Corporate</option>
                  </select>
                </div>
              </div>
              <DialogFooter><Button type="button" variant="outline" onClick={() => setEditItem(null)}>Cancel</Button><Button type="submit">Update</Button></DialogFooter>
            </form>
          )}
        </DialogContent>
      </Dialog>

      {/* Delete Dialog */}
      <Dialog open={!!deleteItem} onOpenChange={() => setDeleteItem(null)}>
        <DialogContent>
          <DialogHeader><DialogTitle>Delete Customer</DialogTitle></DialogHeader>
          {deleteItem && (
            <div className="space-y-4">
              <p className="text-sm text-muted-foreground">Are you sure you want to delete <span className="font-semibold text-foreground">{deleteItem.name}</span>? This action cannot be undone.</p>
              <DialogFooter><Button variant="outline" onClick={() => setDeleteItem(null)}>Cancel</Button><Button variant="destructive" onClick={() => { toast.success("Customer deleted successfully!"); setDeleteItem(null); }}>Delete</Button></DialogFooter>
            </div>
          )}
        </DialogContent>
      </Dialog>

      {/* Add Dialog */}
      <Dialog open={openAdd} onOpenChange={setOpenAdd}>
        <DialogContent className="sm:max-w-[600px]">
          <DialogHeader><DialogTitle>Add Customer</DialogTitle></DialogHeader>
          <form onSubmit={(e) => { e.preventDefault(); toast.success("Customer created successfully!"); setOpenAdd(false); }}>
            <div className="grid grid-cols-1 sm:grid-cols-2 gap-4 py-4">
              <div className="space-y-2"><Label htmlFor="name">Full Name</Label><Input id="name" placeholder="Enter full name" /></div>
              <div className="space-y-2"><Label htmlFor="phone">Phone</Label><Input id="phone" placeholder="Enter phone number" /></div>
              <div className="space-y-2"><Label htmlFor="email">Email</Label><Input id="email" type="email" placeholder="Enter email address" /></div>
              <div className="space-y-2"><Label htmlFor="group">Group</Label>
                <select id="group" className="w-full px-3 py-2.5 rounded-lg border border-border bg-background text-sm focus:outline-none focus:ring-2 focus:ring-accent/30">
                  <option value="Regular">Regular</option><option value="Premium">Premium</option><option value="Senior">Senior</option><option value="Corporate">Corporate</option>
                </select>
              </div>
              <div className="space-y-2 sm:col-span-2"><Label htmlFor="notes">Notes</Label><Textarea id="notes" placeholder="Additional notes about the customer" /></div>
            </div>
            <DialogFooter><Button type="button" variant="outline" onClick={() => setOpenAdd(false)}>Cancel</Button><Button type="submit">Save</Button></DialogFooter>
          </form>
        </DialogContent>
      </Dialog>
    </div>
  );
}
