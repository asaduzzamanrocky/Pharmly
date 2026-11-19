"use client";

import { useEffect, useState } from "react";
import { Loader2, Search, Stethoscope, UserPlus, X } from "lucide-react";
import { toast } from "sonner";
import { Button } from "@/components/ui/button";
import { Dialog, DialogContent, DialogDescription, DialogFooter, DialogHeader, DialogTitle } from "@/components/ui/dialog";
import { Input } from "@/components/ui/input";
import { Label } from "@/components/ui/label";
import { FieldError } from "@/components/ui/data-table-parts";
import { api, type Doctor, type Paginated } from "@/lib/api";
import { describeError } from "@/lib/useResource";

import { useLang } from "@/lib/i18n";
/** Prescribing doctor for a controlled medicine: pick from the list or add one with a registration number. */
export default function DoctorPicker({
  value,
  onChange,
}: {
  value: Doctor | null;
  onChange: (doctor: Doctor | null) => void;
}) {
  const { t } = useLang();
  const [term, setTerm] = useState("");
  const [results, setResults] = useState<Doctor[]>([]);
  const [loading, setLoading] = useState(false);
  const [searched, setSearched] = useState(false);

  const [adding, setAdding] = useState(false);
  const [form, setForm] = useState({ name: "", registration_no: "", speciality: "", phone: "" });
  const [errors, setErrors] = useState<Record<string, string>>({});
  const [saving, setSaving] = useState(false);

  useEffect(() => {
    const q = term.trim();
    if (!q || value) return;
    let current = true;
    const t = setTimeout(async () => {
      setLoading(true);
      try {
        const res = await api.get<Paginated<Doctor>>("/api/doctors", { search: q, per_page: 6 });
        if (current) {
          setResults(res.data);
          setSearched(true);
        }
      } catch {
        if (current) setResults([]);
      } finally {
        if (current) setLoading(false);
      }
    }, 250);
    return () => {
      current = false;
      clearTimeout(t);
    };
  }, [term, value]);

  const choose = (d: Doctor) => {
    onChange(d);
    setTerm("");
    setResults([]);
    setSearched(false);
  };

  const openAdd = () => {
    setForm({ name: term.trim(), registration_no: "", speciality: "", phone: "" });
    setErrors({});
    setAdding(true);
  };

  const save = async (e: React.FormEvent) => {
    e.preventDefault();
    setSaving(true);
    setErrors({});
    try {
      const created = await api.post<Doctor>("/api/doctors", {
        name: form.name.trim(),
        registration_no: form.registration_no.trim(),
        speciality: form.speciality.trim() || null,
        phone: form.phone.trim() || null,
      });
      toast.success(`Doctor ${created.name} added`);
      setAdding(false);
      choose(created);
    } catch (err) {
      const { message, fields } = describeError(err);
      setErrors(fields);
      if (Object.keys(fields).length === 0) toast.error(message);
    } finally {
      setSaving(false);
    }
  };

  if (value) {
    return (
      <div className="flex items-center gap-2.5 rounded-lg border border-border bg-background px-3 py-2">
        <Stethoscope className="h-4 w-4 text-muted-foreground shrink-0" />
        <div className="flex-1 min-w-0">
          <p className="text-sm font-semibold truncate">{value.name}</p>
          <p className="text-[11px] text-muted-foreground">{t("Reg. no {registration_no}", { registration_no: value.registration_no })}</p>
        </div>
        <button type="button" onClick={() => onChange(null)} aria-label={t("Remove doctor")} className="text-muted-foreground hover:text-destructive p-1">
          <X className="h-4 w-4" />
        </button>
      </div>
    );
  }

  return (
    <div className="relative">
      <div className="relative">
        <Search className="absolute left-3 top-1/2 -translate-y-1/2 h-3.5 w-3.5 text-muted-foreground" />
        <input
          type="text"
          value={term}
          onChange={(e) => {
            setTerm(e.target.value);
            setSearched(false);
          }}
          placeholder={t("Find doctor by name or registration no")}
          aria-label={t("Find doctor")}
          className="w-full pl-9 pr-9 py-2 rounded-lg border border-border bg-background text-sm focus:outline-none focus:ring-2 focus:ring-accent/30"
        />
        {loading ? (
          <Loader2 className="absolute right-3 top-1/2 -translate-y-1/2 h-4 w-4 animate-spin text-muted-foreground" />
        ) : (
          <button type="button" onClick={openAdd} aria-label={t("Add new doctor")} title={t("Add new doctor")} className="absolute right-2 top-1/2 -translate-y-1/2 p-1 text-accent hover:bg-accent/10 rounded">
            <UserPlus className="h-4 w-4" />
          </button>
        )}
      </div>

      {term.trim() !== "" && (results.length > 0 || searched) && (
        <ul className="absolute z-30 mt-1 w-full rounded-lg border border-border bg-card shadow-lg overflow-hidden">
          {results.map((d) => (
            <li key={d.id}>
              <button type="button" onClick={() => choose(d)} className="w-full text-left px-3 py-2 hover:bg-muted transition-colors">
                <span className="text-sm font-medium">{d.name}</span>
                <span className="block text-[11px] text-muted-foreground">
                  Reg. no {d.registration_no}
                  {d.speciality ? ` · ${d.speciality}` : ""}
                </span>
              </button>
            </li>
          ))}
          {searched && results.length === 0 && <li className="px-3 py-2 text-xs text-muted-foreground">{t("No doctor found.")}</li>}
          <li className="border-t border-border">
            <button type="button" onClick={openAdd} className="w-full flex items-center gap-1.5 px-3 py-2 text-xs font-semibold text-accent hover:bg-muted">
              <UserPlus className="h-3.5 w-3.5" /> {t("Add new doctor")}
            </button>
          </li>
        </ul>
      )}

      <Dialog open={adding} onOpenChange={(open) => !open && !saving && setAdding(false)}>
        <DialogContent className="max-w-md">
          <DialogHeader>
            <DialogTitle>{t("New doctor")}</DialogTitle>
            <DialogDescription>{t("A controlled medicine can only be sold against a doctor with a registration number.")}</DialogDescription>
          </DialogHeader>
          <form onSubmit={save} className="space-y-3">
            <div>
              <Label htmlFor="qd-name">{t("Name")} <span className="text-destructive">*</span></Label>
              <Input id="qd-name" value={form.name} onChange={(e) => setForm({ ...form, name: e.target.value })} required autoFocus />
              <FieldError message={errors.name} />
            </div>
            <div>
              <Label htmlFor="qd-reg">{t("Registration no (BMDC)")} <span className="text-destructive">*</span></Label>
              <Input id="qd-reg" value={form.registration_no} onChange={(e) => setForm({ ...form, registration_no: e.target.value })} placeholder="e.g. A-12345" required />
              <FieldError message={errors.registration_no} />
            </div>
            <div className="grid grid-cols-2 gap-3">
              <div>
                <Label htmlFor="qd-spec">{t("Speciality")}</Label>
                <Input id="qd-spec" value={form.speciality} onChange={(e) => setForm({ ...form, speciality: e.target.value })} />
                <FieldError message={errors.speciality} />
              </div>
              <div>
                <Label htmlFor="qd-phone">{t("Phone")}</Label>
                <Input id="qd-phone" type="tel" value={form.phone} onChange={(e) => setForm({ ...form, phone: e.target.value })} />
                <FieldError message={errors.phone} />
              </div>
            </div>
            <DialogFooter>
              <Button type="button" variant="outline" onClick={() => setAdding(false)} disabled={saving}>{t("Cancel")}</Button>
              <Button type="submit" disabled={saving}>
                {saving && <Loader2 className="h-4 w-4 mr-2 animate-spin" />}
                Add doctor
              </Button>
            </DialogFooter>
          </form>
        </DialogContent>
      </Dialog>
    </div>
  );
}
