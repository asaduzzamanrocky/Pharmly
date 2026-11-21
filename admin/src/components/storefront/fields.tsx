"use client";

import { useEffect, useRef, useState } from "react";
import { Loader2, Search, Trash2, Upload } from "lucide-react";
import { toast } from "sonner";
import { Button } from "@/components/ui/button";
import { Input } from "@/components/ui/input";
import { Label } from "@/components/ui/label";
import { Textarea } from "@/components/ui/textarea";
import RichTextEditor from "@/components/ui/RichTextEditor";
import { FieldError } from "@/components/ui/data-table-parts";
import { api } from "@/lib/api";
import { useLang } from "@/lib/i18n";
import { describeError } from "@/lib/useResource";
import type { Settings } from "@/lib/storefront";

export type Errors = Record<string, string>;

interface LibraryImage {
  ref: string;
  slug: string;
  alt_en: string;
  use: string;
  preview: string;
}
let libraryCache: { images: LibraryImage[]; animations: string[] } | null = null;

/** The owner brand picture library (optimised stock photos) and Lottie animations, loaded once. */
export function useBrandLibrary() {
  const [lib, setLib] = useState(libraryCache);
  useEffect(() => {
    if (libraryCache) return;
    let alive = true;
    api.get<{ images: LibraryImage[]; animations: string[] }>("/api/storefront/brand-images").then((r) => {
      libraryCache = r;
      if (alive) setLib(r);
    }).catch(() => {});
    return () => {
      alive = false;
    };
  }, []);
  return lib;
}

const STOREFRONT = process.env.NEXT_PUBLIC_STOREFRONT_URL || "http://localhost:3001";

/** The error message for a field path, or any message under it (for lists). */
export const errorFor = (errors: Errors, path: string) => errors[path];

/**
 * An English and a Bangla field side by side. The Bangla one shows a "Bangla missing" badge when the English is filled and the Bangla is empty
 * (the storefront then shows the English text).
 */
export function TextPair({ label, value, onChange, name, rows, rich, errors, path, testId, placeholder }: {
  label: string;
  value: Settings;
  onChange: (patch: Settings) => void;
  name: string;
  rows?: number;
  rich?: boolean;
  errors?: Errors;
  path: string;
  testId?: string;
  placeholder?: string;
}) {
  const { t } = useLang();
  const en = (value[`${name}_en`] ?? "") as string;
  const bn = (value[`${name}_bn`] ?? "") as string;
  const missing = en.replace(/<[^>]*>/g, "").trim() !== "" && bn.replace(/<[^>]*>/g, "").trim() === "";

  const box = (lang: "en" | "bn", v: string) => {
    const id = `${path}.${name}_${lang}`;
    if (rich) return <RichTextEditor label={`${t(label)} (${lang === "en" ? "English" : "Bangla"})`} value={v} onChange={(h) => onChange({ [`${name}_${lang}`]: h })} testId={testId ? `${testId}-${lang}` : undefined} />;
    return rows ? (
      <Textarea id={id} rows={rows} value={v} placeholder={placeholder} data-testid={testId ? `${testId}-${lang}` : undefined} onChange={(e) => onChange({ [`${name}_${lang}`]: e.target.value })} />
    ) : (
      <Input id={id} value={v} placeholder={placeholder} data-testid={testId ? `${testId}-${lang}` : undefined} onChange={(e) => onChange({ [`${name}_${lang}`]: e.target.value })} />
    );
  };

  return (
    <div className="grid sm:grid-cols-2 gap-3">
      <div className="space-y-1">
        <Label htmlFor={`${path}.${name}_en`}>{t(label)} (English)</Label>
        {box("en", en)}
        <FieldError message={errors?.[`${path}.${name}_en`]} />
      </div>
      <div className="space-y-1">
        <Label htmlFor={`${path}.${name}_bn`} className="flex items-center gap-2">
          {t(label)} (বাংলা)
          {missing && <span className="rounded-full bg-warning/15 text-warning px-2 py-0.5 text-[10px] font-semibold" data-testid="bangla-missing">{t("Bangla missing")}</span>}
        </Label>
        {box("bn", bn)}
        <FieldError message={errors?.[`${path}.${name}_bn`]} />
      </div>
    </div>
  );
}

/** A link: https://, tel:, mailto: or a path inside the shop. */
export function LinkField({ label, value, onChange, error, path, testId }: { label: string; value: string | null; onChange: (v: string) => void; error?: string; path: string; testId?: string }) {
  const { t } = useLang();
  return (
    <div className="space-y-1">
      <Label htmlFor={path}>{t(label)}</Label>
      <Input id={path} value={value ?? ""} placeholder="/products  or  https://...  or  tel:+8801..." data-testid={testId} onChange={(e) => onChange(e.target.value)} />
      <FieldError message={error} />
    </div>
  );
}

