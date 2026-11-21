"use client";

import { useCallback, useEffect, useState } from "react";
import { toast } from "sonner";
import { api } from "@/lib/api";
import { useLang } from "@/lib/i18n";
import { describeError } from "@/lib/useResource";

/** Settings of a section: the fields differ per type (see the API's SectionTypes), so they are read by name. */
// eslint-disable-next-line @typescript-eslint/no-explicit-any
export type Settings = { [key: string]: any };

export interface Section {
  id?: number;
  type: string;
  label?: string;
  enabled: boolean;
  settings: Settings;
}

export interface MenuItem {
  label_en: string;
  label_bn: string;
  url: string;
  children: MenuItem[];
}

export interface Warning {
  kind: "bangla_missing" | "alt_missing";
  where: string;
  message: string;
}

export interface Theme {
  brand_color: string;
  accent_color: string;
  button_style: "square" | "rounded";
  font_scale: number;
  /** A Lottie animation from the brand library (empty cart, order confirmation), or "none". */
  animation?: string;
}

export interface Seo {
  default_title_en: string;
  default_title_bn: string;
  default_description_en: string;
  default_description_bn: string;
  share_image: string;
}

export interface Draft {
  id: number;
  status: string;
  is_sample: boolean;
  theme: Theme;
  seo: Seo;
  sections: Section[];
  menus: { header: MenuItem[]; footer: MenuItem[] };
  warnings: Warning[];
  section_types: { type: string; label: string }[];
  icons: string[];
  has_changes: boolean;
  live_is_sample: boolean;
}

export interface VersionRow {
  id: number;
  status: "published" | "archived";
  is_sample: boolean;
  note: string | null;
  published_at: string | null;
  published_by: string | null;
}

/** The draft from the API, and a way to save part of it (sections, menus, theme, seo). Errors are shown as a toast and returned as field messages. */
export function useStorefrontDraft() {
  const { t } = useLang();
  const [draft, setDraft] = useState<Draft | null>(null);
  const [saving, setSaving] = useState(false);

  const reload = useCallback(async () => {
    try {
      setDraft(await api.get<Draft>("/api/storefront/draft"));
    } catch (e) {
      toast.error(describeError(e).message);
    }
  }, []);

  useEffect(() => {
    const id = setTimeout(reload, 0);
    return () => clearTimeout(id);
  }, [reload]);

  /** Saves part of the draft. Returns the field errors when the server refused (nothing is saved then), or null when it worked. */
  async function save(part: Partial<Pick<Draft, "sections" | "menus" | "theme" | "seo">>): Promise<Record<string, string> | null> {
    setSaving(true);
    try {
      setDraft(await api.put<Draft>("/api/storefront/draft", part));
      // the response of PUT has no has_changes / live_is_sample: ask again
      await reload();
      toast.success(t("Draft saved"));
      return null;
    } catch (e) {
      const d = describeError(e);
      toast.error(d.message);
      return d.fields ?? {};
    } finally {
      setSaving(false);
    }
  }

  return { draft, setDraft, reload, save, saving };
}

/** The fields a new section starts with. */
export function blankSettings(type: string): Settings {
  const pair = (name: string) => ({ [`${name}_en`]: "", [`${name}_bn`]: "" });
  switch (type) {
    case "hero":
      return { slides: [{ ...pair("title"), ...pair("subtext"), ...pair("button"), link: "/products", image: null }] };
    case "announcement":
      return { ...pair("text"), link: "", start_date: "", end_date: "" };
    case "trust_strip":
      return { items: [{ icon: "badge-check", ...pair("title"), ...pair("text") }] };
    case "category_tiles":
      return { ...pair("title"), tiles: [] };
    case "medicine_row":
      return { ...pair("title"), source: "newest", limit: 8, medicine_ids: [], category_id: null, brand_id: null };
    case "request_banner":
      return { ...pair("title"), ...pair("text"), ...pair("button") };
    case "delivery_strip":
      return { ...pair("text") };
    case "text_block":
      return { ...pair("title"), body_en: "", body_bn: "" };
    case "contact_hours":
      return { ...pair("title") };
    case "faq_list":
      return { ...pair("title"), items: [{ ...pair("q"), a_en: "", a_bn: "" }] };
    case "promo_banner":
      return { ...pair("title"), ...pair("text"), ...pair("button"), link: "", image: null, align: "left" };
    case "callouts":
      return { items: [{ icon: "package", ...pair("title"), ...pair("text"), ...pair("button"), link: "" }] };
    case "form_tiles":
      return { ...pair("title"), tiles: [{ form: "Tablet", ...pair("label"), image: null }] };
    default:
      return {};
  }
}

/** WCAG contrast ratio of two #rrggbb colours (the same rule the server enforces). */
export function contrast(a: string, b: string): number {
  const lum = (hex: string) => {
    const [r, g, bl] = [1, 3, 5].map((i) => {
      const c = parseInt(hex.slice(i, i + 2), 16) / 255;
      return c <= 0.03928 ? c / 12.92 : ((c + 0.055) / 1.055) ** 2.4;
    });
    return 0.2126 * r + 0.7152 * g + 0.0722 * bl;
  };
  const la = lum(a);
  const lb = lum(b);
  return (Math.max(la, lb) + 0.05) / (Math.min(la, lb) + 0.05);
}

export const isHex = (v: string) => /^#[0-9a-fA-F]{6}$/.test(v);
