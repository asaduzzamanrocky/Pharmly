import type { OpeningDay, ShopSettings } from "@/lib/types";

/** The shop name in the visitor's language: the Bangla name when the language is Bangla and the shop has entered one. */
export function shopName(shop: ShopSettings | null | undefined, lang: "en" | "bn"): string {
  if (!shop) return "PharmaFlow Pharmacy";
  return lang === "bn" && shop.shop_name_bn ? shop.shop_name_bn : shop.shop_name || "PharmaFlow Pharmacy";
}

export const DAY_KEYS = ["sat", "sun", "mon", "tue", "wed", "thu", "fri"] as const;
export type DayKey = (typeof DAY_KEYS)[number];

export interface Range {
  open: string;
  close: string;
}

/** "14:05" -> "2:05 PM", "00:00" -> "12:00 AM". */
export function time12(hhmm: string): string {
  const [h, m] = hhmm.split(":").map(Number);
  const suffix = h >= 12 ? "PM" : "AM";
  return `${h % 12 === 0 ? 12 : h % 12}:${String(m).padStart(2, "0")} ${suffix}`;
}

/** A closing time that is not after the opening time means the shop closes after midnight, on the next day. */
export const closesNextDay = (r: Range) => r.close <= r.open;

export interface HoursGroup {
  /** First and last day of a run of days with the same hours (Saturday to Thursday). */
  from: DayKey;
  to: DayKey;
  mode: OpeningDay["mode"];
  ranges: Range[];
}

/** Runs of consecutive days with the same hours are joined: "Sat - Thu 9:00 AM - 9:00 PM", "Fri closed". */
export function groupHours(hours: ShopSettings["opening_hours"] | undefined): HoursGroup[] {
  if (!hours) return [];
  const groups: HoursGroup[] = [];
  for (const d of DAY_KEYS) {
    const day = hours[d] ?? { mode: "closed" as const };
    const ranges = day.mode === "hours" ? (day.ranges ?? []) : [];
    const last = groups[groups.length - 1];
    if (last && last.mode === day.mode && JSON.stringify(last.ranges) === JSON.stringify(ranges)) last.to = d;
    else groups.push({ from: d, to: d, mode: day.mode, ranges });
  }
  return groups;
}

const WEEKDAY: Record<string, DayKey> = { Sat: "sat", Sun: "sun", Mon: "mon", Tue: "tue", Wed: "wed", Thu: "thu", Fri: "fri" };

/** Day and minutes since midnight in the shop's timezone (Asia/Dhaka), whatever the visitor's own clock says. */
export function shopClock(now: Date, timeZone: string): { day: DayKey; minutes: number } {
  const parts = new Intl.DateTimeFormat("en-US", { timeZone, weekday: "short", hour: "2-digit", minute: "2-digit", hourCycle: "h23" }).formatToParts(now);
  const get = (type: string) => parts.find((p) => p.type === type)?.value ?? "";
  return { day: WEEKDAY[get("weekday")] ?? "sat", minutes: Number(get("hour")) * 60 + Number(get("minute")) };
}

const mins = (hhmm: string) => Number(hhmm.slice(0, 2)) * 60 + Number(hhmm.slice(3, 5));

/**
 * Is the shop open at this moment? Today's ranges count, and so does last night's range that runs past midnight (a Friday 10 PM to 2 AM range is
 * still open at 1 AM on Saturday).
 */
export function isOpenNow(hours: ShopSettings["opening_hours"] | undefined, now: Date, timeZone = "Asia/Dhaka"): boolean {
  if (!hours) return false;
  const { day, minutes } = shopClock(now, timeZone);
  const today = hours[day];
  if (today?.mode === "24h") return true;
  for (const r of today?.ranges ?? []) {
    const o = mins(r.open);
    const c = mins(r.close);
    if (c > o ? minutes >= o && minutes < c : minutes >= o) return true;
  }
  const yesterday = hours[DAY_KEYS[(DAY_KEYS.indexOf(day) + 6) % 7]];
  for (const r of yesterday?.mode === "hours" ? (yesterday.ranges ?? []) : []) {
    if (closesNextDay(r) && minutes < mins(r.close)) return true;
  }
  return false;
}
