"use client";

import { useState } from "react";
import { cn, formatDate } from "@/lib/utils";
import { Button } from "@/components/ui/button";
import { Dialog, DialogContent, DialogHeader, DialogTitle, DialogFooter } from "@/components/ui/dialog";
import { Input } from "@/components/ui/input";
import { Label } from "@/components/ui/label";
import { Plus, Search, Download, Eye, Edit, Trash2, UserCheck, UserX, Shield } from "lucide-react";
import { toast } from "sonner";
import ActionMenu from "@/components/ui/action-menu";

interface StaffMember {
  id: string;
  name: string;
  email: string;
  phone: string;
  role: string;
  department: string;
  joinDate: string;
  status: string;
  lastActive: string;
}

const demoStaff: StaffMember[] = [
  { id: "1", name: "Sarah Wilson", email: "sarah@pharmaly.com", phone: "+1-555-2001", role: "Pharmacist", department: "Pharmacy", joinDate: "2022-03-15", status: "active", lastActive: "2024-12-15" },
  { id: "2", name: "Mike Johnson", email: "mike@pharmaly.com", phone: "+1-555-2002", role: "Cashier", department: "Sales", joinDate: "2023-01-10", status: "active", lastActive: "2024-12-15" },
  { id: "3", name: "Emily Chen", email: "emily@pharmaly.com", phone: "+1-555-2003", role: "Pharmacist", department: "Pharmacy", joinDate: "2023-06-20", status: "active", lastActive: "2024-12-14" },
  { id: "4", name: "James Taylor", email: "james@pharmaly.com", phone: "+1-555-2004", role: "Manager", department: "Management", joinDate: "2021-09-01", status: "active", lastActive: "2024-12-15" },
  { id: "5", name: "Amanda Clark", email: "amanda@pharmaly.com", phone: "+1-555-2005", role: "Cashier", department: "Sales", joinDate: "2024-02-14", status: "active", lastActive: "2024-12-13" },
  { id: "6", name: "David Kim", email: "david@pharmaly.com", phone: "+1-555-2006", role: "Inventory Clerk", department: "Inventory", joinDate: "2023-08-05", status: "inactive", lastActive: "2024-11-30" },
  { id: "7", name: "Lisa Brown", email: "lisa@pharmaly.com", phone: "+1-555-2007", role: "Pharmacist", department: "Pharmacy", joinDate: "2024-01-08", status: "active", lastActive: "2024-12-12" },
];

const roleColors: Record<string, string> = {
  Manager: "bg-primary/10 text-primary",
  Pharmacist: "bg-success/10 text-success",
  Cashier: "bg-info/10 text-info",
  "Inventory Clerk": "bg-warning/10 text-warning",
};

