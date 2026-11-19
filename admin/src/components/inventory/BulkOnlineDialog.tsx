"use client";

import { useState } from "react";
import { Loader2 } from "lucide-react";
import { toast } from "sonner";
import { Button } from "@/components/ui/button";
import { Dialog, DialogContent, DialogDescription, DialogHeader, DialogTitle } from "@/components/ui/dialog";
import CatalogueReviewBanner from "@/components/inventory/CatalogueReviewBanner";
import ControlledListWarning from "@/components/inventory/ControlledListWarning";
import { selectClass } from "@/components/ui/data-table-parts";
import { api, type Brand, type Category, type Generic } from "@/lib/api";
import { describeError, useOptions } from "@/lib/useResource";

interface Result {
  matched: number;
  will_change?: number;
  changed?: number;
  skipped: Record<string, number>;
  reasons: Record<string, string>;
}

/**
 * Admin only: switch "sold online" on or off for many medicines at once.
 * Pick a filter, preview the count and the skipped ones with the reason, then apply. Prescription-only, controlled and
 * inactive medicines are never switched on (the server enforces it; this screen only shows it).
 */
export default function BulkOnlineDialog({ open, onClose, onDone, initial }: { open: boolean; onClose: () => void; onDone: () => void; initial: { search: string; category_id: string; brand_id: string } }) {
  const categories = useOptions<Category>("/api/categories");
  const brands = useOptions<Brand>("/api/brands");
  const generics = useOptions<Generic>("/api/generics");
  const [search, setSearch] = useState(initial.search);
  const [categoryId, setCategoryId] = useState(initial.category_id);
  const [brandId, setBrandId] = useState(initial.brand_id);
  const [genericId, setGenericId] = useState("");
  const [action, setAction] = useState<"on" | "off">("on");
  const [preview, setPreview] = useState<Result | null>(null);
  const [done, setDone] = useState<Result | null>(null);
  const [busy, setBusy] = useState(false);

  const filter = () => ({
    search: search.trim() || undefined,
    category_id: categoryId || undefined,
    brand_id: brandId || undefined,
    generic_id: genericId || undefined,
  });
  const hasFilter = Boolean(search.trim() || categoryId || brandId || genericId);

  const reset = () => {
    setPreview(null);
    setDone(null);
  };

  const runPreview = async () => {
    setBusy(true);
    setDone(null);
    try {
      setPreview(await api.post<Result>("/api/medicines/bulk-online", { action, ...filter(), preview: true }));
    } catch (e) {
      toast.error(describeError(e).message);
    } finally {
      setBusy(false);
    }
  };

  const apply = async () => {
    if (!preview) return;
    setBusy(true);
    try {
      const r = await api.post<Result>("/api/medicines/bulk-online", { action, ...filter(), expected_count: preview.will_change });
      setDone(r);
      setPreview(null);
      toast.success(`${r.changed} medicines ${action === "on" ? "are now sold online" : "are no longer sold online"}`);
      onDone();
    } catch (e) {
      toast.error(describeError(e).message);
      setPreview(null);   // the count changed: preview again
    } finally {
      setBusy(false);
    }
  };

  const skippedList = (r: Result) =>
    Object.entries(r.skipped).map(([k, n]) => (
      <li key={k}>
        <b>{n}</b> skipped: {r.reasons[k] ?? k}
      </li>
    ));

  return (
    <Dialog open={open} onOpenChange={(o) => !o && !busy && onClose()}>
      <DialogContent className="max-w-xl max-h-[90vh] overflow-y-auto">
        <DialogHeader>
          <DialogTitle>Sell online (bulk)</DialogTitle>
          <DialogDescription>
            Choose which medicines to switch, preview the count, then apply. Only active, over-the-counter, non-controlled medicines can be switched on. Prescription-only and controlled ones are skipped.
          </DialogDescription>
        </DialogHeader>

        <div className="space-y-3 text-sm">
          <ControlledListWarning />
          <CatalogueReviewBanner />
          <div className="flex gap-4">
            <label className="flex items-center gap-2">
              <input type="radio" name="bulk-action" checked={action === "on"} onChange={() => { setAction("on"); reset(); }} /> Switch ON
            </label>
            <label className="flex items-center gap-2">
              <input type="radio" name="bulk-action" checked={action === "off"} onChange={() => { setAction("off"); reset(); }} /> Switch OFF
            </label>
          </div>

          <div className="grid sm:grid-cols-2 gap-2">
            <input className={selectClass} placeholder="Search text (name, generic, strength, barcode)" aria-label="Search text" value={search} onChange={(e) => { setSearch(e.target.value); reset(); }} />
            <select className={selectClass} aria-label="Category" value={categoryId} onChange={(e) => { setCategoryId(e.target.value); reset(); }}>
              <option value="">Any category</option>
              {categories.options.map((c) => <option key={c.id} value={c.id}>{c.name}</option>)}
            </select>
            <select className={selectClass} aria-label="Brand" value={brandId} onChange={(e) => { setBrandId(e.target.value); reset(); }}>
              <option value="">Any brand</option>
              {brands.options.map((b) => <option key={b.id} value={b.id}>{b.name}</option>)}
            </select>
            <select className={selectClass} aria-label="Generic" value={genericId} onChange={(e) => { setGenericId(e.target.value); reset(); }}>
              <option value="">Any generic</option>
              {generics.options.map((g) => <option key={g.id} value={g.id}>{g.name}</option>)}
            </select>
          </div>
          {!hasFilter && <p className="text-xs text-muted-foreground">Choose at least one filter. It never changes the whole catalogue at once.</p>}

          {preview && (
            <div className="rounded-lg border border-border bg-muted/40 p-3 space-y-1" data-testid="bulk-preview">
              <p>
                <b>{preview.matched}</b> medicines match. <b data-testid="bulk-will-change">{preview.will_change}</b> would be switched {action === "on" ? "ON" : "OFF"}.
              </p>
              {Object.keys(preview.skipped).length > 0 && <ul className="list-disc pl-5 text-muted-foreground">{skippedList(preview)}</ul>}
            </div>
          )}
          {done && (
            <div className="rounded-lg border border-success/30 bg-success/5 p-3 space-y-1" data-testid="bulk-done">
              <p>
                Done: <b>{done.changed}</b> medicines switched {action === "on" ? "ON" : "OFF"}. One audit entry was written.
              </p>
              {Object.keys(done.skipped).length > 0 && <ul className="list-disc pl-5 text-muted-foreground">{skippedList(done)}</ul>}
            </div>
          )}

          <div className="flex justify-end gap-2">
            <Button variant="outline" onClick={onClose} disabled={busy}>
              Close
            </Button>
            <Button variant="outline" onClick={runPreview} disabled={busy || !hasFilter}>
              {busy && <Loader2 className="h-4 w-4 mr-2 animate-spin" />}Preview
            </Button>
            <Button onClick={apply} disabled={busy || !preview || !preview.will_change}>
              Apply to {preview?.will_change ?? 0} medicines
            </Button>
          </div>
        </div>
      </DialogContent>
    </Dialog>
  );
}
