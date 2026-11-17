"use client";

import { useState } from "react";
import { Button } from "@/components/ui/button";
import { cn } from "@/lib/utils";
import { Plus, Search, Download, Printer, Eye, Edit, Trash2, Copy, Check } from "lucide-react";
import ActionMenu from "@/components/ui/action-menu";
import { Dialog, DialogContent, DialogHeader, DialogTitle, DialogFooter } from "@/components/ui/dialog";
import { Input } from "@/components/ui/input";
import { Label } from "@/components/ui/label";
import { Textarea } from "@/components/ui/textarea";
import { toast } from "sonner";

interface BarcodeItem {
  id: string;
  medicineName: string;
  barcode: string;
  sku: string;
  format: string;
  category: string;
  price: number;
}

const demoBarcodes: BarcodeItem[] = [
  { id: "1", medicineName: "Amoxicillin 500mg", barcode: "8901234567890", sku: "MED-001", format: "EAN-13", category: "Antibiotics", price: 12.99 },
  { id: "2", medicineName: "Paracetamol 500mg", barcode: "8901234567891", sku: "MED-002", format: "EAN-13", category: "Analgesics", price: 5.99 },
  { id: "3", medicineName: "Omeprazole 20mg", barcode: "8901234567892", sku: "MED-003", format: "EAN-13", category: "Gastrointestinal", price: 18.50 },
  { id: "4", medicineName: "Metformin 500mg", barcode: "8901234567893", sku: "MED-004", format: "CODE-128", category: "Diabetes", price: 15.99 },
  { id: "5", medicineName: "Amlodipine 5mg", barcode: "8901234567894", sku: "MED-005", format: "EAN-13", category: "Cardiovascular", price: 19.99 },
  { id: "6", medicineName: "Cetirizine 10mg", barcode: "8901234567895", sku: "MED-006", format: "CODE-128", category: "Antihistamines", price: 7.99 },
  { id: "7", medicineName: "Salbutamol Inhaler", barcode: "8901234567896", sku: "MED-007", format: "EAN-13", category: "Respiratory", price: 38.99 },
  { id: "8", medicineName: "Vitamin D3 1000IU", barcode: "8901234567897", sku: "MED-008", format: "CODE-128", category: "Vitamins", price: 9.99 },
  { id: "9", medicineName: "Ibuprofen 400mg", barcode: "8901234567898", sku: "MED-009", format: "EAN-13", category: "Analgesics", price: 6.99 },
  { id: "10", medicineName: "Losartan 50mg", barcode: "8901234567899", sku: "MED-010", format: "CODE-128", category: "Cardiovascular", price: 17.50 },
];

