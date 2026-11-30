"use client";

import { getBusinessSettings } from "@/lib/settings";
import { useEffect, useState } from "react";
import { Edit, Eye, Globe, Loader2, Pill, Plus, SlidersHorizontal, Trash2 } from "lucide-react";
import { toast } from "sonner";
import { Button } from "@/components/ui/button";
import { Dialog, DialogContent, DialogFooter, DialogHeader, DialogTitle } from "@/components/ui/dialog";
import { Input } from "@/components/ui/input";
import { Label } from "@/components/ui/label";
import ActionMenu from "@/components/ui/action-menu";
import BulkOnlineDialog from "@/components/inventory/BulkOnlineDialog";
import MedicinePhotoDialog from "@/components/inventory/MedicinePhotoDialog";
import CatalogueReviewBanner from "@/components/inventory/CatalogueReviewBanner";
import { FieldError, Pagination, SearchBox, TableState, selectClass, thClass } from "@/components/ui/data-table-parts";
import { useAuth } from "@/components/providers/AuthProvider";
import { api, type Brand, type Category, type Medicine, type Unit } from "@/lib/api";
import { describeError, useOptions, usePaginated } from "@/lib/useResource";
import { cn, formatCurrency } from "@/lib/utils";
import { useLang } from "@/lib/i18n";

const DOSAGE_FORMS = [
  "Tablet", "Capsule", "Syrup", "Suspension", "Injection", "Cream", "Ointment", "Gel",
  "Eye Drops", "Ear Drops", "Nasal Spray", "Inhaler", "Suppository", "Powder", "Sachet", "Drops", "Other",
];

interface MedicineForm {
  name: string;
  generic_name: string;
  brand_id: string;
  category_id: string;
  dosage_form: string;
  strength: string;
  unit_id: string;
  barcode: string;
  mrp: string;
  selling_price: string;
  tax_rate: string;
  reorder_level: string;
  units_per_strip: string;
  strips_per_box: string;
  requires_prescription: boolean;
  is_controlled: boolean;
  is_online: boolean;
  is_active: boolean;
  short_description: string;
  pack_details: string;
  storage_note: string;
}

const emptyForm: MedicineForm = {
  name: "", generic_name: "", brand_id: "", category_id: "", dosage_form: "Tablet", strength: "",
  unit_id: "", barcode: "", mrp: "", selling_price: "", tax_rate: "0", reorder_level: "10", units_per_strip: "1", strips_per_box: "1",
  requires_prescription: false, is_controlled: false, is_online: false, is_active: true,
  short_description: "", pack_details: "", storage_note: "",
};

function toForm(m: Medicine): MedicineForm {
  return {
    name: m.name,
    generic_name: m.generic_name ?? "",
    brand_id: m.brand_id ? String(m.brand_id) : "",
    category_id: m.category_id ? String(m.category_id) : "",
    dosage_form: m.dosage_form,
    strength: m.strength,
    unit_id: String(m.unit_id),
    barcode: m.barcode ?? "",
    mrp: String(m.mrp),
    selling_price: String(m.selling_price),
    tax_rate: String(m.tax_rate),
    reorder_level: String(m.reorder_level ?? 0),
    units_per_strip: String(m.units_per_strip ?? 1),
    strips_per_box: String(m.strips_per_box ?? 1),
    requires_prescription: m.requires_prescription,
    is_controlled: m.is_controlled,
    is_online: m.is_online,
    is_active: m.is_active,
    short_description: m.short_description ?? "",
    pack_details: m.pack_details ?? "",
    storage_note: m.storage_note ?? "",
  };
}

function toPayload(f: MedicineForm) {
  const id = (v: string) => (v === "" ? null : Number(v));
  return {
    name: f.name.trim(),
    generic_name: f.generic_name.trim() || null,
    brand_id: id(f.brand_id),
    category_id: id(f.category_id),
    dosage_form: f.dosage_form,
    strength: f.strength.trim(),
    unit_id: id(f.unit_id),
    barcode: f.barcode.trim() || null,
    mrp: f.mrp === "" ? 0 : Number(f.mrp),
    selling_price: f.selling_price === "" ? 0 : Number(f.selling_price),
    tax_rate: f.tax_rate === "" ? 0 : Number(f.tax_rate),
    reorder_level: f.reorder_level === "" ? 0 : Number(f.reorder_level),
    units_per_strip: f.units_per_strip === "" ? 1 : Number(f.units_per_strip),
    strips_per_box: f.strips_per_box === "" ? 1 : Number(f.strips_per_box),
    requires_prescription: f.requires_prescription,
    is_controlled: f.is_controlled,
    is_online: f.is_online,
    is_active: f.is_active,
    short_description: f.short_description.trim() || null,
    pack_details: f.pack_details.trim() || null,
    storage_note: f.storage_note.trim() || null,
  };
}

