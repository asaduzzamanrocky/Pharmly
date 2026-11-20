"use client";

import { useI18n } from "@/lib/i18n";
import { closesNextDay, groupHours, time12, type DayKey, type Range } from "@/lib/shop";
import type { ShopSettings } from "@/lib/types";

/** The opening hours as grouped lines: "Sat - Thu: 9:00 AM - 9:00 PM", "Fri: Closed", "10:00 PM until 2:00 AM next day". Shown in the footer and on the contact page. */
export default function OpeningHours({ shop, withTitle = true }: { shop: ShopSettings | null; withTitle?: boolean }) {
  const { t, n } = useI18n();
  if (!shop?.hours_filled) return null;
  const groups = groupHours(shop.opening_hours);
  const dayName = (d: DayKey) => t(`day.${d}` as const);
  /** "9:00 AM - 2:00 PM", and for a range that runs past midnight "10:00 PM until 2:00 AM next day". */
  const range = (r: Range) => (closesNextDay(r) ? t("footer.untilNextDay", { open: n(time12(r.open)), close: n(time12(r.close)) }) : `${n(time12(r.open))} - ${n(time12(r.close))}`);

  return (
    <div data-testid="opening-hours">
      {withTitle && <p className="font-semibold">{t("footer.hours")}</p>}
      {groups.map((g) => (
        <p key={g.from}>
          {g.from === g.to ? dayName(g.from) : `${dayName(g.from)} - ${dayName(g.to)}`}:{" "}
          {g.mode === "closed" ? t("footer.closed") : g.mode === "24h" ? t("footer.open24") : g.ranges.map(range).join(", ")}
        </p>
      ))}
    </div>
  );
}
