"use client";

import { useEffect, useRef, useState } from "react";
import { Loader2, Save, Trash2, Upload } from "lucide-react";
import { toast } from "sonner";
import { Button } from "@/components/ui/button";
import { Input } from "@/components/ui/input";
import { Label } from "@/components/ui/label";
import { FieldError } from "@/components/ui/data-table-parts";
import { useAuth } from "@/components/providers/AuthProvider";
import { api } from "@/lib/api";
import { useLang } from "@/lib/i18n";
import { describeError } from "@/lib/useResource";

type Mode = "closed" | "24h" | "hours";
interface Range {
  open: string;
  close: string;
}
interface Day {
  mode: Mode;
  ranges?: Range[];
}
interface Identity {
  shop_name: string;
  shop_name_bn: string;
  shop_phone: string;
  whatsapp: string;
  shop_email: string;
  shop_address: string;
  map_url: string;
  licence_no: string;
  bin: string;
  social_facebook: string;
  social_instagram: string;
  social_youtube: string;
  social_tiktok: string;
  opening_hours: Record<string, Day>;
  logo_url: string | null;
  favicon_url: string | null;
  missing: string[];
}

const DAYS: [string, string][] = [
  ["sat", "Saturday"],
  ["sun", "Sunday"],
  ["mon", "Monday"],
  ["tue", "Tuesday"],
  ["wed", "Wednesday"],
  ["thu", "Thursday"],
  ["fri", "Friday"],
];

