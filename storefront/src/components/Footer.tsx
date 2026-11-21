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
          <nav className="flex flex-col gap-1" data-testid="footer-pages">
            {menu.map((m, i) => (
              <span key={i} className="flex flex-col gap-1">
                <FooterLink href={m.url}>{menuLabel(m.label, lang, t)}</FooterLink>
                {m.children?.map((c, j) => (
                  <span key={j} className="pl-3"><FooterLink href={c.url}>{menuLabel(c.label, lang, t)}</FooterLink></span>
                ))}
              </span>
            ))}
          </nav>
          <div className="pt-2">
            <OpeningHours shop={shop} />
          </div>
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
