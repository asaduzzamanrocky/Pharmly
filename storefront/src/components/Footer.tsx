"use client";

import Link from "next/link";
import { useI18n } from "@/lib/i18n";
import { closesNextDay, groupHours, shopName, time12, type DayKey, type Range } from "@/lib/shop";
import type { ShopSettings } from "@/lib/types";
import ContactButtons from "@/components/ContactButtons";

const SOCIAL: [keyof NonNullable<ShopSettings["social"]>, string][] = [
  ["facebook", "Facebook"],
  ["instagram", "Instagram"],
  ["youtube", "YouTube"],
  ["tiktok", "TikTok"],
];

/** On every page. Everything here comes from the shop identity settings in the admin; the drug licence number is always shown. */
export default function Footer({ shop }: { shop: ShopSettings | null }) {
  const { t, lang, n } = useI18n();
  const groups = groupHours(shop?.opening_hours).filter(() => shop?.hours_filled);
  const dayName = (d: DayKey) => t(`day.${d}` as const);
  /** "9:00 AM - 2:00 PM", and for a range that runs past midnight "10:00 PM until 2:00 AM next day". */
  const range = (r: Range) => (closesNextDay(r) ? t("footer.untilNextDay", { open: n(time12(r.open)), close: n(time12(r.close)) }) : `${n(time12(r.open))} - ${n(time12(r.close))}`);

  return (
    <footer className="bg-primary text-primary-foreground/90 mt-10">
      <div className="max-w-6xl mx-auto px-4 py-6 grid gap-5 sm:grid-cols-3 text-sm">
        <div className="space-y-1">
          <p className="font-semibold text-primary-foreground" data-testid="footer-name">{shopName(shop, lang)}</p>
          {shop?.shop_address && <p>{shop.map_url ? <a href={shop.map_url} target="_blank" rel="noopener noreferrer" className="underline" data-testid="map-link">{shop.shop_address}</a> : shop.shop_address}</p>}
          {shop?.shop_phone && <p>{n(shop.shop_phone)}</p>}
          {shop?.shop_email && <p><a href={`mailto:${shop.shop_email}`} className="underline">{shop.shop_email}</a></p>}
          <ContactButtons shop={shop} className="pt-2" />
        </div>
        <div className="space-y-1">
          <nav className="flex flex-col gap-1">
            <Link href="/about" className="hover:underline">{t("nav.about")}</Link>
            <Link href="/contact" className="hover:underline">{t("nav.contact")}</Link>
            <Link href="/products" className="hover:underline">{t("nav.products")}</Link>
          </nav>
          {groups.length > 0 && (
            <div className="pt-2" data-testid="opening-hours">
              <p className="font-semibold text-primary-foreground">{t("footer.hours")}</p>
              {groups.map((g) => (
                <p key={g.from}>
                  {g.from === g.to ? dayName(g.from) : `${dayName(g.from)} - ${dayName(g.to)}`}:{" "}
                  {g.mode === "closed" ? t("footer.closed") : g.mode === "24h" ? t("footer.open24") : g.ranges.map(range).join(", ")}
                </p>
              ))}
            </div>
          )}
        </div>
        <div>
          <p data-testid="licence">
            {t("footer.licence")}: <b className="text-primary-foreground">{shop?.licence_no || "-"}</b>
          </p>
          {shop?.social && Object.keys(shop.social).length > 0 && (
            <p className="mt-2 flex flex-wrap gap-x-3" data-testid="social-links">
              {SOCIAL.filter(([k]) => shop.social?.[k]).map(([k, label]) => (
                <a key={k} href={shop.social?.[k]} target="_blank" rel="noopener noreferrer" className="underline">{label}</a>
              ))}
            </p>
          )}
          <p className="text-xs mt-2 text-primary-foreground/70">{t("footer.notAdvice")}</p>
        </div>
      </div>
    </footer>
  );
}