/** A picture: upload (with alt text in English and Bangla), preview, remove. The value is the picture's token. */
export function ImageField({ label, value, onChange, error, testId }: { label: string; value: string | null; onChange: (token: string | null) => void; error?: string; testId?: string }) {
  const { t } = useLang();
  const input = useRef<HTMLInputElement>(null);
  const [file, setFile] = useState<File | null>(null);
  const [altEn, setAltEn] = useState("");
  const [altBn, setAltBn] = useState("");
  const [busy, setBusy] = useState(false);
  const [info, setInfo] = useState<{ url: string; alt_en: string; alt_bn: string } | null>(null);
  const lib = useBrandLibrary();
  const brand = value?.startsWith("brand:") ? lib?.images.find((i) => i.ref === value) ?? null : null;

  useEffect(() => {
    let alive = true;
    const id = setTimeout(() => {
      if (!value || value.startsWith("brand:")) {
        setInfo(null);
        return;
      }
      api.get<{ url: string; alt_en: string; alt_bn: string }>(`/api/storefront/images/${value}`).then((d) => alive && setInfo(d)).catch(() => alive && setInfo(null));
    }, 0);
    return () => {
      alive = false;
      clearTimeout(id);
    };
  }, [value]);

  async function upload() {
    if (!file) return;
    setBusy(true);
    try {
      const fd = new FormData();
      fd.append("file", file);
      fd.append("alt_en", altEn);
      fd.append("alt_bn", altBn);
      const saved = await api.post<{ token: string }>("/api/storefront/images", fd);
      onChange(saved.token);
      setFile(null);
      setAltEn("");
      setAltBn("");
      if (input.current) input.current.value = "";
      toast.success(t("Picture saved"));
    } catch (e) {
      toast.error(describeError(e).message);
    } finally {
      setBusy(false);
    }
  }

  async function saveAlt() {
    if (!value || !info) return;
    try {
      const saved = await api.put<{ url: string; alt_en: string; alt_bn: string }>(`/api/storefront/images/${value}`, { alt_en: info.alt_en, alt_bn: info.alt_bn });
      setInfo(saved);
      toast.success(t("Alt text saved"));
    } catch (e) {
      toast.error(describeError(e).message);
    }
  }

  return (
    <div className="space-y-2 rounded-lg border border-border p-3" data-testid={testId}>
      <Label>{t(label)}</Label>
      <div className="flex items-center gap-3">
        <div className="h-16 w-28 rounded-md border border-border bg-muted flex items-center justify-center overflow-hidden text-[11px] text-muted-foreground">
          {brand ? (
            // eslint-disable-next-line @next/next/no-img-element
            <img src={`${STOREFRONT}${brand.preview}`} alt={brand.alt_en} className="max-h-16 max-w-28 object-contain" />
          ) : info ? (
            // eslint-disable-next-line @next/next/no-img-element
            <img src={info.url} alt={info.alt_en} className="max-h-16 max-w-28 object-contain" />
          ) : (
            t("No picture")
          )}
        </div>
        <input ref={input} type="file" accept="image/png,image/jpeg,image/webp" className="hidden" aria-label={t(label)} data-testid={testId ? `${testId}-file` : undefined} onChange={(e) => setFile(e.target.files?.[0] ?? null)} />
        <Button type="button" variant="outline" size="sm" onClick={() => input.current?.click()}>
          <Upload className="h-4 w-4 mr-1" />
          {value ? t("Replace") : t("Choose a picture")}
        </Button>
        {value && (
          <Button type="button" variant="ghost" size="sm" aria-label={t("Remove picture")} onClick={() => onChange(null)}>
            <Trash2 className="h-4 w-4" />
          </Button>
        )}
      </div>

      {lib && lib.images.length > 0 && !file && (
        <div className="space-y-1">
          <Label htmlFor={`lib-${testId ?? label}`} className="text-xs">{t("Or choose from the brand library")}</Label>
          <select
            id={`lib-${testId ?? label}`}
            className="rounded-md border border-border bg-background px-3 py-2 text-sm w-full"
            value={value?.startsWith("brand:") ? value : ""}
            onChange={(e) => onChange(e.target.value || null)}
            data-testid={testId ? `${testId}-library` : undefined}
          >
            <option value="">{t("Choose...")}</option>
            {lib.images.map((i) => <option key={i.ref} value={i.ref}>{i.alt_en}{i.use ? ` (${i.use})` : ""}</option>)}
          </select>
        </div>
      )}

      {file && (
        <div className="space-y-2 rounded-md bg-muted/50 p-3">
          <p className="text-xs text-muted-foreground">{file.name}: {t("describe the picture for people who cannot see it (alt text).")}</p>
          <div className="grid sm:grid-cols-2 gap-2">
            <Input value={altEn} placeholder={t("Alt text (English), required")} aria-label={t("Alt text (English)")} onChange={(e) => setAltEn(e.target.value)} />
            <Input value={altBn} placeholder={t("Alt text (Bangla)")} aria-label={t("Alt text (Bangla)")} onChange={(e) => setAltBn(e.target.value)} />
          </div>
          <Button type="button" size="sm" disabled={busy || altEn.trim() === ""} onClick={upload} data-testid={testId ? `${testId}-upload` : undefined}>
            {busy ? <Loader2 className="h-4 w-4 mr-1 animate-spin" /> : <Upload className="h-4 w-4 mr-1" />}
            {t("Upload")}
          </Button>
        </div>
      )}

      {brand && !file && <p className="text-[11px] text-muted-foreground">{t("Library picture. Its alt text:")} {brand.alt_en}</p>}
      {info && !file && (
        <div className="grid sm:grid-cols-2 gap-2">
          <Input value={info.alt_en} aria-label={t("Alt text (English)")} onChange={(e) => setInfo({ ...info, alt_en: e.target.value })} onBlur={saveAlt} />
          <div className="space-y-1">
            <Input value={info.alt_bn} placeholder={t("Alt text (Bangla)")} aria-label={t("Alt text (Bangla)")} onChange={(e) => setInfo({ ...info, alt_bn: e.target.value })} onBlur={saveAlt} />
            {info.alt_en.trim() !== "" && info.alt_bn.trim() === "" && <span className="text-[11px] text-warning">{t("Alt text missing in Bangla")}</span>}
          </div>
        </div>
      )}
      <FieldError message={error} />
    </div>
  );
}

