"use client";

import { useState } from "react";
import { Button } from "@/components/ui/button";
import { Save, Plus, Trash2, Edit } from "lucide-react";
import { Dialog, DialogContent, DialogHeader, DialogTitle, DialogFooter } from "@/components/ui/dialog";
import { Input } from "@/components/ui/input";
import { Label } from "@/components/ui/label";
import { toast } from "sonner";

interface TaxRule {
  id: string;
  name: string;
  rate: number;
  type: string;
  enabled: boolean;
}

export default function TaxSettingsPage() {
  const [rules, setRules] = useState<TaxRule[]>([
    { id: "1", name: "Standard Sales Tax", rate: 10, type: "sales", enabled: true },
    { id: "2", name: "Reduced Tax (Essentials)", rate: 5, type: "sales", enabled: true },
    { id: "3", name: "Tax Exempt", rate: 0, type: "exempt", enabled: true },
    { id: "4", name: "Purchase Tax", rate: 10, type: "purchase", enabled: true },
  ]);
  const [taxName, setTaxName] = useState("Standard Sales Tax");
  const [taxRate, setTaxRate] = useState("10");
  const [taxIncluded, setTaxIncluded] = useState(false);
  const [taxId, setTaxId] = useState("12-3456789");
  const [openAdd, setOpenAdd] = useState(false);

  const handleSubmit = (e: React.FormEvent<HTMLFormElement>) => {
    e.preventDefault();
    const formData = new FormData(e.currentTarget);
    const newRule: TaxRule = {
      id: String(Date.now()),
      name: formData.get("name") as string,
      rate: Number(formData.get("rate")),
      type: formData.get("type") as string,
      enabled: (e.currentTarget.elements.namedItem("enabled") as HTMLInputElement).checked,
    };
    setRules([...rules, newRule]);
    toast.success("Tax rule added successfully!");
    setOpenAdd(false);
  };

  return (
    <div className="space-y-6">
      <div className="flex flex-col sm:flex-row sm:items-center sm:justify-between gap-4">
        <div>
          <h1 className="text-2xl font-bold text-foreground">Tax Settings</h1>
          <p className="text-muted-foreground mt-1">Configure tax rates and rules for your pharmacy</p>
        </div>
        <Button><Save className="h-4 w-4 mr-2" /> Save Changes</Button>
      </div>

      <div className="bg-card rounded-xl border border-border p-6 space-y-6">
        <h2 className="font-semibold text-foreground text-lg">Default Tax Configuration</h2>
        <div className="grid grid-cols-1 sm:grid-cols-2 gap-4">
          <div>
            <label className="text-sm font-medium text-foreground mb-1.5 block">Tax ID / VAT Number</label>
            <input type="text" value={taxId} onChange={(e) => setTaxId(e.target.value)} className="w-full px-3 py-2.5 rounded-lg border border-border bg-background text-sm focus:outline-none focus:ring-2 focus:ring-accent/30" />
          </div>
          <div>
            <label className="text-sm font-medium text-foreground mb-1.5 block">Default Tax Name</label>
            <input type="text" value={taxName} onChange={(e) => setTaxName(e.target.value)} className="w-full px-3 py-2.5 rounded-lg border border-border bg-background text-sm focus:outline-none focus:ring-2 focus:ring-accent/30" />
          </div>
          <div>
            <label className="text-sm font-medium text-foreground mb-1.5 block">Default Tax Rate (%)</label>
            <input type="number" value={taxRate} onChange={(e) => setTaxRate(e.target.value)} className="w-full px-3 py-2.5 rounded-lg border border-border bg-background text-sm focus:outline-none focus:ring-2 focus:ring-accent/30" />
          </div>
          <div className="flex items-end">
            <label className="flex items-center gap-3 cursor-pointer p-2.5 rounded-lg hover:bg-muted/30 transition-colors">
              <div className="relative">
                <input type="checkbox" checked={taxIncluded} onChange={(e) => setTaxIncluded(e.target.checked)} className="sr-only" />
                <div className={`w-11 h-6 rounded-full transition-colors ${taxIncluded ? "bg-primary" : "bg-border"}`} />
                <div className={`absolute left-0.5 top-0.5 w-5 h-5 rounded-full bg-white transition-transform ${taxIncluded ? "translate-x-5" : ""}`} />
              </div>
              <span className="text-sm text-foreground">Tax included in product prices</span>
            </label>
          </div>
        </div>
      </div>

      <div className="bg-card rounded-xl border border-border overflow-hidden">
        <div className="flex items-center justify-between px-5 py-4 border-b border-border">
          <h2 className="font-semibold text-foreground">Tax Rules</h2>
          <Button size="sm" onClick={() => setOpenAdd(true)}><Plus className="h-4 w-4 mr-1" /> Add Rule</Button>
        </div>
        <div className="overflow-x-auto">
        <table className="w-full">
          <thead>
            <tr className="border-b border-border">
              <th className="text-left text-xs font-medium text-muted-foreground uppercase px-5 py-3">Name</th>
              <th className="text-center text-xs font-medium text-muted-foreground uppercase px-5 py-3">Rate</th>
              <th className="text-center text-xs font-medium text-muted-foreground uppercase px-5 py-3">Type</th>
              <th className="text-center text-xs font-medium text-muted-foreground uppercase px-5 py-3">Status</th>
              <th className="text-right text-xs font-medium text-muted-foreground uppercase px-5 py-3">Actions</th>
            </tr>
          </thead>
          <tbody className="divide-y divide-border">
            {rules.map((rule) => (
              <tr key={rule.id} className="hover:bg-muted/30">
                <td className="px-5 py-3 text-sm font-medium text-foreground">{rule.name}</td>
                <td className="px-5 py-3 text-center text-sm text-foreground">{rule.rate}%</td>
                <td className="px-5 py-3 text-center"><span className="inline-flex items-center px-2.5 py-0.5 rounded-full text-xs font-medium bg-muted text-muted-foreground capitalize">{rule.type}</span></td>
                <td className="px-5 py-3 text-center">
                  <span className={`inline-flex items-center px-2.5 py-0.5 rounded-full text-xs font-medium border ${rule.enabled ? "bg-success/10 text-success border-success/20" : "bg-muted text-muted-foreground border-border"}`}>{rule.enabled ? "Active" : "Inactive"}</span>
                </td>
                <td className="px-5 py-3 text-right">
                  <button className="p-1 rounded-lg hover:bg-muted"><Edit className="h-4 w-4 text-muted-foreground" /></button>
                  <button className="p-1 rounded-lg hover:bg-muted text-destructive"><Trash2 className="h-4 w-4" /></button>
                </td>
              </tr>
            ))}
          </tbody>
        </table>
        </div>
      </div>

      <Dialog open={openAdd} onOpenChange={setOpenAdd}>
        <DialogContent className="max-w-lg">
          <DialogHeader>
            <DialogTitle>Add Tax Rule</DialogTitle>
          </DialogHeader>
          <form onSubmit={handleSubmit} className="space-y-4">
            <div className="space-y-1.5">
              <Label>Rule Name</Label>
              <Input name="name" required placeholder="Enter rule name" />
            </div>
            <div className="space-y-1.5">
              <Label>Rate %</Label>
              <Input name="rate" type="number" step="0.01" required placeholder="0" />
            </div>
            <div className="space-y-1.5">
              <Label>Type</Label>
              <select name="type" className="w-full px-3 py-2.5 rounded-lg border border-border bg-background text-sm focus:outline-none focus:ring-2 focus:ring-accent/30">
                <option value="sales">Sales</option>
                <option value="purchase">Purchase</option>
                <option value="exempt">Exempt</option>
              </select>
            </div>
            <div className="flex items-center gap-3">
              <input type="checkbox" name="enabled" id="rule-enabled" defaultChecked className="w-4 h-4 rounded border-border text-primary focus:ring-primary/30" />
              <Label htmlFor="rule-enabled">Enabled</Label>
            </div>
            <DialogFooter>
              <Button type="button" variant="outline" onClick={() => setOpenAdd(false)}>Cancel</Button>
              <Button type="submit">Add Rule</Button>
            </DialogFooter>
          </form>
        </DialogContent>
      </Dialog>
    </div>
  );
}
