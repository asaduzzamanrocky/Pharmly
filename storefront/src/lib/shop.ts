import type { ShopSettings } from "@/lib/types";

/** The shop name in the visitor's language: the Bangla name when the language is Bangla and the shop has entered one. */
export function shopName(shop: ShopSettings | null | undefined, lang: "en" | "bn"): string {
  if (!shop) return "PharmaFlow Pharmacy";
  return lang === "bn" && shop.shop_name_bn ? shop.shop_name_bn : shop.shop_name || "PharmaFlow Pharmacy";
}

export const DAY_KEYS = ["sat", "sun", "mon", "tue", "wed", "thu", "fri"] as const;
export type DayKey = (typeof DAY_KEYS)[number];

export interface HoursGroup {
  /** First and last day of a run of days with the same hours (Saturday to Thursday). */
  from: DayKey;
  to: DayKey;
  mode: "closed" | "24h" | "hours";
  open?: string;
  close?: string;
}

/** Runs of consecutive days with the same hours are joined: "Sat - Thu 09:00 - 21:00", "Fri closed". */
export function groupHours(hours: ShopSettings["opening_hours"] | undefined): HoursGroup[] {
  if (!hours) return [];
  const groups: HoursGroup[] = [];
  for (const d of DAY_KEYS) {
    const day = hours[d] ?? { mode: "closed" as const };
    const last = groups[groups.length - 1];
    const same = last && last.mode === day.mode && last.open === day.open && last.close === day.close;
    if (same) last.to = d;
    else groups.push({ from: d, to: d, mode: day.mode, open: day.open, close: day.close });
  }
  return groups;
}
