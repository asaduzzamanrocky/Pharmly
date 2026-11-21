"use client";

import { useEffect, useState } from "react";
import { Loader2, Save, TriangleAlert } from "lucide-react";
import { Button } from "@/components/ui/button";
import { Label } from "@/components/ui/label";
import { FieldError } from "@/components/ui/data-table-parts";
import { useAuth } from "@/components/providers/AuthProvider";
import { TextPair, useBrandLibrary } from "@/components/storefront/fields";
import DirectoryStatusBanner from "@/components/inventory/DirectoryStatusBanner";
import { useLang } from "@/lib/i18n";
import { useDirectory, type DirectorySettings } from "@/lib/directory";

const SECTIONS: { key: string; label: string; help: string }[] = [
  { key: "search", label: "Search box", help: "The search box on the directory home page." },
  { key: "az", label: "A to Z index", help: "The letter links on the directory home page." },
  { key: "popular_generics", label: "Popular generics", help: "The generics with the most brands, on the directory home page." },
  { key: "description", label: "Reviewed description", help: "The drug-reference sections of a medicine or generic page (only text a pharmacist reviewed is ever shown)." },
  { key: "other_brands", label: "Other brands", help: "Other brands of the same generic on a medicine page." },
  { key: "alternatives", label: "In-stock alternatives", help: "For a medicine that is not in stock: in-stock alternatives of the same generic." },
];

