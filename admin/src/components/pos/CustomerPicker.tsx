"use client";

import { useEffect, useState } from "react";
import { Loader2, Phone, Search, UserPlus, X } from "lucide-react";
import { toast } from "sonner";
import { Button } from "@/components/ui/button";
import { Dialog, DialogContent, DialogDescription, DialogFooter, DialogHeader, DialogTitle } from "@/components/ui/dialog";
import { Input } from "@/components/ui/input";
import { Label } from "@/components/ui/label";
import { FieldError } from "@/components/ui/data-table-parts";
import { api, type Customer, type Paginated } from "@/lib/api";
import { describeError } from "@/lib/useResource";

import { useLang } from "@/lib/i18n";
/** Optional customer for a sale: find by phone or name, or add a new one on the spot. */
export default function CustomerPicker({
  value,
  onChange,
}: {
  value: Customer | null;
  onChange: (customer: Customer | null) => void;
}) {
  const { t } = useLang();
  const [term, setTerm] = useState("");
  const [results, setResults] = useState<Customer[]>([]);
  const [loading, setLoading] = useState(false);
  const [searched, setSearched] = useState(false);

  const [adding, setAdding] = useState(false);
  const [form, setForm] = useState({ name: "", phone: "", address: "" });
  const [errors, setErrors] = useState<Record<string, string>>({});
  const [saving, setSaving] = useState(false);

  useEffect(() => {
    const q = term.trim();
    if (!q || value) return;
    let current = true;
    const t = setTimeout(async () => {
      setLoading(true);
      try {
        const res = await api.get<Paginated<Customer>>("/api/customers", { search: q, per_page: 6 });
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

  const openAdd = () => {
    // Typing digits then "Add" fills the phone, typing words fills the name.
    const looksLikePhone = /^[+\d\s\-()]+$/.test(term.trim());
    setForm({ name: looksLikePhone ? "" : term.trim(), phone: looksLikePhone ? term.trim() : "", address: "" });
    setErrors({});
    setAdding(true);
  };

  const choose = (c: Customer) => {
    onChange(c);
    setTerm("");
    setResults([]);
    setSearched(false);
  };

  const save = async (e: React.FormEvent) => {
    e.preventDefault();
    setSaving(true);
    setErrors({});
    try {
      const created = await api.post<Customer>("/api/customers", {
        name: form.name.trim(),
        phone: form.phone.trim(),
        address: form.address.trim() || null,
      });
      toast.success(`Customer ${created.name} added`);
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
      <div className="flex items-center gap-2.5 rounded-xl border border-accent/30 bg-accent/5 px-3 py-2">
        <div className="flex-1 min-w-0">
          <p className="text-sm font-semibold truncate">{value.name}</p>
          <p className="text-[11px] text-muted-foreground flex items-center gap-1">
            <Phone className="h-3 w-3" /> {value.phone}
          </p>
          {value.credit?.enabled && (
            <p className="text-[11px] text-muted-foreground" data-testid="credit-line">
              {t("Credit limit ৳{effective_limit} · owes ৳{owed} ·", { effective_limit: value.credit.effective_limit, owed: value.credit.owed })} <b>{t("left ৳{remaining}", { remaining: value.credit.remaining })}</b>
            </p>
          )}
        </div>
        <button onClick={() => onChange(null)} aria-label={t("Remove customer")} className="text-muted-foreground hover:text-destructive p-1">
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
          placeholder={t("Customer (optional): phone or name")}
          aria-label={t("Find customer")}
          className="w-full pl-9 pr-9 py-2 rounded-xl border border-border bg-background text-sm focus:outline-none focus:ring-2 focus:ring-accent/30"
        />
        {loading ? (
          <Loader2 className="absolute right-3 top-1/2 -translate-y-1/2 h-4 w-4 animate-spin text-muted-foreground" />
        ) : (
          <button
            type="button"
            onClick={openAdd}
            aria-label={t("Add new customer")}
            title={t("Add new customer")}
            className="absolute right-2 top-1/2 -translate-y-1/2 p-1 text-accent hover:bg-accent/10 rounded"
          >
            <UserPlus className="h-4 w-4" />
          </button>
        )}
      </div>

      {term.trim() !== "" && (results.length > 0 || searched) && (
        <ul className="absolute z-30 mt-1 w-full rounded-xl border border-border bg-card shadow-lg overflow-hidden">
          {results.map((c) => (
            <li key={c.id}>
              <button type="button" onClick={() => choose(c)} className="w-full text-left px-3 py-2 hover:bg-muted transition-colors">
                <span className="text-sm font-medium">{c.name}</span>
                <span className="block text-[11px] text-muted-foreground">{c.phone}</span>
              </button>
            </li>
          ))}
          {searched && results.length === 0 && <li className="px-3 py-2 text-xs text-muted-foreground">{t("No customer found.")}</li>}
          <li className="border-t border-border">
            <button type="button" onClick={openAdd} className="w-full flex items-center gap-1.5 px-3 py-2 text-xs font-semibold text-accent hover:bg-muted">
              <UserPlus className="h-3.5 w-3.5" /> {t("Add new customer")}
            </button>
          </li>
        </ul>
      )}

      <Dialog open={adding} onOpenChange={(open) => !open && !saving && setAdding(false)}>
        <DialogContent className="max-w-md">
          <DialogHeader>
            <DialogTitle>{t("New customer")}</DialogTitle>
            <DialogDescription>{t("The phone number identifies the customer, so it must be new.")}</DialogDescription>
          </DialogHeader>
          <form onSubmit={save} className="space-y-3">
            <div>
              <Label htmlFor="qc-name">{t("Name")} <span className="text-destructive">*</span></Label>
              <Input id="qc-name" value={form.name} onChange={(e) => setForm({ ...form, name: e.target.value })} required autoFocus />
              <FieldError message={errors.name} />
            </div>
            <div>
              <Label htmlFor="qc-phone">{t("Phone")} <span className="text-destructive">*</span></Label>
              <Input id="qc-phone" type="tel" value={form.phone} onChange={(e) => setForm({ ...form, phone: e.target.value })} placeholder="01712345678" required />
              <FieldError message={errors.phone} />
            </div>
            <div>
              <Label htmlFor="qc-address">{t("Address")}</Label>
              <Input id="qc-address" value={form.address} onChange={(e) => setForm({ ...form, address: e.target.value })} />
              <FieldError message={errors.address} />
            </div>
            <DialogFooter>
              <Button type="button" variant="outline" onClick={() => setAdding(false)} disabled={saving}>{t("Cancel")}</Button>
              <Button type="submit" disabled={saving}>
                {saving && <Loader2 className="h-4 w-4 mr-2 animate-spin" />}
                Add customer
              </Button>
            </DialogFooter>
          </form>
        </DialogContent>
      </Dialog>
    </div>
  );
}