export default function StaffMembersPage() {
  const [search, setSearch] = useState("");
  const [roleFilter, setRoleFilter] = useState("all");
  const [openMenu, setOpenMenu] = useState<string | null>(null);
  const [openAdd, setOpenAdd] = useState(false);
  const [viewItem, setViewItem] = useState<StaffMember | null>(null);
  const [editItem, setEditItem] = useState<StaffMember | null>(null);
  const [deleteItem, setDeleteItem] = useState<StaffMember | null>(null);

  const filtered = demoStaff.filter((s) => {
    const matchSearch = s.name.toLowerCase().includes(search.toLowerCase()) || s.email.toLowerCase().includes(search.toLowerCase());
    const matchRole = roleFilter === "all" || s.role === roleFilter;
    return matchSearch && matchRole;
  });

  return (
    <div className="space-y-6">
      <div className="flex flex-col sm:flex-row sm:items-center sm:justify-between gap-4">
        <div>
          <h1 className="text-2xl font-bold text-foreground">Staff Members</h1>
          <p className="text-muted-foreground mt-1">Manage your pharmacy staff ({filtered.length} members)</p>
        </div>
        <div className="flex gap-2">
          <Button variant="outline"><Download className="h-4 w-4 mr-2" /> Export</Button>
          <Button onClick={() => setOpenAdd(true)}><Plus className="h-4 w-4 mr-2" /> Add Member</Button>
        </div>
      </div>

      <div className="grid grid-cols-1 sm:grid-cols-3 gap-4">
        <div className="bg-card rounded-xl border border-border p-4"><div className="flex items-center gap-3"><div className="w-10 h-10 rounded-lg bg-success/10 flex items-center justify-center"><UserCheck className="h-5 w-5 text-success" /></div><div><p className="text-xs font-medium text-muted-foreground">Active</p><p className="text-xl font-bold text-foreground">{demoStaff.filter((s) => s.status === "active").length}</p></div></div></div>
        <div className="bg-card rounded-xl border border-border p-4"><div className="flex items-center gap-3"><div className="w-10 h-10 rounded-lg bg-destructive/10 flex items-center justify-center"><UserX className="h-5 w-5 text-destructive" /></div><div><p className="text-xs font-medium text-muted-foreground">Inactive</p><p className="text-xl font-bold text-foreground">{demoStaff.filter((s) => s.status === "inactive").length}</p></div></div></div>
        <div className="bg-card rounded-xl border border-border p-4"><div className="flex items-center gap-3"><div className="w-10 h-10 rounded-lg bg-primary/10 flex items-center justify-center"><Shield className="h-5 w-5 text-primary" /></div><div><p className="text-xs font-medium text-muted-foreground">Roles</p><p className="text-xl font-bold text-foreground">{new Set(demoStaff.map((s) => s.role)).size}</p></div></div></div>
      </div>

      <div className="bg-card rounded-xl border border-border p-4">
        <div className="flex flex-col sm:flex-row gap-3">
          <div className="relative flex-1"><Search className="absolute left-3 top-1/2 -translate-y-1/2 h-4 w-4 text-muted-foreground" /><input type="text" placeholder="Search staff members..." value={search} onChange={(e) => setSearch(e.target.value)} className="w-full pl-9 pr-4 py-2.5 rounded-lg border border-border bg-background text-sm focus:outline-none focus:ring-2 focus:ring-accent/30 focus:border-accent transition-all" /></div>
          <select value={roleFilter} onChange={(e) => setRoleFilter(e.target.value)} className="px-3 py-2.5 rounded-lg border border-border bg-background text-sm">
            <option value="all">All Roles</option><option value="Manager">Manager</option><option value="Pharmacist">Pharmacist</option><option value="Cashier">Cashier</option><option value="Inventory Clerk">Inventory Clerk</option>
          </select>
        </div>
      </div>

      <div className="bg-card rounded-xl border border-border overflow-hidden">
        <div className="overflow-x-auto">
          <table className="w-full">
            <thead><tr className="border-b border-border">
              <th className="text-left text-xs font-medium text-muted-foreground uppercase tracking-wider px-5 py-3">Member</th>
              <th className="text-left text-xs font-medium text-muted-foreground uppercase tracking-wider px-5 py-3 hidden md:table-cell">Role</th>
              <th className="text-left text-xs font-medium text-muted-foreground uppercase tracking-wider px-5 py-3 hidden lg:table-cell">Department</th>
              <th className="text-center text-xs font-medium text-muted-foreground uppercase tracking-wider px-5 py-3">Status</th>
              <th className="text-left text-xs font-medium text-muted-foreground uppercase tracking-wider px-5 py-3 hidden sm:table-cell">Joined</th>
              <th className="text-right text-xs font-medium text-muted-foreground uppercase tracking-wider px-5 py-3">Actions</th>
            </tr></thead>
            <tbody className="divide-y divide-border">
              {filtered.map((s) => (
                <tr key={s.id} className="hover:bg-muted/30 transition-colors">
                  <td className="px-5 py-3.5"><div className="flex items-center gap-3"><div className="w-9 h-9 rounded-full bg-primary/10 flex items-center justify-center text-primary text-sm font-semibold">{s.name.split(" ").map((n) => n[0]).join("")}</div><div><p className="text-sm font-medium text-foreground">{s.name}</p><p className="text-xs text-muted-foreground">{s.email}</p></div></div></td>
                  <td className="px-5 py-3.5 hidden md:table-cell"><span className={cn("inline-flex items-center px-2.5 py-0.5 rounded-full text-xs font-medium", roleColors[s.role])}>{s.role}</span></td>
                  <td className="px-5 py-3.5 hidden lg:table-cell"><span className="text-sm text-foreground">{s.department}</span></td>
                  <td className="px-5 py-3.5 text-center"><span className={cn("inline-flex items-center px-2.5 py-0.5 rounded-full text-xs font-medium border capitalize", s.status === "active" ? "bg-success/10 text-success border-success/20" : "bg-muted text-muted-foreground border-border")}>{s.status}</span></td>
                  <td className="px-5 py-3.5 hidden sm:table-cell"><span className="text-sm text-muted-foreground">{formatDate(s.joinDate)}</span></td>
                  <td className="px-5 py-3.5 text-right">
                    <ActionMenu activeMenu={openMenu} menuId={s.id} setActiveMenu={setOpenMenu} items={[
                      { label: "View", icon: Eye, onClick: () => setViewItem(s) },
                      { label: "Edit", icon: Edit, onClick: () => setEditItem(s) },
                      { label: "Delete", icon: Trash2, onClick: () => setDeleteItem(s), destructive: true },
                    ]} />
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
          <DialogHeader><DialogTitle>Staff Details</DialogTitle></DialogHeader>
          {viewItem && (
            <div className="space-y-4">
              <div className="flex items-center gap-3"><div className="w-12 h-12 rounded-full bg-primary/10 flex items-center justify-center text-primary font-bold">{viewItem.name.split(" ").map((n) => n[0]).join("")}</div><div><p className="text-lg font-semibold">{viewItem.name}</p><p className="text-sm text-muted-foreground">{viewItem.email}</p></div></div>
              <div className="grid grid-cols-2 gap-4">
                <div><p className="text-xs text-muted-foreground">Phone</p><p className="text-sm font-medium">{viewItem.phone}</p></div>
                <div><p className="text-xs text-muted-foreground">Role</p><p className="text-sm font-medium">{viewItem.role}</p></div>
                <div><p className="text-xs text-muted-foreground">Department</p><p className="text-sm font-medium">{viewItem.department}</p></div>
                <div><p className="text-xs text-muted-foreground">Status</p><p className="text-sm font-medium capitalize">{viewItem.status}</p></div>
                <div><p className="text-xs text-muted-foreground">Join Date</p><p className="text-sm font-medium">{formatDate(viewItem.joinDate)}</p></div>
                <div><p className="text-xs text-muted-foreground">Last Active</p><p className="text-sm font-medium">{formatDate(viewItem.lastActive)}</p></div>
              </div>
              <DialogFooter><Button variant="outline" onClick={() => setViewItem(null)}>Close</Button></DialogFooter>
            </div>
          )}
        </DialogContent>
      </Dialog>

      {/* Edit Dialog */}
      <Dialog open={!!editItem} onOpenChange={() => setEditItem(null)}>
        <DialogContent>
          <DialogHeader><DialogTitle>Edit Staff Member</DialogTitle></DialogHeader>
          {editItem && (
            <form onSubmit={(e) => { e.preventDefault(); toast.success("Staff member updated!"); setEditItem(null); }}>
              <div className="grid grid-cols-1 sm:grid-cols-2 gap-4 py-4">
                <div className="space-y-2"><Label>Full Name</Label><Input defaultValue={editItem.name} required /></div>
                <div className="space-y-2"><Label>Email</Label><Input type="email" defaultValue={editItem.email} required /></div>
                <div className="space-y-2"><Label>Phone</Label><Input defaultValue={editItem.phone} required /></div>
                <div className="space-y-2"><Label>Role</Label>
                  <select defaultValue={editItem.role} className="w-full px-3 py-2.5 rounded-lg border border-border bg-background text-sm focus:outline-none focus:ring-2 focus:ring-accent/30">
                    <option value="Pharmacist">Pharmacist</option><option value="Cashier">Cashier</option><option value="Inventory Clerk">Inventory Clerk</option><option value="Manager">Manager</option>
                  </select>
                </div>
                <div className="space-y-2 sm:col-span-2"><Label>Department</Label>
                  <select defaultValue={editItem.department} className="w-full px-3 py-2.5 rounded-lg border border-border bg-background text-sm focus:outline-none focus:ring-2 focus:ring-accent/30">
                    <option value="Pharmacy">Pharmacy</option><option value="Sales">Sales</option><option value="Inventory">Inventory</option><option value="Management">Management</option>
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
          <DialogHeader><DialogTitle>Delete Staff Member</DialogTitle></DialogHeader>
          {deleteItem && (
            <div className="space-y-4">
              <p className="text-sm text-muted-foreground">Are you sure you want to delete <span className="font-semibold text-foreground">{deleteItem.name}</span>?</p>
              <DialogFooter><Button variant="outline" onClick={() => setDeleteItem(null)}>Cancel</Button><Button variant="destructive" onClick={() => { toast.success("Staff member deleted!"); setDeleteItem(null); }}>Delete</Button></DialogFooter>
            </div>
          )}
        </DialogContent>
      </Dialog>

      {/* Add Dialog */}
      <Dialog open={openAdd} onOpenChange={setOpenAdd}>
        <DialogContent className="sm:max-w-[600px]">
          <DialogHeader><DialogTitle>Add Member</DialogTitle></DialogHeader>
          <form onSubmit={(e) => { e.preventDefault(); toast.success("Member created successfully!"); setOpenAdd(false); }}>
            <div className="grid grid-cols-1 sm:grid-cols-2 gap-4 py-4">
              <div className="space-y-2"><Label htmlFor="name">Full Name</Label><Input id="name" placeholder="Enter full name" /></div>
              <div className="space-y-2"><Label htmlFor="email">Email</Label><Input id="email" type="email" placeholder="Enter email address" /></div>
              <div className="space-y-2"><Label htmlFor="phone">Phone</Label><Input id="phone" placeholder="Enter phone number" /></div>
              <div className="space-y-2"><Label htmlFor="role">Role</Label>
                <select id="role" className="w-full px-3 py-2.5 rounded-lg border border-border bg-background text-sm focus:outline-none focus:ring-2 focus:ring-accent/30">
                  <option value="Pharmacist">Pharmacist</option><option value="Cashier">Cashier</option><option value="Inventory Clerk">Inventory Clerk</option><option value="Manager">Manager</option>
                </select>
              </div>
              <div className="space-y-2 sm:col-span-2"><Label htmlFor="department">Department</Label>
                <select id="department" className="w-full px-3 py-2.5 rounded-lg border border-border bg-background text-sm focus:outline-none focus:ring-2 focus:ring-accent/30">
                  <option value="Pharmacy">Pharmacy</option><option value="Sales">Sales</option><option value="Inventory">Inventory</option><option value="Management">Management</option>
                </select>
              </div>
            </div>
            <DialogFooter><Button type="button" variant="outline" onClick={() => setOpenAdd(false)}>Cancel</Button><Button type="submit">Save</Button></DialogFooter>
          </form>
        </DialogContent>
      </Dialog>
    </div>
  );
}