export default function ShopIdentityPage() {
  const { t } = useLang();
  const { hasRole } = useAuth();
  const canEdit = hasRole("Admin");
  const [form, setForm] = useState<Identity | null>(null);
  const [saving, setSaving] = useState(false);
  const [errors, setErrors] = useState<Record<string, string>>({});
  const [busyImage, setBusyImage] = useState<string | null>(null);
  const logoInput = useRef<HTMLInputElement>(null);
  const faviconInput = useRef<HTMLInputElement>(null);

  useEffect(() => {
    let alive = true;
    const id = setTimeout(() => {
      api.get<Identity>("/api/settings/identity").then((d) => alive && setForm(d)).catch((e) => toast.error(describeError(e).message));
    }, 0);
    return () => {
      alive = false;
      clearTimeout(id);
    };
  }, []);

  if (!canEdit) return <p className="text-muted-foreground">{t("Only an Admin can change the shop identity.")}</p>;
  if (!form) return <p className="text-muted-foreground">{t("Loading...")}</p>;

  const set = <K extends keyof Identity>(k: K, v: Identity[K]) => setForm((f) => (f ? { ...f, [k]: v } : f));
  const setDay = (d: string, patch: Partial<Day>) => setForm((f) => (f ? { ...f, opening_hours: { ...f.opening_hours, [d]: { ...f.opening_hours[d], ...patch } } } : f));
  const setRange = (d: string, i: number, patch: Partial<Range>) =>
    setForm((f) => {
      if (!f) return f;
      const ranges = (f.opening_hours[d]?.ranges ?? []).map((r, j) => (j === i ? { ...r, ...patch } : r));
      return { ...f, opening_hours: { ...f.opening_hours, [d]: { ...f.opening_hours[d], ranges } } };
    });

  async function save(e: React.FormEvent) {
    e.preventDefault();
    if (!form) return;
    setSaving(true);
    setErrors({});
    try {
      const body = { ...form } as Partial<Identity>;
      delete body.logo_url;
      delete body.favicon_url;
      delete body.missing;
      const saved = await api.put<Identity>("/api/settings/identity", body);
      setForm(saved);
      toast.success(t("Shop identity saved"));
    } catch (err) {
      const d = describeError(err);
      setErrors(d.fields ?? {});
      toast.error(d.message);
    } finally {
      setSaving(false);
    }
  }

  async function upload(kind: "logo" | "favicon", file: File | undefined) {
    if (!file) return;
    setBusyImage(kind);
    try {
      const fd = new FormData();
      fd.append("file", file);
      const saved = await api.post<Identity>(`/api/settings/identity/${kind}`, fd);
      set(`${kind}_url` as "logo_url", saved[`${kind}_url` as "logo_url"]);
      toast.success(t("Picture saved"));
    } catch (err) {
      toast.error(describeError(err).message);
    } finally {
      setBusyImage(null);
    }
  }

  async function remove(kind: "logo" | "favicon") {
    setBusyImage(kind);
    try {
      await api.delete(`/api/settings/identity/${kind}`);
      set(`${kind}_url` as "logo_url", null);
    } catch (err) {
      toast.error(describeError(err).message);
    } finally {
      setBusyImage(null);
    }
  }

  const text = (key: keyof Identity, label: string, opts: { placeholder?: string; help?: string; type?: string } = {}) => (
    <div className="space-y-1">
      <Label htmlFor={`id-${key}`}>{t(label)}</Label>
      <Input id={`id-${key}`} type={opts.type ?? "text"} value={(form[key] as string) ?? ""} placeholder={opts.placeholder} onChange={(e) => set(key, e.target.value as never)} />
      {opts.help && <p className="text-[11px] text-muted-foreground">{t(opts.help)}</p>}
      <FieldError message={errors[key]} />
    </div>
  );

  const image = (kind: "logo" | "favicon", label: string, help: string, url: string | null, input: React.RefObject<HTMLInputElement | null>) => (
    <div className="space-y-2">
      <Label>{t(label)}</Label>
      <div className="flex items-center gap-3">
        <div className="h-16 w-32 rounded-lg border border-border bg-muted flex items-center justify-center overflow-hidden">
          {url ? (
            // eslint-disable-next-line @next/next/no-img-element
            <img src={url} alt={t(label)} className="max-h-16 max-w-32 object-contain" />
          ) : (
            <span className="text-[11px] text-muted-foreground">{t("none")}</span>
          )}
        </div>
        <input ref={input} type="file" accept="image/png,image/jpeg,image/webp" className="hidden" aria-label={t(label)} onChange={(e) => upload(kind, e.target.files?.[0])} />
        <Button type="button" variant="outline" disabled={busyImage === kind} onClick={() => input.current?.click()}>
          {busyImage === kind ? <Loader2 className="h-4 w-4 mr-1 animate-spin" /> : <Upload className="h-4 w-4 mr-1" />}
          {t("Upload")}
        </Button>
        {url && (
          <Button type="button" variant="ghost" disabled={busyImage === kind} onClick={() => remove(kind)} aria-label={t("Remove")}>
            <Trash2 className="h-4 w-4" />
          </Button>
        )}
      </div>
      <p className="text-[11px] text-muted-foreground">{t(help)}</p>
      <FieldError message={errors.file} />
    </div>
  );

  return (
    <form onSubmit={save} className="max-w-3xl space-y-6">
      <div>
        <h1 className="text-2xl font-bold text-foreground">{t("Shop identity")}</h1>
        <p className="text-sm text-muted-foreground">{t("The name, contact details, hours and pictures customers see on the online store, the invoice and the receipt. Every change is audit-logged.")}</p>
      </div>

      {form.missing.length > 0 && (
        <div className="rounded-lg border border-warning/40 bg-warning/10 px-4 py-3 text-sm" data-testid="identity-missing">
          {t("Still to fill in:")} <b>{form.missing.join(", ")}</b>
        </div>
      )}

      <section className="bg-card rounded-xl border border-border p-5 space-y-4">
        <h2 className="font-semibold text-lg">{t("Name and licence")}</h2>
        <div className="grid sm:grid-cols-2 gap-4">
          {text("shop_name", "Shop name (English)")}
          {text("shop_name_bn", "Shop name (Bangla)", { help: "Shown when the language is Bangla. Leave empty to use the English name." })}
          {text("licence_no", "DGDA licence number", { help: "Shown in every storefront footer and on invoices." })}
          {text("bin", "BIN", { placeholder: "000123456-0101" })}
        </div>
      </section>

      <section className="bg-card rounded-xl border border-border p-5 space-y-4">
        <h2 className="font-semibold text-lg">{t("Contact")}</h2>
        <div className="grid sm:grid-cols-2 gap-4">
          {text("shop_phone", "Phone", { placeholder: "01712345678", help: "A Bangladesh mobile number, or a landline with its area code. Becomes the Call button." })}
          {text("whatsapp", "WhatsApp number", { placeholder: "01712345678", help: "A Bangladesh mobile number. Becomes the WhatsApp button." })}
          {text("shop_email", "Email", { type: "email" })}
          {text("map_url", "Map link", { placeholder: "https://maps.google.com/...", help: "A full link that starts with https://" })}
        </div>
        {text("shop_address", "Address")}
      </section>

      <section className="bg-card rounded-xl border border-border p-5 space-y-3">
        <h2 className="font-semibold text-lg">{t("Opening hours")}</h2>
        <p className="text-[11px] text-muted-foreground">{t("For each day choose Closed, 24 hours, or one or two opening ranges. A closing time earlier than the opening time means the shop closes after midnight (shown as \"until 2:00 AM next day\"). Ranges must not overlap.")}</p>
        {DAYS.map(([d, label]) => {
          const day = form.opening_hours[d] ?? { mode: "closed" as Mode };
          const ranges = day.ranges ?? [];
          return (
            <div key={d} className="space-y-1" data-testid={`hours-${d}`}>
              <div className="flex flex-wrap items-center gap-3">
                <span className="w-24 text-sm font-medium">{t(label)}</span>
                <select
                  aria-label={`${t(label)}: ${t("hours")}`}
                  className="rounded-md border border-border bg-background px-2 py-1.5 text-sm"
                  value={day.mode}
                  onChange={(e) => setDay(d, { mode: e.target.value as Mode, ranges: e.target.value === "hours" ? (ranges.length ? ranges : [{ open: "09:00", close: "21:00" }]) : ranges })}
                >
                  <option value="closed">{t("Closed")}</option>
                  <option value="24h">{t("24 hours")}</option>
                  <option value="hours">{t("Open from - to")}</option>
                </select>
                {day.mode === "hours" && ranges.length < 2 && (
                  <Button type="button" variant="ghost" size="sm" onClick={() => setDay(d, { ranges: [...ranges, { open: "17:00", close: "21:00" }] })}>
                    {t("+ Add a second range")}
                  </Button>
                )}
              </div>
              {day.mode === "hours" &&
                ranges.map((r, i) => (
                  <div key={i} className="flex flex-wrap items-center gap-3 pl-[6.75rem]">
                    <input type="time" aria-label={`${t(label)}: ${t("opens")} ${i + 1}`} className="rounded-md border border-border bg-background px-2 py-1.5 text-sm" value={r.open} onChange={(e) => setRange(d, i, { open: e.target.value })} />
                    <span>-</span>
                    <input type="time" aria-label={`${t(label)}: ${t("closes")} ${i + 1}`} className="rounded-md border border-border bg-background px-2 py-1.5 text-sm" value={r.close} onChange={(e) => setRange(d, i, { close: e.target.value })} />
                    {r.close && r.open && r.close < r.open && <span className="text-[11px] text-muted-foreground">{t("closes after midnight (next day)")}</span>}
                    {ranges.length > 1 && (
                      <Button type="button" variant="ghost" size="sm" aria-label={t("Remove this range")} onClick={() => setDay(d, { ranges: ranges.filter((_, j) => j !== i) })}>
                        <Trash2 className="h-4 w-4" />
                      </Button>
                    )}
                  </div>
                ))}
              <FieldError message={errors[`opening_hours.${d}`]} />
            </div>
          );
        })}
      </section>

      <section className="bg-card rounded-xl border border-border p-5 space-y-4">
        <h2 className="font-semibold text-lg">{t("Social links")}</h2>
        <div className="grid sm:grid-cols-2 gap-4">
          {text("social_facebook", "Facebook", { placeholder: "https://www.facebook.com/..." })}
          {text("social_instagram", "Instagram", { placeholder: "https://www.instagram.com/..." })}
          {text("social_youtube", "YouTube", { placeholder: "https://www.youtube.com/..." })}
          {text("social_tiktok", "TikTok", { placeholder: "https://www.tiktok.com/@..." })}
        </div>
      </section>

      <section className="bg-card rounded-xl border border-border p-5 space-y-4">
        <h2 className="font-semibold text-lg">{t("Logo and favicon")}</h2>
        {image("logo", "Logo", "PNG, JPEG or WebP, up to 2 MB. It is resized to fit 600 x 300 pixels.", form.logo_url, logoInput)}
        {image("favicon", "Favicon", "The small icon in the browser tab: a square picture, resized to 128 x 128.", form.favicon_url, faviconInput)}
      </section>

      <Button type="submit" disabled={saving}>
        {saving ? <Loader2 className="h-4 w-4 mr-2 animate-spin" /> : <Save className="h-4 w-4 mr-2" />}
        {t("Save")}
      </Button>
    </form>
  );
}