interface PickerMedicine {
  id: number;
  name: string;
  strength: string | null;
  generic_name: string | null;
  dosage_form: string | null;
  allowed: boolean;
}

/** Pick medicines by searching brand or generic. Only medicines a section may show are offered; a picked one that is no longer allowed is marked. */
export function MedicinePicker({ ids, onChange, error }: { ids: number[]; onChange: (ids: number[]) => void; error?: string }) {
  const { t } = useLang();
  const [q, setQ] = useState("");
  const [found, setFound] = useState<PickerMedicine[]>([]);
  const [names, setNames] = useState<Record<number, PickerMedicine>>({});

  useEffect(() => {
    let alive = true;
    const id = setTimeout(() => {
      if (ids.length === 0) return;
      api.get<PickerMedicine[]>("/api/storefront/medicines", { ids: ids.join(",") }).then((rows) => alive && setNames(Object.fromEntries(rows.map((r) => [r.id, r])))).catch(() => {});
    }, 0);
    return () => {
      alive = false;
      clearTimeout(id);
    };
  }, [ids]);

  useEffect(() => {
    let alive = true;
    const id = setTimeout(() => {
      if (q.trim().length < 2) {
        setFound([]);
        return;
      }
      api.get<PickerMedicine[]>("/api/storefront/medicines", { q: q.trim() }).then((rows) => alive && setFound(rows)).catch(() => {});
    }, 300);
    return () => {
      alive = false;
      clearTimeout(id);
    };
  }, [q]);

  const label = (m: PickerMedicine) => [m.name, m.strength, m.dosage_form].filter(Boolean).join(" ");

  return (
    <div className="space-y-2" data-testid="medicine-picker">
      <Label>{t("Medicines (brand or generic)")}</Label>
      <div className="relative">
        <Search className="h-4 w-4 absolute left-3 top-3 text-muted-foreground" />
        <Input className="pl-9" value={q} placeholder={t("Search a medicine to add")} data-testid="picker-search" onChange={(e) => setQ(e.target.value)} />
      </div>
      {found.length > 0 && (
        <ul className="rounded-md border border-border divide-y divide-border max-h-48 overflow-auto" data-testid="picker-results">
          {found.map((m) => (
            <li key={m.id} className="flex items-center justify-between gap-2 px-3 py-1.5 text-sm">
              <span>{label(m)}{m.generic_name ? <span className="text-muted-foreground"> · {m.generic_name}</span> : null}</span>
              <Button type="button" size="sm" variant="outline" disabled={ids.includes(m.id) || ids.length >= 24} onClick={() => { onChange([...ids, m.id]); setNames((n) => ({ ...n, [m.id]: m })); setQ(""); setFound([]); }}>
                {t("Add")}
              </Button>
            </li>
          ))}
        </ul>
      )}
      <ul className="space-y-1" data-testid="picked-medicines">
        {ids.map((id, i) => {
          const m = names[id];
          return (
            <li key={id} className="flex items-center justify-between gap-2 rounded-md bg-muted/50 px-3 py-1.5 text-sm">
              <span>
                {m ? label(m) : `#${id}`}
                {m && !m.allowed && <span className="ml-2 text-[11px] text-destructive">{t("Not allowed on the storefront: it will be removed when you publish")}</span>}
              </span>
              <span className="flex gap-1">
                <Button type="button" size="sm" variant="ghost" disabled={i === 0} aria-label={t("Move up")} onClick={() => onChange(ids.map((x, j) => (j === i - 1 ? ids[i] : j === i ? ids[i - 1] : x)))}>↑</Button>
                <Button type="button" size="sm" variant="ghost" disabled={i === ids.length - 1} aria-label={t("Move down")} onClick={() => onChange(ids.map((x, j) => (j === i + 1 ? ids[i] : j === i ? ids[i + 1] : x)))}>↓</Button>
                <Button type="button" size="sm" variant="ghost" aria-label={t("Remove")} onClick={() => onChange(ids.filter((x) => x !== id))}><Trash2 className="h-4 w-4" /></Button>
              </span>
            </li>
          );
        })}
      </ul>
      <FieldError message={error} />
    </div>
  );
}