export default function BarcodesPage() {
  const [search, setSearch] = useState("");
  const [copiedId, setCopiedId] = useState<string | null>(null);
  const [openMenu, setOpenMenu] = useState<string | null>(null);
  const [viewItem, setViewItem] = useState<BarcodeItem | null>(null);
  const [editItem, setEditItem] = useState<BarcodeItem | null>(null);
  const [deleteItem, setDeleteItem] = useState<BarcodeItem | null>(null);

  const filtered = demoBarcodes.filter((b) =>
    b.medicineName.toLowerCase().includes(search.toLowerCase()) || b.barcode.includes(search) || b.sku.toLowerCase().includes(search.toLowerCase())
  );

  const handleCopyBarcode = (barcode: string, id: string) => {
    navigator.clipboard.writeText(barcode);
    setCopiedId(id);
    setTimeout(() => setCopiedId(null), 2000);
  };

  return (
    <div className="space-y-6">
      <div className="flex flex-col sm:flex-row sm:items-center sm:justify-between gap-4">
        <div>
          <h1 className="text-2xl font-bold text-foreground">Barcode Management</h1>
          <p className="text-muted-foreground mt-1">Generate, print, and manage medicine barcodes ({filtered.length} barcodes)</p>
        </div>
        <div className="flex gap-2">
          <Button variant="outline"><Download className="h-4 w-4 mr-2" /> Export All</Button>
          <Button variant="outline"><Printer className="h-4 w-4 mr-2" /> Print Selected</Button>
          <Button><Plus className="h-4 w-4 mr-2" /> Generate Barcode</Button>
        </div>
      </div>

      <div className="bg-card rounded-xl border border-border p-4">
        <div className="relative">
          <Search className="absolute left-3 top-1/2 -translate-y-1/2 h-4 w-4 text-muted-foreground" />
          <input type="text" placeholder="Search by name, barcode, or SKU..." value={search} onChange={(e) => setSearch(e.target.value)} className="w-full pl-9 pr-4 py-2.5 rounded-lg border border-border bg-background text-sm focus:outline-none focus:ring-2 focus:ring-accent/30 focus:border-accent transition-all" />
        </div>
      </div>

      <div className="grid grid-cols-1 sm:grid-cols-2 lg:grid-cols-3 gap-4">
        {filtered.map((item) => (
          <div key={item.id} className="bg-card rounded-xl border border-border p-5 hover:shadow-sm transition-shadow">
            <div className="flex items-start justify-between mb-4">
              <div className="flex-1 min-w-0">
                <h3 className="font-semibold text-foreground truncate">{item.medicineName}</h3>
                <p className="text-xs text-muted-foreground mt-0.5">{item.sku} &middot; {item.category}</p>
              </div>
              <div className="relative">
                <ActionMenu activeMenu={openMenu} menuId={item.id} setActiveMenu={setOpenMenu} items={[
                  { label: "View", icon: Eye, onClick: () => setViewItem(item) },
                  { label: "Edit", icon: Edit, onClick: () => setEditItem(item) },
                  { label: "Delete", icon: Trash2, onClick: () => setDeleteItem(item), destructive: true },
                ]} />
              </div>
            </div>

            <div className="bg-white rounded-lg border border-border p-4 mb-4 flex items-center justify-center">
              <div className="flex flex-col items-center gap-2">
                <div className="flex gap-[1px]">
                  {item.barcode.split("").map((_, i) => (
                    <div key={i} className={cn("bg-gray-900", i % 3 === 0 ? "w-[2px]" : "w-[1px]", "h-10")} />
                  ))}
                </div>
                <span className="text-xs font-mono text-gray-700 tracking-wider">{item.barcode}</span>
              </div>
            </div>

            <div className="flex items-center justify-between">
              <span className="text-xs font-medium text-muted-foreground">{item.format}</span>
              <div className="flex items-center gap-1">
                <button onClick={() => handleCopyBarcode(item.barcode, item.id)} className="p-1.5 rounded-lg hover:bg-muted transition-colors" title="Copy barcode">
                  {copiedId === item.id ? <Check className="h-3.5 w-3.5 text-success" /> : <Copy className="h-3.5 w-3.5 text-muted-foreground" />}
                </button>
                <button className="p-1.5 rounded-lg hover:bg-muted transition-colors" title="Print barcode"><Printer className="h-3.5 w-3.5 text-muted-foreground" /></button>
                <button onClick={() => setEditItem(item)} className="p-1.5 rounded-lg hover:bg-muted transition-colors" title="Edit"><Edit className="h-3.5 w-3.5 text-muted-foreground" /></button>
                <button onClick={() => setDeleteItem(item)} className="p-1.5 rounded-lg hover:bg-muted transition-colors text-destructive" title="Delete"><Trash2 className="h-3.5 w-3.5" /></button>
              </div>
            </div>
          </div>
        ))}
      </div>

      {/* View Dialog */}
      <Dialog open={!!viewItem} onOpenChange={() => setViewItem(null)}>
        <DialogContent>
          <DialogHeader><DialogTitle>Barcode Details</DialogTitle></DialogHeader>
          {viewItem && (
            <div className="space-y-4">
              <div className="grid grid-cols-2 gap-4">
                <div><p className="text-xs text-muted-foreground">Medicine</p><p className="text-sm font-semibold">{viewItem.medicineName}</p></div>
                <div><p className="text-xs text-muted-foreground">SKU</p><p className="text-sm font-mono">{viewItem.sku}</p></div>
                <div><p className="text-xs text-muted-foreground">Barcode</p><p className="text-sm font-mono">{viewItem.barcode}</p></div>
                <div><p className="text-xs text-muted-foreground">Format</p><p className="text-sm font-medium">{viewItem.format}</p></div>
                <div><p className="text-xs text-muted-foreground">Category</p><p className="text-sm font-medium">{viewItem.category}</p></div>
                <div><p className="text-xs text-muted-foreground">Price</p><p className="text-sm font-semibold">${viewItem.price.toFixed(2)}</p></div>
              </div>
              <DialogFooter><Button variant="outline" onClick={() => setViewItem(null)}>Close</Button></DialogFooter>
            </div>
          )}
        </DialogContent>
      </Dialog>

      {/* Edit Dialog */}
      <Dialog open={!!editItem} onOpenChange={() => setEditItem(null)}>
        <DialogContent>
          <DialogHeader><DialogTitle>Edit Barcode</DialogTitle></DialogHeader>
          {editItem && (
            <form onSubmit={(e) => { e.preventDefault(); toast.success("Barcode updated!"); setEditItem(null); }}>
              <div className="space-y-4 py-4">
                <div><Label>Medicine Name</Label><Input defaultValue={editItem.medicineName} required /></div>
                <div><Label>Barcode</Label><Input defaultValue={editItem.barcode} required /></div>
                <div><Label>Price</Label><Input type="number" step="0.01" defaultValue={editItem.price} required /></div>
              </div>
              <DialogFooter><Button type="button" variant="outline" onClick={() => setEditItem(null)}>Cancel</Button><Button type="submit">Update</Button></DialogFooter>
            </form>
          )}
        </DialogContent>
      </Dialog>

      {/* Delete Dialog */}
      <Dialog open={!!deleteItem} onOpenChange={() => setDeleteItem(null)}>
        <DialogContent>
          <DialogHeader><DialogTitle>Delete Barcode</DialogTitle></DialogHeader>
          {deleteItem && (
            <div className="space-y-4">
              <p className="text-sm text-muted-foreground">Are you sure you want to delete the barcode for <span className="font-semibold text-foreground">{deleteItem.medicineName}</span>?</p>
              <DialogFooter><Button variant="outline" onClick={() => setDeleteItem(null)}>Cancel</Button><Button variant="destructive" onClick={() => { toast.success("Barcode deleted!"); setDeleteItem(null); }}>Delete</Button></DialogFooter>
            </div>
          )}
        </DialogContent>
      </Dialog>
    </div>
  );
}
