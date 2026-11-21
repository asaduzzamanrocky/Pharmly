"use client";

import { useEffect, useState } from "react";
import { Loader2, Save } from "lucide-react";
import { Button } from "@/components/ui/button";
import { Input } from "@/components/ui/input";
import { Label } from "@/components/ui/label";
import { FieldError } from "@/components/ui/data-table-parts";
import { useAuth } from "@/components/providers/AuthProvider";
import DraftBar from "@/components/storefront/DraftBar";
import { ImageField, TextPair, useBrandLibrary } from "@/components/storefront/fields";
import { useLang } from "@/lib/i18n";
import { contrast, isHex, useStorefrontDraft, type Seo, type Theme } from "@/lib/storefront";

const AA = 4.5;

export default function ThemeEditor() {
  const { t } = useLang();
  const { hasRole } = useAuth();
  const { draft, reload, save, saving } = useStorefrontDraft();
  const [theme, setTheme] = useState<Theme | null>(null);
  const [seo, setSeo] = useState<Seo | null>(null);
  const [errors, setErrors] = useState<Record<string, string>>({});
  const lib = useBrandLibrary();

  useEffect(() => {
    const id = setTimeout(() => {
      if (draft) {
        setTheme({ ...draft.theme });
        setSeo({ ...draft.seo });
      }
    }, 0);
    return () => clearTimeout(id);
  }, [draft]);

  if (!hasRole("Admin")) return <p className="text-muted-foreground">{t("Only an Admin can change the colours, the look and the search and sharing defaults.")}</p>;
  if (!draft || !theme || !seo) return <p className="text-muted-foreground">{t("Loading...")}</p>;

  const dirty = JSON.stringify(theme) !== JSON.stringify(draft.theme) || JSON.stringify(seo) !== JSON.stringify(draft.seo);
  const brandOk = isHex(theme.brand_color) && contrast(theme.brand_color, "#ffffff") >= AA;
  const accentOk = isHex(theme.accent_color) && isHex(theme.brand_color) && contrast(theme.accent_color, theme.brand_color) >= AA;
  const radius = theme.button_style === "square" ? 2 : 8;

  const colour = (key: "brand_color" | "accent_color", label: string, help: string, ok: boolean, ratio: number | null) => (
    <div className="space-y-1">
      <Label htmlFor={key}>{t(label)}</Label>
      <div className="flex items-center gap-2">
        <input type="color" aria-label={t(label)} value={isHex(theme[key]) ? theme[key] : "#000000"} onChange={(e) => setTheme({ ...theme, [key]: e.target.value })} className="h-10 w-12 rounded border border-border" />
        <Input id={key} value={theme[key]} data-testid={key} onChange={(e) => setTheme({ ...theme, [key]: e.target.value })} className="max-w-[9rem]" />
        <span className={`text-xs ${ok ? "text-success" : "text-destructive"}`} data-testid={`${key}-contrast`}>
          {ratio !== null ? `${ratio.toFixed(1)} : 1 ${ok ? "OK" : t("too low")}` : t("Use a colour like #c8323c")}
        </span>
      </div>
      <p className="text-[11px] text-muted-foreground">{t(help)}</p>
      <FieldError message={errors[`theme.${key}`]} />
    </div>
  );

  const [curTheme, curSeo] = [theme, seo];
  async function saveAll() {
    setErrors((await save({ theme: curTheme, seo: curSeo })) ?? {});
  }

  return (
    <div className="max-w-4xl space-y-5">
      <div>
        <h1 className="text-2xl font-bold text-foreground">{t("Theme and sharing")}</h1>
        <p className="text-sm text-muted-foreground">{t("Colours, button style and text size of the storefront, and the title and description used by search engines and when a link is shared. Admin only. The logo and favicon are in Settings > Shop identity.")}</p>
      </div>
      <DraftBar draft={draft} reload={reload} dirty={dirty} />

      <section className="bg-card rounded-xl border border-border p-5 space-y-4">
        <h2 className="font-semibold text-lg">{t("Colours and buttons")}</h2>
        <div className="grid sm:grid-cols-2 gap-5">
          {colour("brand_color", "Brand colour", "Used behind white text (header, footer, buttons). It must be dark enough: at least 4.5 : 1 against white.", brandOk, isHex(theme.brand_color) ? contrast(theme.brand_color, "#ffffff") : null)}
          {colour("accent_color", "Accent colour", "Highlight buttons with text in the brand colour. At least 4.5 : 1 against the brand colour.", accentOk, isHex(theme.accent_color) && isHex(theme.brand_color) ? contrast(theme.accent_color, theme.brand_color) : null)}
        </div>
        <div className="grid sm:grid-cols-2 gap-5">
          <div className="space-y-1">
            <Label>{t("Button style")}</Label>
            <div className="flex gap-4 text-sm">
              {(["rounded", "square"] as const).map((s) => (
                <label key={s} className="flex items-center gap-1"><input type="radio" name="button_style" checked={theme.button_style === s} onChange={() => setTheme({ ...theme, button_style: s })} />{t(s === "rounded" ? "Rounded" : "Square")}</label>
              ))}
            </div>
          </div>
          <div className="space-y-1">
            <Label htmlFor="font_scale">{t("Text size")}: {Math.round(theme.font_scale * 100)}%</Label>
            <input id="font_scale" type="range" min={0.9} max={1.15} step={0.05} value={theme.font_scale} onChange={(e) => setTheme({ ...theme, font_scale: Number(e.target.value) })} className="w-full" />
            <FieldError message={errors["theme.font_scale"]} />
          </div>
        </div>

        <div className="space-y-1">
          <Label htmlFor="animation">{t("Animation (empty cart and order confirmation)")}</Label>
          <select id="animation" className="rounded-md border border-border bg-background px-3 py-2 text-sm w-full max-w-sm" value={theme.animation ?? "none"} onChange={(e) => setTheme({ ...theme, animation: e.target.value })} data-testid="animation-select">
            <option value="none">{t("None (a plain drawing)")}</option>
            {(lib?.animations ?? []).map((a) => <option key={a} value={a}>{a}</option>)}
          </select>
          <FieldError message={errors["theme.animation"]} />
        </div>

        <div className="rounded-lg border border-border p-4 space-y-3" data-testid="theme-preview" style={{ fontSize: `${theme.font_scale}rem` }}>
          <p className="text-xs text-muted-foreground">{t("Preview")}</p>
          <div className="rounded-lg p-4" style={{ background: isHex(theme.brand_color) ? theme.brand_color : "#c8323c", color: "#fff" }}>
            <p className="font-bold">{t("Genuine medicines, delivered to your door")}</p>
            <p className="opacity-80 text-sm">{t("Order online from a licensed pharmacy.")}</p>
            <span className="inline-block mt-2 px-4 py-2 font-semibold text-sm" style={{ background: isHex(theme.accent_color) ? theme.accent_color : "#fff1f0", color: isHex(theme.brand_color) ? theme.brand_color : "#c8323c", borderRadius: radius }}>{t("Shop medicines")}</span>
          </div>
          <div className="flex gap-2">
            <span className="px-4 py-2 text-sm font-semibold" style={{ background: isHex(theme.brand_color) ? theme.brand_color : "#c8323c", color: "#fff", borderRadius: radius }}>{t("Add to cart")}</span>
            <span className="px-4 py-2 text-sm font-semibold border" style={{ color: isHex(theme.brand_color) ? theme.brand_color : "#c8323c", borderRadius: radius }}>{t("Details")}</span>
          </div>
        </div>
        {(!brandOk || !accentOk) && <p className="text-sm text-destructive" role="alert">{t("These colours make some text hard to read. Saving will be refused until the contrast is high enough.")}</p>}
      </section>

      <section className="bg-card rounded-xl border border-border p-5 space-y-4">
        <h2 className="font-semibold text-lg">{t("Search and sharing defaults")}</h2>
        <p className="text-xs text-muted-foreground">{t("Used on pages that have no title or description of their own, and in the card shown when the home page is shared.")}</p>
        <TextPair label="Default title (up to 70 characters)" value={seo} name="default_title" onChange={(p) => setSeo({ ...seo, ...p } as Seo)} errors={errors} path="seo" testId="seo-title" />
        <TextPair label="Default description (up to 160 characters)" value={seo} name="default_description" rows={2} onChange={(p) => setSeo({ ...seo, ...p } as Seo)} errors={errors} path="seo" />
        <ImageField label="Share picture (optional)" value={seo.share_image || null} onChange={(token) => setSeo({ ...seo, share_image: token ?? "" })} error={errors["seo.share_image"]} testId="share-image" />
      </section>

      <Button type="button" onClick={saveAll} disabled={saving || !dirty} data-testid="save-theme">
        {saving ? <Loader2 className="h-4 w-4 mr-2 animate-spin" /> : <Save className="h-4 w-4 mr-2" />}
        {t("Save draft")}
      </Button>
    </div>
  );
}
