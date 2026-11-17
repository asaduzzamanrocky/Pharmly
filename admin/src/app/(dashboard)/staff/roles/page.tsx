"use client";

import { useState } from "react";
import { cn } from "@/lib/utils";
import { Button } from "@/components/ui/button";
import { Dialog, DialogContent, DialogHeader, DialogTitle, DialogFooter } from "@/components/ui/dialog";
import { Input } from "@/components/ui/input";
import { Label } from "@/components/ui/label";
import { Textarea } from "@/components/ui/textarea";
import { Plus, Search, Edit, Trash2, Shield, Users, Eye } from "lucide-react";
import { toast } from "sonner";
import ActionMenu from "@/components/ui/action-menu";

interface Role {
  id: string;
  name: string;
  description: string;
  memberCount: number;
  permissions: string[];
  color: string;
}

const demoRoles: Role[] = [
  { id: "1", name: "Administrator", description: "Full system access with all permissions", memberCount: 1, permissions: ["all"], color: "bg-destructive/10 text-destructive" },
  { id: "2", name: "Pharmacist", description: "Manage prescriptions, inventory, and sales", memberCount: 3, permissions: ["inventory", "sales", "prescriptions", "customers", "reports"], color: "bg-success/10 text-success" },
  { id: "3", name: "Cashier", description: "Process sales and handle payments", memberCount: 2, permissions: ["sales", "customers", "pos"], color: "bg-info/10 text-info" },
  { id: "4", name: "Inventory Clerk", description: "Manage stock, transfers, and adjustments", memberCount: 1, permissions: ["inventory", "transfers", "adjustments", "barcodes"], color: "bg-warning/10 text-warning" },
  { id: "5", name: "Manager", description: "Supervise operations and view reports", memberCount: 1, permissions: ["reports", "staff", "settings", "inventory", "sales"], color: "bg-primary/10 text-primary" },
];