/** Storefront > Medicine directory: the switches and texts of the public directory. Admin only; every change is audited. */
export default function DirectorySettingsPage() {
  const { t } = useLang();
  const { hasRole } = useAuth();
  const isAdmin = hasRole("Admin");
  const { state, save, saving } = useDirectory(isAdmin);
  const lib = useBrandLibrary();
  const [form, setForm] = useState<DirectorySettings | null>(null);
  const [errors, setErrors] = useState<Record<string, string>>({});

  useEffect(() => {
    const id = setTimeout(() => state && setForm({ ...state.settings, sections: { ...state.settings.sections } }), 0);
    return () => clearTimeout(id);
  }, [state]);

  if (!isAdmin) return <p className="text-muted-foreground">{t("Only an Admin manages the Medicine directory.")}</p>;
  if (!state || !form) return <p className="text-muted-foreground">{t("Loading...")}</p>;

  const dirty = JSON.stringify(form) !== JSON.stringify(state.settings);
  const set = (patch: Partial<DirectorySettings>) => setForm({ ...form, ...patch });
  const fieldErrors: Record<string, string> = Object.fromEntries(Object.entries(errors).map(([k, v]) => [`settings.${k}`, v]));
  const gateOn = state.states.ordering_gate.active;
  const screen = state.interim_screen;

  const toggle = (id: string, label: string, help: string, checked: boolean, onChange: (v: boolean) => void) => (
    <label key={id} className="flex items-start gap-3 text-sm" htmlFor={id}>
      <input id={id} type="checkbox" className="mt-1" checked={checked} onChange={(e) => onChange(e.target.checked)} data-testid={id} />
      <span><span className="font-medium">{t(label)}</span><span className="block text-xs text-muted-foreground">{t(help)}</span></span>
    </label>
  );

  async function submit() {
    setErrors((await save(form as DirectorySettings)) ?? {});
  }

  return (
    <div className="max-w-4xl space-y-5">
      <div>
        <h1 className="text-2xl font-bold text-foreground">{t("Medicine directory")}</h1>
        <p className="text-sm text-muted-foreground">{t("A public, information-only list of the catalogue (A to Z, generics, brands). It is separate from the shop and the POS: nothing in it can be ordered, requested or sold. Admin only; every change is written to the audit log.")}</p>
      </div>

      <DirectoryStatusBanner data={state} />

      <section className="bg-card rounded-xl border border-border p-5 space-y-4">
        <h2 className="font-semibold text-lg">{t("Switches")}</h2>
        {toggle("dir-enabled", "Show the directory", "Off until you turn it on. When off, every directory page says it is not available.", form.enabled, (v) => set({ enabled: v }))}
        {toggle("dir-prices", "Show catalogue prices in the directory", "Off by default: the licence and accuracy of the test catalogue are unverified. Stocked medicines keep their real shop price in the shop.", form.show_prices, (v) => set({ show_prices: v }))}
        {toggle("dir-verified", "Directory verified", "Turn on only after you confirmed the catalogue licence and accuracy. Until then every directory page is hidden from search engines and the sitemap has no directory pages.", form.verified, (v) => set({ verified: v }))}

        <div className="rounded-lg border border-warning/40 bg-warning/10 p-3 space-y-2" data-testid="interim-box">
          {toggle("dir-interim", "Show the unverified catalogue as information only", "Shows imported catalogue medicines in the directory while no official controlled list is loaded. Never enables ordering or requests.", form.interim_info_only, (v) => set({ interim_info_only: v }))}
          <div className="flex items-start gap-2 text-xs" role="note" data-testid="interim-warning">
            <TriangleAlert className="h-4 w-4 text-warning shrink-0 mt-0.5" />
            <p>
              <b>{t("Read this first.")}</b> {t("Medicines on the controlled generics list are always hidden. In addition a built-in interim screen hides medicines whose generic name matches international schedule names")} ({screen.terms} {t("names")}; {screen.source} {t("Compiled")} {screen.compiled_on}). <b>{t("It is NOT the official Bangladesh list.")}</b> {screen.note} {t("A pharmacy lawyer should confirm that showing the catalogue this way is acceptable before you turn this on. Replace it by loading the official list.")}
            </p>
          </div>
          {gateOn && form.interim_info_only && <p className="text-xs text-muted-foreground">{t("The ordering gate stays on: customers still cannot order or request these medicines.")}</p>}
        </div>
      </section>

      <section className="bg-card rounded-xl border border-border p-5 space-y-4">
        <h2 className="font-semibold text-lg">{t("Texts")}</h2>
        <TextPair label="Page title" value={form} name="title" onChange={(p) => set(p as Partial<DirectorySettings>)} errors={fieldErrors} path="settings" testId="dir-title" />
        <TextPair label="Intro text" value={form} name="intro" rows={3} onChange={(p) => set(p as Partial<DirectorySettings>)} errors={fieldErrors} path="settings" testId="dir-intro" />
        <TextPair label="Disclaimer (shown on every directory page)" value={form} name="disclaimer" rows={3} onChange={(p) => set(p as Partial<DirectorySettings>)} errors={fieldErrors} path="settings" testId="dir-disclaimer" />

        <div className="space-y-1">
          <Label htmlFor="dir-hero">{t("Hero picture (brand library)")}</Label>
          <select id="dir-hero" className="rounded-md border border-border bg-background px-3 py-2 text-sm w-full max-w-md" value={form.hero_image ?? ""} onChange={(e) => set({ hero_image: e.target.value || null })} data-testid="dir-hero">
            <option value="">{t("No picture")}</option>
            {(lib?.images ?? []).map((i) => <option key={i.ref} value={i.ref}>{i.alt_en || i.slug}</option>)}
          </select>
          <FieldError message={errors["hero_image"]} />
        </div>
      </section>

      <section className="bg-card rounded-xl border border-border p-5 space-y-3">
        <h2 className="font-semibold text-lg">{t("Which sections appear")}</h2>
        {SECTIONS.map((s) => toggle(`dir-sec-${s.key}`, s.label, s.help, form.sections[s.key] !== false, (v) => set({ sections: { ...form.sections, [s.key]: v } })))}
        <FieldError message={errors["sections"]} />
      </section>

      <Button type="button" onClick={submit} disabled={saving || !dirty} data-testid="save-directory">
        {saving ? <Loader2 className="h-4 w-4 mr-2 animate-spin" /> : <Save className="h-4 w-4 mr-2" />}
        {t("Save")}
      </Button>
    </div>
  );
}
