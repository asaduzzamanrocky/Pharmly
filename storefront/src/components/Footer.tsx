"use client";

import Link from "next/link";
import { useI18n } from "@/lib/i18n";
import { shopName } from "@/lib/shop";
import type { CfgMenuItem, ShopSettings } from "@/lib/types";
import { menuLabel } from "@/lib/menu";
import ContactButtons from "@/components/ContactButtons";
import OpeningHours from "@/components/OpeningHours";

const SOCIAL: [keyof NonNullable<ShopSettings["social"]>, string][] = [
  ["facebook", "Facebook"],
  ["instagram", "Instagram"],
  ["youtube", "YouTube"],
  ["tiktok", "TikTok"],
];

function FooterLink({ href, children }: { href: string; children: React.ReactNode }) {
  return /^\//.test(href) ? (
    <Link href={href} className="hover:underline">{children}</Link>
  ) : (
    <a href={href} className="hover:underline" rel="noopener noreferrer">{children}</a>
  );
}

/** On every page. Everything here comes from the shop identity settings and the content pages in the admin; the drug licence number is always shown. */
export default function Footer({ shop, menu }: { shop: ShopSettings | null; menu: CfgMenuItem[] }) {
  const { t, lang, n } = useI18n();

  return (
    <footer className="mt-12 bg-[var(--surface)] border-t border-[var(--line)] text-sm" data-testid="site-footer">
      <div className="container-x py-10 grid gap-8 sm:grid-cols-2 lg:grid-cols-4">
        <div className="space-y-1.5">
          <p className="caps text-[#2b2b2b]" data-testid="footer-name">{shopName(shop, lang)}</p>
          {shop?.shop_address && <p>{shop.map_url ? <a href={shop.map_url} target="_blank" rel="noopener noreferrer" className="underline" data-testid="map-link">{shop.shop_address}</a> : shop.shop_address}</p>}
          {shop?.shop_phone && <p>{n(shop.shop_phone)}</p>}
          {shop?.shop_email && <p><a href={`mailto:${shop.shop_email}`} className="underline">{shop.shop_email}</a></p>}
          <ContactButtons shop={shop} className="pt-2" tone="light" />
        </div>
        <div className="space-y-1.5">
          <p className="caps text-[#2b2b2b]">{t("nav.menu")}</p>
          <nav className="flex flex-col gap-1.5" data-testid="footer-pages">
            {menu.map((m, i) => (
              <span key={i} className="flex flex-col gap-1">
                <FooterLink href={m.url}>{menuLabel(m.label, lang, t)}</FooterLink>
                {m.children?.map((c, j) => (
                  <span key={j} className="pl-3"><FooterLink href={c.url}>{menuLabel(c.label, lang, t)}</FooterLink></span>
                ))}
              </span>
            ))}
          </nav>
        </div>
        <div className="space-y-1.5">
          <OpeningHours shop={shop} />
        </div>
        <div className="space-y-2">
          <p data-testid="licence">
            {t("footer.licence")}: <b className="text-[#2b2b2b]">{shop?.licence_no || "-"}</b>
          </p>
          <p className="text-xs text-[var(--ink-soft)]">{t("footer.notAdvice")}</p>
          <p className="text-xs text-[var(--ink-soft)]" data-testid="footer-rx-notice">{t("footer.rxNotice")}</p>
          <p className="text-xs text-[var(--ink-soft)]" data-testid="footer-delivery-notice">{t("footer.deliveryNotice")} <Link href="/delivery-information" className="underline">{t("footer.deliveryLink")}</Link></p>
          {shop?.social && Object.keys(shop.social).length > 0 && (
            <p className="flex flex-wrap gap-x-3" data-testid="social-links">
              {SOCIAL.filter(([k]) => shop.social?.[k]).map(([k, label]) => (
                <a key={k} href={shop.social?.[k]} target="_blank" rel="noopener noreferrer" className="underline">{label}</a>
              ))}
            </p>
          )}
        </div>
      </div>
    </footer>
  );
}
