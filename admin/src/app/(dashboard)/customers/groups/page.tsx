"use client";

import { useState } from "react";
import { cn, formatCurrency } from "@/lib/utils";
import { Button } from "@/components/ui/button";
import { Dialog, DialogContent, DialogHeader, DialogTitle, DialogFooter } from "@/components/ui/dialog";
import { Input } from "@/components/ui/input";
import { Label } from "@/components/ui/label";
import { Textarea } from "@/components/ui/textarea";
import { Plus, Search, Edit, Trash2, Users, Percent, DollarSign } from "lucide-react";
import { toast } from "sonner";
import ActionMenu from "@/components/ui/action-menu";

interface CustomerGroup {
  id: string;
  name: string;
  description: string;
  memberCount: number;
  discountPercent: number;
  totalSpent: number;
  color: string;
}

const demoGroups: CustomerGroup[] = [
  { id: "1", name: "Regular", description: "Standard customers with no special discounts", memberCount: 156, discountPercent: 0, totalSpent: 45200.00, color: "bg-primary/10 text-primary" },
  { id: "2", name: "Premium", description: "High-value customers with exclusive benefits", memberCount: 42, discountPercent: 10, totalSpent: 128500.00, color: "bg-accent/20 text-accent-foreground" },
  { id: "3", name: "Senior Citizen", description: "Customers aged 60 and above with special discounts", memberCount: 67, discountPercent: 15, totalSpent: 34800.00, color: "bg-info/10 text-info" },
  { id: "4", name: "Corporate", description: "Business accounts and corporate wellness programs", memberCount: 23, discountPercent: 12, totalSpent: 89400.00, color: "bg-success/10 text-success" },
  { id: "5", name: "Wholesale", description: "Bulk purchase customers with volume pricing", memberCount: 15, discountPercent: 20, totalSpent: 234600.00, color: "bg-warning/10 text-warning" },
  { id: "6", name: "Insurance", description: "Customers with insurance coverage partnerships", memberCount: 89, discountPercent: 5, totalSpent: 67300.00, color: "bg-destructive/10 text-destructive" },
];