export default function RolesPage() {
  const [search, setSearch] = useState("");
  const [openMenu, setOpenMenu] = useState<string | null>(null);
  const [openAdd, setOpenAdd] = useState(false);
  const [viewItem, setViewItem] = useState<Role | null>(null);
  const [editItem, setEditItem] = useState<Role | null>(null);
  const [deleteItem, setDeleteItem] = useState<Role | null>(null);

  const filtered = demoRoles.filter((r) =>
    r.name.toLowerCase().includes(search.toLowerCase()) || r.description.toLowerCase().includes(search.toLowerCase())
  );

  return (
    <div className="space-y-6">
      <div className="flex flex-col sm:flex-row sm:items-center sm:justify-between gap-4">
        <div>
          <h1 className="text-2xl font-bold text-foreground">Roles &amp; Permissions</h1>
          <p className="text-muted-foreground mt-1">Manage user roles and access levels ({filtered.length} roles)</p>
        </div>
        <Button onClick={() => setOpenAdd(true)}><Plus className="h-4 w-4 mr-2" /> Add Role</Button>
      </div>

      <div className="bg-card rounded-xl border border-border p-4">
        <div className="relative">
          <Search className="absolute left-3 top-1/2 -translate-y-1/2 h-4 w-4 text-muted-foreground" />
          <input type="text" placeholder="Search roles..." value={search} onChange={(e) => setSearch(e.target.value)} className="w-full pl-9 pr-4 py-2.5 rounded-lg border border-border bg-background text-sm focus:outline-none focus:ring-2 focus:ring-accent/30 focus:border-accent transition-all" />
        </div>
      </div>

      <div className="grid grid-cols-1 sm:grid-cols-2 lg:grid-cols-3 gap-4">
        {filtered.map((role) => (
          <div key={role.id} className="bg-card rounded-xl border border-border p-5 hover:shadow-sm transition-shadow">
            <div className="flex items-start justify-between mb-4">
              <div className="flex items-center gap-3">
                <div className={cn("w-11 h-11 rounded-xl flex items-center justify-center", role.color)}><Shield className="h-5 w-5" /></div>
                <div><h3 className="font-semibold text-foreground">{role.name}</h3><div className="flex items-center gap-1 mt-0.5"><Users className="h-3 w-3 text-muted-foreground" /><span className="text-xs text-muted-foreground">{role.memberCount} member{role.memberCount !== 1 ? "s" : ""}</span></div></div>
              </div>
              <div className="relative">
                <ActionMenu activeMenu={openMenu} menuId={role.id} setActiveMenu={setOpenMenu} items={[
                  { label: "View", icon: Eye, onClick: () => setViewItem(role) },
                  { label: "Edit", icon: Edit, onClick: () => setEditItem(role) },
                  ...(role.name !== "Administrator" ? [{ label: "Delete", icon: Trash2, onClick: () => setDeleteItem(role), destructive: true }] : []),
                ]} />
              </div>
            </div>
            <p className="text-sm text-muted-foreground mb-4">{role.description}</p>
            <div className="flex flex-wrap gap-1.5">
              {role.permissions.map((p) => (
                <span key={p} className="inline-flex items-center px-2 py-0.5 rounded text-xs font-medium bg-muted text-muted-foreground capitalize">{p === "all" ? "All Access" : p}</span>
              ))}
            </div>
          </div>
        ))}
      </div>

      {/* View Dialog */}
      <Dialog open={!!viewItem} onOpenChange={() => setViewItem(null)}>
        <DialogContent>
          <DialogHeader><DialogTitle>Role Details</DialogTitle></DialogHeader>
          {viewItem && (
            <div className="space-y-4">
              <div className="flex items-center gap-3">
                <div className={cn("w-12 h-12 rounded-xl flex items-center justify-center", viewItem.color)}><Shield className="h-6 w-6" /></div>
                <div><p className="text-lg font-semibold">{viewItem.name}</p><p className="text-sm text-muted-foreground">{viewItem.memberCount} member{viewItem.memberCount !== 1 ? "s" : ""}</p></div>
              </div>
              <div><p className="text-xs text-muted-foreground mb-1">Description</p><p className="text-sm">{viewItem.description}</p></div>
              <div><p className="text-xs text-muted-foreground mb-2">Permissions</p><div className="flex flex-wrap gap-1.5">{viewItem.permissions.map((p) => (<span key={p} className="inline-flex items-center px-2.5 py-0.5 rounded text-xs font-medium bg-primary/10 text-primary capitalize">{p === "all" ? "All Access" : p}</span>))}</div></div>
              <DialogFooter><Button variant="outline" onClick={() => setViewItem(null)}>Close</Button></DialogFooter>
            </div>
          )}
        </DialogContent>
      </Dialog>

      {/* Edit Dialog */}
      <Dialog open={!!editItem} onOpenChange={() => setEditItem(null)}>
        <DialogContent>
          <DialogHeader><DialogTitle>Edit Role</DialogTitle></DialogHeader>
          {editItem && (
            <form onSubmit={(e) => { e.preventDefault(); toast.success("Role updated!"); setEditItem(null); }}>
              <div className="space-y-4 py-4">
                <div className="space-y-2"><Label>Role Name</Label><Input defaultValue={editItem.name} required /></div>
                <div className="space-y-2"><Label>Description</Label><Textarea defaultValue={editItem.description} rows={3} required /></div>
              </div>
              <DialogFooter><Button type="button" variant="outline" onClick={() => setEditItem(null)}>Cancel</Button><Button type="submit">Update</Button></DialogFooter>
            </form>
          )}
        </DialogContent>
      </Dialog>

      {/* Delete Dialog */}
      <Dialog open={!!deleteItem} onOpenChange={() => setDeleteItem(null)}>
        <DialogContent>
          <DialogHeader><DialogTitle>Delete Role</DialogTitle></DialogHeader>
          {deleteItem && (
            <div className="space-y-4">
              <p className="text-sm text-muted-foreground">Are you sure you want to delete <span className="font-semibold text-foreground">{deleteItem.name}</span>? {deleteItem.memberCount > 0 && `${deleteItem.memberCount} member(s) will need to be reassigned.`}</p>
              <DialogFooter><Button variant="outline" onClick={() => setDeleteItem(null)}>Cancel</Button><Button variant="destructive" onClick={() => { toast.success("Role deleted!"); setDeleteItem(null); }}>Delete</Button></DialogFooter>
            </div>
          )}
        </DialogContent>
      </Dialog>

      {/* Add Dialog */}
      <Dialog open={openAdd} onOpenChange={setOpenAdd}>
        <DialogContent className="sm:max-w-[500px]">
          <DialogHeader><DialogTitle>Add Role</DialogTitle></DialogHeader>
          <form onSubmit={(e) => { e.preventDefault(); toast.success("Role created successfully!"); setOpenAdd(false); }}>
            <div className="space-y-4 py-4">
              <div className="space-y-2"><Label htmlFor="roleName">Role Name</Label><Input id="roleName" placeholder="Enter role name" /></div>
              <div className="space-y-2"><Label htmlFor="description">Description</Label><Textarea id="description" placeholder="Describe this role's responsibilities" /></div>
            </div>
            <DialogFooter><Button type="button" variant="outline" onClick={() => setOpenAdd(false)}>Cancel</Button><Button type="submit">Save</Button></DialogFooter>
          </form>
        </DialogContent>
      </Dialog>
    </div>
  );
}
