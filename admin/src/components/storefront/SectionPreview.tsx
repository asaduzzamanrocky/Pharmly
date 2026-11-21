"use client";

import { useLang } from "@/lib/i18n";
import type { Settings, Theme } from "@/lib/storefront";

const plain = (s: unknown) => String(s ?? "").replace(/<[^>]*>/g, " ").replace(/\s+/g, " ").trim();

/**
 * A small, simplified picture of a section, so the owner sees roughly what a change does before saving. It is not the real storefront (use
 * Preview for that): no pictures, no live medicines.
 */
export default function SectionPreview({ type, settings, theme }: { type: string; settings: Settings; theme: Theme }) {
  const { t } = useLang();
  const box = "rounded-lg border border-dashed border-border p-3 text-xs space-y-1";
  const btn = (text: string) => (
    <span className="inline-block px-3 py-1 text-[11px] font-semibold" style={{ background: theme.brand_color, color: "#fff", borderRadius: theme.button_style === "square" ? 2 : 8 }}>{text || t("Button")}</span>
  );

  switch (type) {
    case "hero": {
      const s = settings.slides?.[0] ?? {};
      return (
        <div className="rounded-lg p-4 space-y-1" style={{ background: theme.brand_color, color: "#fff" }} data-testid="preview-hero">
          <p className="font-bold text-sm">{plain(s.title_en) || t("Headline")}</p>
          <p className="opacity-80 text-xs">{plain(s.subtext_en)}</p>
          {s.button_en && <span className="inline-block px-3 py-1 text-[11px] font-semibold" style={{ background: theme.accent_color, color: theme.brand_color, borderRadius: theme.button_style === "square" ? 2 : 8 }}>{plain(s.button_en)}</span>}
          {(settings.slides?.length ?? 0) > 1 && <p className="text-[10px] opacity-70">{t("{n} slides", { n: settings.slides.length })}</p>}
        </div>
      );
    }
    case "announcement":
      return <div className="rounded-md px-3 py-1.5 text-xs text-center" style={{ background: theme.accent_color, color: theme.brand_color }}>{plain(settings.text_en) || t("Announcement")}</div>;
    case "trust_strip":
      return (
        <div className={box}>
          {(settings.items ?? []).map((i: Settings, k: number) => <p key={k}><b>{plain(i.title_en)}</b> {plain(i.text_en)}</p>)}
        </div>
      );
    case "category_tiles":
      return <div className={box}><b>{plain(settings.title_en)}</b> {t("{n} category tiles", { n: (settings.tiles ?? []).length })}</div>;
    case "medicine_row":
      return <div className={box}><b>{plain(settings.title_en) || t("Medicine row")}</b> · {settings.source}{settings.source === "manual" ? ` (${(settings.medicine_ids ?? []).length})` : ""}</div>;
    case "request_banner":
      return <div className={box}><b>{plain(settings.title_en)}</b> {plain(settings.text_en)} {btn(plain(settings.button_en))}</div>;
    case "delivery_strip":
      return <div className={box}>{plain(settings.text_en)}</div>;
    case "text_block":
      return <div className={box}><b>{plain(settings.title_en)}</b> {plain(settings.body_en).slice(0, 160)}</div>;
    case "contact_hours":
      return <div className={box}><b>{plain(settings.title_en)}</b> {t("Phone, address and opening hours")}</div>;
    case "faq_list":
      return <div className={box}><b>{plain(settings.title_en)}</b> {t("{n} questions", { n: (settings.items ?? []).length })}</div>;
    case "promo_banner":
      return <div className={box}><b>{plain(settings.title_en)}</b> {plain(settings.text_en).slice(0, 80)} · {settings.image ? t("picture") : t("no picture")}</div>;
    case "callouts":
      return <div className={box}>{(settings.items ?? []).map((i: Settings, k: number) => <p key={k}><b>{plain(i.title_en)}</b> {btn(plain(i.button_en))}</p>)}</div>;
    case "form_tiles":
      return <div className={box}><b>{plain(settings.title_en)}</b> {(settings.tiles ?? []).map((x: Settings) => plain(x.label_en)).join(" · ")}</div>;
    default:
      return null;
  }
}