export default function CustomerGroupsPage() {
  const [search, setSearch] = useState("");
  const [openMenu, setOpenMenu] = useState<string | null>(null);
  const [openAdd, setOpenAdd] = useState(false);
  const [editItem, setEditItem] = useState<CustomerGroup | null>(null);
  const [deleteItem, setDeleteItem] = useState<CustomerGroup | null>(null);

  const filtered = demoGroups.filter((g) => g.name.toLowerCase().includes(search.toLowerCase()) || g.description.toLowerCase().includes(search.toLowerCase()));
  const totalMembers = filtered.reduce((sum, g) => sum + g.memberCount, 0);

  return (
    <div className="space-y-6">
      <div className="flex flex-col sm:flex-row sm:items-center sm:justify-between gap-4">
        <div>
          <h1 className="text-2xl font-bold text-foreground">Customer Groups</h1>
          <p className="text-muted-foreground mt-1">Organize customers into groups with special benefits ({filtered.length} groups)</p>
        </div>
        <Button onClick={() => setOpenAdd(true)}><Plus className="h-4 w-4 mr-2" /> Add Group</Button>
      </div>

      <div className="grid grid-cols-1 sm:grid-cols-3 gap-4">
        <div className="bg-card rounded-xl border border-border p-4"><p className="text-xs font-medium text-muted-foreground">Total Groups</p><p className="text-2xl font-bold text-foreground mt-1">{filtered.length}</p></div>
        <div className="bg-card rounded-xl border border-border p-4"><p className="text-xs font-medium text-muted-foreground">Total Members</p><p className="text-2xl font-bold text-foreground mt-1">{totalMembers}</p></div>
        <div className="bg-card rounded-xl border border-border p-4"><p className="text-xs font-medium text-muted-foreground">Avg. Discount</p><p className="text-2xl font-bold text-foreground mt-1">{filtered.length > 0 ? Math.round(filtered.reduce((sum, g) => sum + g.discountPercent, 0) / filtered.length) : 0}%</p></div>
      </div>

      <div className="bg-card rounded-xl border border-border p-4">
        <div className="relative">
          <Search className="absolute left-3 top-1/2 -translate-y-1/2 h-4 w-4 text-muted-foreground" />
          <input type="text" placeholder="Search groups..." value={search} onChange={(e) => setSearch(e.target.value)} className="w-full pl-9 pr-4 py-2.5 rounded-lg border border-border bg-background text-sm focus:outline-none focus:ring-2 focus:ring-accent/30 focus:border-accent transition-all" />
        </div>
      </div>

      <div className="grid grid-cols-1 sm:grid-cols-2 lg:grid-cols-3 gap-4">
        {filtered.map((group) => (
          <div key={group.id} className="bg-card rounded-xl border border-border p-5 hover:shadow-sm transition-shadow">
            <div className="flex items-start justify-between mb-4">
              <div className="flex items-center gap-3">
                <div className={cn("w-11 h-11 rounded-xl flex items-center justify-center", group.color)}><Users className="h-5 w-5" /></div>
                <div><h3 className="font-semibold text-foreground">{group.name}</h3><p className="text-xs text-muted-foreground">{group.memberCount} members</p></div>
              </div>
              <div className="relative">
                <ActionMenu activeMenu={openMenu} menuId={group.id} setActiveMenu={setOpenMenu} items={[
                  { label: "Edit", icon: Edit, onClick: () => setEditItem(group) },
                  { label: "Delete", icon: Trash2, onClick: () => setDeleteItem(group), destructive: true },
                ]} />
              </div>
            </div>
            <p className="text-sm text-muted-foreground mb-4">{group.description}</p>
            <div className="space-y-2 pt-3 border-t border-border">
              <div className="flex items-center justify-between"><div className="flex items-center gap-1.5 text-xs text-muted-foreground"><Percent className="h-3 w-3" />Discount</div><span className="text-sm font-semibold text-foreground">{group.discountPercent}%</span></div>
              <div className="flex items-center justify-between"><div className="flex items-center gap-1.5 text-xs text-muted-foreground"><DollarSign className="h-3 w-3" />Total Spent</div><span className="text-sm font-semibold text-foreground">{formatCurrency(group.totalSpent)}</span></div>
            </div>
          </div>
        ))}
      </div>

      {/* Edit Dialog */}
      <Dialog open={!!editItem} onOpenChange={() => setEditItem(null)}>
        <DialogContent>
          <DialogHeader><DialogTitle>Edit Group</DialogTitle></DialogHeader>
          {editItem && (
            <form onSubmit={(e) => { e.preventDefault(); toast.success("Group updated!"); setEditItem(null); }}>
              <div className="space-y-4 py-4">
                <div className="space-y-2"><Label>Group Name</Label><Input defaultValue={editItem.name} required /></div>
                <div className="space-y-2"><Label>Description</Label><Textarea defaultValue={editItem.description} rows={3} required /></div>
                <div className="space-y-2"><Label>Discount %</Label><Input type="number" min="0" max="100" defaultValue={editItem.discountPercent} required /></div>
              </div>
              <DialogFooter><Button type="button" variant="outline" onClick={() => setEditItem(null)}>Cancel</Button><Button type="submit">Update</Button></DialogFooter>
            </form>
          )}
        </DialogContent>
      </Dialog>

      {/* Delete Dialog */}
      <Dialog open={!!deleteItem} onOpenChange={() => setDeleteItem(null)}>
        <DialogContent>
          <DialogHeader><DialogTitle>Delete Group</DialogTitle></DialogHeader>
          {deleteItem && (
            <div className="space-y-4">
              <p className="text-sm text-muted-foreground">Are you sure you want to delete <span className="font-semibold text-foreground">{deleteItem.name}</span>? {deleteItem.memberCount > 0 && `${deleteItem.memberCount} members will need to be reassigned.`}</p>
              <DialogFooter><Button variant="outline" onClick={() => setDeleteItem(null)}>Cancel</Button><Button variant="destructive" onClick={() => { toast.success("Group deleted!"); setDeleteItem(null); }}>Delete</Button></DialogFooter>
            </div>
          )}
        </DialogContent>
      </Dialog>

      {/* Add Dialog */}
      <Dialog open={openAdd} onOpenChange={setOpenAdd}>
        <DialogContent className="sm:max-w-[500px]">
          <DialogHeader><DialogTitle>Add Group</DialogTitle></DialogHeader>
          <form onSubmit={(e) => { e.preventDefault(); toast.success("Group created successfully!"); setOpenAdd(false); }}>
            <div className="space-y-4 py-4">
              <div className="space-y-2"><Label htmlFor="groupName">Group Name</Label><Input id="groupName" placeholder="Enter group name" /></div>
              <div className="space-y-2"><Label htmlFor="description">Description</Label><Textarea id="description" placeholder="Describe this customer group" /></div>
              <div className="space-y-2"><Label htmlFor="discount">Discount %</Label><Input id="discount" type="number" min="0" max="100" placeholder="Enter discount percentage" /></div>
            </div>
            <DialogFooter><Button type="button" variant="outline" onClick={() => setOpenAdd(false)}>Cancel</Button><Button type="submit">Save</Button></DialogFooter>
          </form>
        </DialogContent>
      </Dialog>
    </div>
  );
}
