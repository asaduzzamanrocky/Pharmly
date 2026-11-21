import type { CfgImage, MedicineDescription } from "@/lib/types";

/** The public Medicine directory API (GET /api/public/directory/*). Read-only, information only. */

export interface DirConfig {
  enabled: boolean;
  indexable: boolean;
  requests_allowed: boolean;
  title?: string;
  intro?: string;
  disclaimer?: string;
  hero?: CfgImage | null;
  show_prices?: boolean;
  sections?: Record<string, boolean>;
}

export interface DirPrice {
  per_unit: string;
  per_strip: string | null;
  note: string;
}

export interface DirGenericRef {
  id: number | null;
  slug: string | null;
  name: string;
}

export interface DirRow {
  id: number;
  slug: string;
  name: string;
  generic: DirGenericRef | null;
  strength: string | null;
  dosage_form: string | null;
  manufacturer: string | null;
  pack: string | null;
  in_stock: boolean;
  in_shop: boolean;
  price?: DirPrice;
}

export interface DirPage {
  data: DirRow[];
  current_page: number;
  last_page: number;
  total: number;
  per_page: number;
}

export interface DirHome {
  letters: { letter: string; count: number }[];
  popular_generics: { id: number; slug: string; name: string; medicines: number }[];
}

export interface DirMedicine extends DirRow {
  facts: { manufacturer: string | null; pack_details: string | null; units_per_strip: number; strips_per_box: number; requires_prescription: boolean; dgda_reg_no: string | null };
  drug_class: string | null;
  description: MedicineDescription | null;
  other_brands: { id: number; slug: string; name: string; strength: string | null; dosage_form: string | null; manufacturer: string | null }[];
  alternatives: { id: number; name: string; strength: string | null; dosage_form: string | null; brand: string | null; alt_level: number }[];
  alternatives_note: string | null;
  can_request: boolean;
}

export interface DirGeneric {
  id: number;
  slug: string;
  name: string;
  drug_class: string | null;
  strengths: string[];
  forms: string[];
  brand_count: number;
  medicine_count: number;
  description: MedicineDescription | null;
  medicines: DirRow[];
}

type Query = Record<string, string | number | null | undefined>;

function qs(query?: Query): string {
  const p = new URLSearchParams();
  for (const [k, v] of Object.entries(query ?? {})) if (v !== undefined && v !== null && v !== "") p.set(k, String(v));
  return p.toString() ? `?${p}` : "";
}

/** For server components: a public directory endpoint straight from Laravel, cached for seconds (never a medicine or generic page). null when it is not available (off, hidden, unknown). */
export async function dirGet<T>(path: string, query?: Query, lang: "en" | "bn" = "en"): Promise<T | null> {
  // A medicine or generic page is NEVER cached here: a medicine that became controlled must be a 404 at once. Settings and lists refresh within
  // 10 seconds (the API answers from its own one-minute cache, which it drops the moment anything changes) and the API also tells us at once.
  const live = /^(medicines|generics)\/\d+$/.test(path);
  const base = (process.env.API_URL || process.env.API_PROXY_TARGET || "http://127.0.0.1:8000").replace(/\/$/, "");
  try {
    const res = await fetch(`${base}/api/public/directory/${path}${qs({ ...query, lang })}`, { headers: { Accept: "application/json" }, ...(live ? { cache: "no-store" as const } : { next: { revalidate: 10, tags: ["directory"] } }) });

    return res.ok ? ((await res.json()) as T) : null;
  } catch {
    return null;
  }
}

/** For the browser (as-you-type suggestions, filter lookups): same origin, proxied by Next.js. */
export async function dirFetch<T>(path: string, query?: Query, signal?: AbortSignal): Promise<T | null> {
  try {
    const lang = /(?:^|; )lang=(bn|en)/.exec(document.cookie)?.[1];
    const res = await fetch(`/api/public/directory/${path}${qs({ ...query, lang })}`, { headers: { Accept: "application/json" }, signal });

    return res.ok ? ((await res.json()) as T) : null;
  } catch {
    return null;
  }
}

export const LETTERS = "ABCDEFGHIJKLMNOPQRSTUVWXYZ".split("");

/** The id at the start of "123-napa-500-mg", or null. */
export function idFromSlug(slug: string): number | null {
  const m = /^(\d+)(?:-|$)/.exec(slug);

  return m ? Number(m[1]) : null;
}

export const letterPath = (letter: string) => `/directory/letter/${letter === "#" ? "other" : letter.toLowerCase()}`;