function Badge({ tone, children }: { tone: "success" | "warning" | "danger" | "muted"; children: React.ReactNode }) {
  const tones = {
    success: "bg-success/10 text-success border-success/20",
    warning: "bg-warning/10 text-warning border-warning/20",
    danger: "bg-destructive/10 text-destructive border-destructive/20",
    muted: "bg-muted text-muted-foreground border-border",
  };
  return (
    <span className={cn("inline-flex items-center px-2.5 py-0.5 rounded-full text-xs font-medium border", tones[tone])}>
      {children}
    </span>
  );
}

export default function MedicinesPage() {
  const { t } = useLang();
  const { hasRole } = useAuth();
  const canEdit = hasRole("Admin", "Manager", "Pharmacist");
  const canDelete = hasRole("Admin", "Manager");
  const isAdmin = hasRole("Admin");
  const [bulkOpen, setBulkOpen] = useState(false);

  const [showFilters, setShowFilters] = useState(false);
  const [categoryFilter, setCategoryFilter] = useState("");
  const [brandFilter, setBrandFilter] = useState("");
  const [rxFilter, setRxFilter] = useState("");

  const list = usePaginated<Medicine>("/api/medicines", 10, {
    category_id: categoryFilter,
    brand_id: brandFilter,
    requires_prescription: rxFilter,
  });
  const brands = useOptions<Brand>("/api/brands");
  const categories = useOptions<Category>("/api/categories");
  const units = useOptions<Unit>("/api/units");

  const [openMenu, setOpenMenu] = useState<string | null>(null);
  const [viewItem, setViewItem] = useState<Medicine | null>(null);
  const [photoItem, setPhotoItem] = useState<Medicine | null>(null);
  const [editing, setEditing] = useState<Medicine | "new" | null>(null);
  const [form, setForm] = useState<MedicineForm>(emptyForm);
  const [errors, setErrors] = useState<Record<string, string>>({});
  const [saving, setSaving] = useState(false);
  const [deleteItem, setDeleteItem] = useState<Medicine | null>(null);
  // Standard VAT % from Settings > Business, used as the default for a new medicine.
  const [defaultVat, setDefaultVat] = useState("0");
  const [defaultReorder, setDefaultReorder] = useState("10");
  useEffect(() => {
    const t = setTimeout(() => {
      getBusinessSettings()
        .then((s) => {
          setDefaultVat(String(Number(s.vat_rate)));
          setDefaultReorder(String(Number(s.default_reorder_level)));
        })
        .catch(() => {});
    }, 0);
    return () => clearTimeout(t);
  }, []);

  const set = <K extends keyof MedicineForm>(key: K, value: MedicineForm[K]) => setForm((f) => ({ ...f, [key]: value }));

  const openForm = (m: Medicine | "new") => {
    setEditing(m);
    setErrors({});
    setForm(m === "new" ? { ...emptyForm, tax_rate: defaultVat, reorder_level: defaultReorder, unit_id: units.options[0] ? String(units.options[0].id) : "" } : toForm(m));
  };

  const save = async (e: React.FormEvent) => {
    e.preventDefault();
    if (!editing) return;
    setSaving(true);
    setErrors({});
    try {
      if (editing === "new") await api.post("/api/medicines", toPayload(form));
      else await api.put(`/api/medicines/${editing.id}`, toPayload(form));
      toast.success(editing === "new" ? "Medicine created" : "Medicine updated");
      setEditing(null);
      await list.reload();
    } catch (err) {
      const { message, fields } = describeError(err);
      setErrors(fields);
      toast.error(message);
    } finally {
      setSaving(false);
    }
  };

  const remove = async () => {
    if (!deleteItem) return;
    setSaving(true);
    try {
      await api.delete(`/api/medicines/${deleteItem.id}`);
      toast.success("Medicine deleted");
      setDeleteItem(null);
      await list.reload();
    } catch (err) {
      toast.error(describeError(err).message);
    } finally {
      setSaving(false);
    }
  };

  const clearFilters = () => {
    setCategoryFilter("");
    setBrandFilter("");
    setRxFilter("");
    list.setPage(1);
  };

  const filterSelect = (value: string, onChange: (v: string) => void, children: React.ReactNode) => (
    <select
      value={value}
      onChange={(e) => { onChange(e.target.value); list.setPage(1); }}
      className="px-3 py-2 rounded-lg border border-border bg-background text-sm focus:outline-none focus:ring-2 focus:ring-accent/30"
    >
      {children}
    </select>
  );

  return (
    <div className="space-y-6">
      <div className="flex flex-col sm:flex-row sm:items-center sm:justify-between gap-4">
        <div>
          <h1 className="text-2xl font-bold text-foreground">{t("Medicines")}</h1>
          <p className="text-muted-foreground mt-1">
            Manage your medicine catalogue ({list.meta?.total ?? 0} products)
          </p>
        </div>
        <div className="flex gap-2">
          {isAdmin && (
            <Button variant="outline" onClick={() => setBulkOpen(true)}>
              <Globe className="h-4 w-4 mr-2" />
              Sell online
            </Button>
          )}
          {canEdit && (
            <Button onClick={() => openForm("new")}>
              <Plus className="h-4 w-4 mr-2" />
              Add Medicine
            </Button>
          )}
        </div>
      </div>

      <CatalogueReviewBanner />

      {/* Toolbar */}
      <div className="bg-card rounded-xl border border-border p-4">
        <div className="flex flex-col sm:flex-row gap-3">
          <SearchBox
            value={list.search}
            onChange={list.setSearch}
            placeholder="Search by brand name, generic name, strength or barcode..."
          />
          <Button variant="outline" onClick={() => setShowFilters(!showFilters)}>
            <SlidersHorizontal className="h-4 w-4 mr-2" />
            Filters
          </Button>
        </div>

        {showFilters && (
          <div className="flex flex-wrap gap-3 mt-4 pt-4 border-t border-border">
            <div>
              <label className="text-xs font-medium text-muted-foreground mb-1 block">Category</label>
              {filterSelect(categoryFilter, setCategoryFilter, (
                <>
                  <option value="">All</option>
                  {categories.options.map((c) => <option key={c.id} value={c.id}>{c.name}</option>)}
                </>
              ))}
            </div>
            <div>
              <label className="text-xs font-medium text-muted-foreground mb-1 block">Brand</label>
              {filterSelect(brandFilter, setBrandFilter, (
                <>
                  <option value="">All</option>
                  {brands.options.map((b) => <option key={b.id} value={b.id}>{b.name}</option>)}
                </>
              ))}
            </div>
            <div>
              <label className="text-xs font-medium text-muted-foreground mb-1 block">Prescription</label>
              {filterSelect(rxFilter, setRxFilter, (
                <>
                  <option value="">All</option>
                  <option value="1">Prescription only</option>
                  <option value="0">Over the counter</option>
                </>
              ))}
            </div>
            <div className="flex items-end">
              <button onClick={clearFilters} className="px-3 py-2 text-sm text-muted-foreground hover:text-foreground transition-colors">
                Clear Filters
              </button>
            </div>
          </div>
        )}
      </div>

      {/* Table */}
      <div className="bg-card rounded-xl border border-border overflow-hidden">
        <div className="overflow-x-auto">
          <table className="w-full">
            <thead>
              <tr className="border-b border-border">
                <th className={cn(thClass, "text-left")}>Medicine</th>
                <th className={cn(thClass, "text-left hidden lg:table-cell")}>Brand</th>
                <th className={cn(thClass, "text-left hidden md:table-cell")}>Category</th>
                <th className={cn(thClass, "text-right hidden sm:table-cell")}>Price</th>
                <th className={cn(thClass, "text-center")}>Type</th>
                <th className={cn(thClass, "text-center hidden sm:table-cell")}>Status</th>
                <th className={cn(thClass, "text-right")}>Actions</th>
              </tr>
            </thead>
            <tbody className={cn("divide-y divide-border", list.loading && list.items.length > 0 && "opacity-60")}>
              <TableState
                colSpan={7}
                loading={list.loading}
                error={list.error}
                empty={list.items.length === 0}
                emptyText={list.search ? `No medicines match "${list.search}".` : "No medicines yet. Click “Add Medicine” to create one."}
                onRetry={list.reload}
              />
              {!list.error && list.items.map((med) => (
                <tr key={med.id} className="hover:bg-muted/30 transition-colors">
                  <td className="px-5 py-3.5">
                    <div className="flex items-center gap-3">
                      <div className="w-10 h-10 rounded-lg bg-accent/15 flex items-center justify-center shrink-0">
                        <Pill className="h-5 w-5 text-accent-foreground" />
                      </div>
                      <div>
                        <p className="text-sm font-medium text-foreground">
                          {med.name} <span className="text-muted-foreground font-normal">{med.strength}</span>
                        </p>
                        <p className="text-xs text-muted-foreground">
                          {med.generic_name || "—"} · {med.dosage_form}
                        </p>
                      </div>
                    </div>
                  </td>
                  <td className="px-5 py-3.5 hidden lg:table-cell text-sm text-foreground">{med.brand?.name || "—"}</td>
                  <td className="px-5 py-3.5 hidden md:table-cell text-sm text-foreground">{med.category?.name || "—"}</td>
                  <td className="px-5 py-3.5 text-right hidden sm:table-cell">
                    <p className="text-sm text-foreground">{formatCurrency(med.selling_price)}</p>
                    {Number(med.mrp) !== Number(med.selling_price) && (
                      <p className="text-xs text-muted-foreground">MRP {formatCurrency(med.mrp)}</p>
                    )}
                  </td>
                  <td className="px-5 py-3.5 text-center">
                    {med.is_controlled ? (
                      <Badge tone="danger">{t("Controlled")}</Badge>
                    ) : med.requires_prescription ? (
                      <Badge tone="warning">Rx</Badge>
                    ) : (
                      <Badge tone="success">OTC</Badge>
                    )}
                  </td>
                  <td className="px-5 py-3.5 text-center hidden sm:table-cell">
                    <Badge tone={med.is_active ? "success" : "muted"}>{med.is_active ? "Active" : "Inactive"}</Badge>
                  </td>
                  <td className="px-5 py-3.5 text-right">
                    <ActionMenu
                      activeMenu={openMenu}
                      menuId={String(med.id)}
                      setActiveMenu={setOpenMenu}
                      items={[
                        { label: "View", icon: Eye, onClick: () => setViewItem(med) },
                        ...(canEdit ? [{ label: "Edit", icon: Edit, onClick: () => openForm(med) }] : []),
                        ...(hasRole("Admin", "Manager") ? [{ label: "Photo", icon: Eye, onClick: () => setPhotoItem(med) }] : []),
                        ...(canDelete ? [{ label: "Delete", icon: Trash2, onClick: () => setDeleteItem(med), destructive: true }] : []),
                      ]}
                    />
                  </td>
                </tr>
              ))}
            </tbody>
          </table>
        </div>
        <Pagination meta={list.meta} label="medicines" onPage={list.setPage} />
      </div>

      {/* View */}
      <MedicinePhotoDialog medicine={photoItem} onClose={() => setPhotoItem(null)} />

      <Dialog open={!!viewItem} onOpenChange={() => setViewItem(null)}>
        <DialogContent className="max-w-2xl">
          <DialogHeader>
            <DialogTitle>Medicine Details</DialogTitle>
          </DialogHeader>
          {viewItem && (
            <div className="space-y-4">
              <div className="flex items-center gap-4 p-4 bg-muted/30 rounded-xl">
                <div className="w-16 h-16 rounded-xl bg-accent/15 flex items-center justify-center shrink-0">
                  <Pill className="h-7 w-7 text-accent-foreground" />
                </div>
                <div>
                  <h3 className="text-lg font-bold text-foreground">{viewItem.name} {viewItem.strength}</h3>
                  <p className="text-sm text-muted-foreground">{viewItem.generic_name || "—"}</p>
                  <p className="text-xs text-muted-foreground mt-1">{viewItem.brand?.name || "No brand"} · {viewItem.dosage_form}</p>
                </div>
              </div>
              <div className="grid grid-cols-2 gap-4">
                {[
                  ["Category", viewItem.category?.name || "—"],
                  ["Unit", viewItem.unit ? `${viewItem.unit.name} (${viewItem.unit.abbreviation})` : "—"],
                  ["Barcode", viewItem.barcode || "—"],
                  ["Reorder level", String(viewItem.reorder_level ?? 0)],
                  ["MRP", formatCurrency(viewItem.mrp)],
                  ["Selling price", formatCurrency(viewItem.selling_price)],
                  ["VAT / tax", `${Number(viewItem.tax_rate)}%`],
                  ["Prescription required", viewItem.requires_prescription ? "Yes" : "No"],
                  ["Controlled medicine", viewItem.is_controlled ? "Yes" : "No"],
                  ["Sold online", viewItem.is_online ? "Yes" : "No"],
                  ["Status", viewItem.is_active ? "Active" : "Inactive"],
                ].map(([label, value]) => (
                  <div key={label}>
                    <p className="text-xs text-muted-foreground">{label}</p>
                    <p className="text-sm font-medium">{value}</p>
                  </div>
                ))}
              </div>
              <DialogFooter>
                <Button variant="outline" onClick={() => setViewItem(null)}>Close</Button>
              </DialogFooter>
            </div>
          )}
        </DialogContent>
      </Dialog>

      {/* Add / Edit */}
      <Dialog open={!!editing} onOpenChange={(open) => !open && !saving && setEditing(null)}>
        <DialogContent className="max-w-2xl max-h-[90vh] overflow-y-auto">
          <DialogHeader>
            <DialogTitle>{editing === "new" ? "Add Medicine" : "Edit Medicine"}</DialogTitle>
          </DialogHeader>
          <form onSubmit={save} className="space-y-4">
            <div className="grid grid-cols-1 sm:grid-cols-2 gap-4">
              <div>
                <Label htmlFor="name">Brand Name <span className="text-destructive">*</span></Label>
                <Input id="name" value={form.name} onChange={(e) => set("name", e.target.value)} placeholder="e.g. Napa" required />
                <FieldError message={errors.name} />
              </div>
              <div>
                <Label htmlFor="generic_name">Generic Name</Label>
                <Input id="generic_name" value={form.generic_name} onChange={(e) => set("generic_name", e.target.value)} placeholder="e.g. Paracetamol" />
                <FieldError message={errors.generic_name} />
              </div>
              <div>
                <Label htmlFor="strength">Strength <span className="text-destructive">*</span></Label>
                <Input id="strength" value={form.strength} onChange={(e) => set("strength", e.target.value)} placeholder="e.g. 500 mg" required />
                <FieldError message={errors.strength} />
              </div>
              <div>
                <Label htmlFor="dosage_form">Dosage Form <span className="text-destructive">*</span></Label>
                <select id="dosage_form" className={selectClass} value={form.dosage_form} onChange={(e) => set("dosage_form", e.target.value)} required>
                  {DOSAGE_FORMS.map((d) => <option key={d} value={d}>{d}</option>)}
                </select>
                <FieldError message={errors.dosage_form} />
              </div>
              <div>
                <Label htmlFor="brand_id">Manufacturer / Brand</Label>
                <select id="brand_id" className={selectClass} value={form.brand_id} onChange={(e) => set("brand_id", e.target.value)}>
                  <option value="">None</option>
                  {brands.options.map((b) => <option key={b.id} value={b.id}>{b.name}</option>)}
                </select>
                <FieldError message={errors.brand_id} />
              </div>
              <div>
                <Label htmlFor="category_id">Category</Label>
                <select id="category_id" className={selectClass} value={form.category_id} onChange={(e) => set("category_id", e.target.value)}>
                  <option value="">None</option>
                  {categories.options.map((c) => <option key={c.id} value={c.id}>{c.name}</option>)}
                </select>
                <FieldError message={errors.category_id} />
              </div>
              <div>
                <Label htmlFor="unit_id">Unit <span className="text-destructive">*</span></Label>
                <select id="unit_id" className={selectClass} value={form.unit_id} onChange={(e) => set("unit_id", e.target.value)} required>
                  <option value="">Select unit</option>
                  {units.options.map((u) => <option key={u.id} value={u.id}>{u.name} ({u.abbreviation})</option>)}
                </select>
                <FieldError message={errors.unit_id} />
              </div>
              <div>
                <Label htmlFor="units_per_strip">Units per strip</Label>
                <Input id="units_per_strip" type="number" min="1" value={form.units_per_strip} onChange={(e) => set("units_per_strip", e.target.value)} placeholder="e.g. 10 tablets" />
                <p className="text-[11px] text-muted-foreground mt-1">1 = not sold by strip</p>
                <FieldError message={errors.units_per_strip} />
              </div>
              <div>
                <Label htmlFor="strips_per_box">Strips per box</Label>
                <Input id="strips_per_box" type="number" min="1" value={form.strips_per_box} onChange={(e) => set("strips_per_box", e.target.value)} placeholder="e.g. 10 strips" />
                <p className="text-[11px] text-muted-foreground mt-1">1 = not sold by box</p>
                <FieldError message={errors.strips_per_box} />
              </div>
              <div className="sm:col-span-2">
                <Label htmlFor="pack_details">Pack details (optional)</Label>
                <Input id="pack_details" value={form.pack_details} onChange={(e) => set("pack_details", e.target.value)} placeholder="e.g. 10 strips of 10 tablets" />
                <FieldError message={errors.pack_details} />
              </div>
              <div className="sm:col-span-2">
                <Label htmlFor="short_description">Short description of this brand (optional, shown with a reviewed generic text)</Label>
                <Input id="short_description" value={form.short_description} onChange={(e) => set("short_description", e.target.value)} />
                <FieldError message={errors.short_description} />
              </div>
              <div className="sm:col-span-2">
                <Label htmlFor="storage_note">Storage note of this brand (optional)</Label>
                <Input id="storage_note" value={form.storage_note} onChange={(e) => set("storage_note", e.target.value)} />
                <FieldError message={errors.storage_note} />
              </div>
              <div>
                <Label htmlFor="barcode">Barcode</Label>
                <Input id="barcode" value={form.barcode} onChange={(e) => set("barcode", e.target.value)} placeholder="Scan or type" />
                <FieldError message={errors.barcode} />
              </div>
              <div>
                <Label htmlFor="mrp">MRP per unit (৳) <span className="text-destructive">*</span></Label>
                <Input id="mrp" type="number" step="0.01" min="0" value={form.mrp} onChange={(e) => set("mrp", e.target.value)} required />
                <FieldError message={errors.mrp} />
              </div>
              <div>
                <Label htmlFor="selling_price">Selling price per unit (৳) <span className="text-destructive">*</span></Label>
                <Input id="selling_price" type="number" step="0.01" min="0" value={form.selling_price} onChange={(e) => set("selling_price", e.target.value)} required />
                <FieldError message={errors.selling_price} />
              </div>
              <div>
                <Label htmlFor="tax_rate">VAT / Tax (%)</Label>
                <Input id="tax_rate" type="number" step="0.01" min="0" max="100" value={form.tax_rate} onChange={(e) => set("tax_rate", e.target.value)} />
                <FieldError message={errors.tax_rate} />
              </div>
              <div>
                <Label htmlFor="reorder_level">Reorder Level</Label>
                <Input id="reorder_level" type="number" min="0" value={form.reorder_level} onChange={(e) => set("reorder_level", e.target.value)} />
                <FieldError message={errors.reorder_level} />
              </div>
            </div>

            <div className="grid grid-cols-1 sm:grid-cols-2 gap-3 p-4 rounded-xl bg-muted/30">
              {([
                ["requires_prescription", "Prescription required (Rx)"],
                ["is_controlled", "Controlled medicine"],
                ["is_online", "Show in online store"],
                ["is_active", "Active"],
              ] as const).map(([key, label]) => (
                <label key={key} className="flex items-center gap-2 text-sm cursor-pointer">
                  <input
                    type="checkbox"
                    checked={form[key]}
                    onChange={(e) => set(key, e.target.checked)}
                    className="w-4 h-4 rounded border-gray-300"
                  />
                  {label}
                </label>
              ))}
            </div>

            <DialogFooter>
              <Button type="button" variant="outline" onClick={() => setEditing(null)} disabled={saving}>Cancel</Button>
              <Button type="submit" disabled={saving}>
                {saving && <Loader2 className="h-4 w-4 mr-2 animate-spin" />}
                {editing === "new" ? "Create" : "Update"}
              </Button>
            </DialogFooter>
          </form>
        </DialogContent>
      </Dialog>

      {/* Delete */}
      <Dialog open={!!deleteItem} onOpenChange={(open) => !open && !saving && setDeleteItem(null)}>
        <DialogContent>
          <DialogHeader>
            <DialogTitle>Delete Medicine</DialogTitle>
          </DialogHeader>
          <p className="text-sm text-muted-foreground">
            Are you sure you want to delete <span className="font-semibold text-foreground">{deleteItem?.name}</span>? This action cannot be undone.
          </p>
          <DialogFooter>
            <Button variant="outline" onClick={() => setDeleteItem(null)} disabled={saving}>Cancel</Button>
            <Button variant="destructive" onClick={remove} disabled={saving}>
              {saving && <Loader2 className="h-4 w-4 mr-2 animate-spin" />}
              Delete
            </Button>
          </DialogFooter>
        </DialogContent>
      </Dialog>
      {isAdmin && bulkOpen && (
        <BulkOnlineDialog
          open
          onClose={() => setBulkOpen(false)}
          onDone={() => list.reload()}
          initial={{ search: list.search, category_id: categoryFilter, brand_id: brandFilter }}
        />
      )}
    </div>
  );
}
