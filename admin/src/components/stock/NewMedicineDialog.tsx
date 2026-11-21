"use client";

import { useEffect, useState } from "react";
import { Loader2 } from "lucide-react";
import { toast } from "sonner";
import { Button } from "@/components/ui/button";
import { Dialog, DialogContent, DialogDescription, DialogFooter, DialogHeader, DialogTitle } from "@/components/ui/dialog";
import { Input } from "@/components/ui/input";
import { Label } from "@/components/ui/label";
import { FieldError } from "@/components/ui/data-table-parts";
import { api, ApiError } from "@/lib/api";
import type { CatalogueItem } from "@/lib/catalogue";
import { useLang } from "@/lib/i18n";
import { describeError } from "@/lib/useResource";

/**
 * "Add a new medicine" for a medicine that is not in the catalogue. The catalogue is checked for look-alikes first: close matches are shown and
 * can be used instead; only after the user says it is really different is the new medicine saved. Online selling stays off, it is not controlled.
 */
export default function NewMedicineDialog({ initialName, onClose, onSaved, onUseExisting }: { initialName: string; onClose: () => void; onSaved: (m: CatalogueItem) => void; onUseExisting: (m: CatalogueItem) => void }) {
  const { t } = useLang();
  const [f, setF] = useState({ name: initialName, generic_name: "", strength: "", dosage_form: "Tablet", manufacturer: "", units_per_strip: "10", strips_per_box: "10", mrp: "", requires_prescription: false });
  const [errors, setErrors] = useState<Record<string, string>>({});
  const [matches, setMatches] = useState<CatalogueItem[]>([]);
  const [busy, setBusy] = useState(false);
  const [generics, setGenerics] = useState<string[]>([]);

  const set = (k: keyof typeof f, v: string | boolean) => setF((x) => ({ ...x, [k]: v }));

  // generic names from the generics list while typing (the server creates the generic when it is new)
  useEffect(() => {
    const q = f.generic_name.trim();
    if (q.length < 2) return;
    let alive = true;
    const id = setTimeout(() => {
      api.get<{ data: { name: string }[] }>("/api/generics", { search: q, per_page: 8 }).then((r) => alive && setGenerics(r.data.map((g) => g.name))).catch(() => {});
    }, 250);
    return () => {
      alive = false;
      clearTimeout(id);
    };
  }, [f.generic_name]);

  async function save(confirmNotDuplicate: boolean) {
    setBusy(true);
    setErrors({});
    try {
      const saved = await api.post<CatalogueItem>("/api/catalogue/medicines", {
        ...f,
        units_per_strip: Number(f.units_per_strip) || 1,
        strips_per_box: Number(f.strips_per_box) || 1,
        mrp: Number(f.mrp),
        confirm_not_duplicate: confirmNotDuplicate,
      });
      toast.success(t("Medicine added to the catalogue"));
      onSaved(saved);
    } catch (e) {
      if (e instanceof ApiError && e.status === 409 && Array.isArray(e.data.matches)) {
        setMatches(e.data.matches as CatalogueItem[]);
      } else {
        const d = describeError(e);
        setErrors(d.fields ?? {});
        toast.error(d.message);
      }
    } finally {
      setBusy(false);
    }
  }

  const field = (k: keyof typeof f, label: string, opts: { type?: string; list?: string; testId?: string } = {}) => (
    <div className="space-y-1">
      <Label htmlFor={`nm-${k}`}>{t(label)}</Label>
      <Input id={`nm-${k}`} type={opts.type ?? "text"} list={opts.list} value={String(f[k])} data-testid={opts.testId} onChange={(e) => set(k, e.target.value)} />
      <FieldError message={errors[k]} />
    </div>
  );

  return (
    <Dialog open onOpenChange={(o) => !o && onClose()}>
      <DialogContent className="max-w-2xl" data-testid="new-medicine">
        <DialogHeader>
          <DialogTitle>{t("Add a new medicine")}</DialogTitle>
          <DialogDescription>{t("Only for a medicine that is not in the catalogue. It is not sold online and is not marked controlled; a pharmacist can change that later.")}</DialogDescription>
        </DialogHeader>

        {matches.length > 0 && (
          <div className="rounded-lg border border-warning/40 bg-warning/10 p-3 space-y-2" data-testid="duplicate-matches">
            <p className="text-sm font-semibold">{t("Similar medicines are already in the catalogue:")}</p>
            <ul className="space-y-1">
              {matches.map((m) => (
                <li key={m.id} className="flex items-center justify-between gap-2 text-sm">
                  <span>{m.name} {m.strength} <span className="text-muted-foreground">· {m.dosage_form} · {m.manufacturer ?? "-"}</span></span>
                  <Button type="button" size="sm" variant="outline" onClick={() => onUseExisting(m)} data-testid="use-existing">{t("Use this one")}</Button>
                </li>
              ))}
            </ul>
          </div>
        )}

        <div className="grid sm:grid-cols-2 gap-3">
          {field("name", "Brand name", { testId: "nm-name" })}
          <div className="space-y-1">
            <Label htmlFor="nm-generic_name">{t("Generic")}</Label>
            <Input id="nm-generic_name" list="nm-generics" value={f.generic_name} onChange={(e) => set("generic_name", e.target.value)} />
            <datalist id="nm-generics">{generics.map((g) => <option key={g} value={g} />)}</datalist>
            <FieldError message={errors.generic_name} />
          </div>
          {field("strength", "Strength", { testId: "nm-strength" })}
          {field("dosage_form", "Form")}
          {field("manufacturer", "Manufacturer")}
          {field("mrp", "MRP per tablet / unit (৳)", { type: "number", testId: "nm-mrp" })}
          {field("units_per_strip", "Units per strip", { type: "number" })}
          {field("strips_per_box", "Strips per box", { type: "number" })}
        </div>
        <label className="flex items-center gap-2 text-sm"><input type="checkbox" checked={f.requires_prescription} onChange={(e) => set("requires_prescription", e.target.checked)} />{t("Prescription medicine")}</label>

        <DialogFooter>
          <Button type="button" variant="outline" onClick={onClose}>{t("Cancel")}</Button>
          {matches.length > 0 ? (
            <Button type="button" disabled={busy} onClick={() => save(true)} data-testid="save-anyway">{busy && <Loader2 className="h-4 w-4 mr-1 animate-spin" />}{t("It is different: save anyway")}</Button>
          ) : (
            <Button type="button" disabled={busy || !f.name.trim() || !f.strength.trim() || f.mrp === ""} onClick={() => save(false)} data-testid="save-medicine">{busy && <Loader2 className="h-4 w-4 mr-1 animate-spin" />}{t("Save medicine")}</Button>
          )}
        </DialogFooter>
      </DialogContent>
    </Dialog>
  );
}
