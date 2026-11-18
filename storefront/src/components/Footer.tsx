"use client";

import Link from "next/link";
import { useI18n } from "@/lib/i18n";
import type { ShopSettings } from "@/lib/types";

/** On every page. The drug licence number comes from the shop settings in the admin. */
export default function Footer({ shop }: { shop: ShopSettings | null }) {
  const { t } = useI18n();

  return (
    <footer className="bg-primary text-primary-foreground/90 mt-10">
      <div className="max-w-6xl mx-auto px-4 py-6 grid gap-4 sm:grid-cols-3 text-sm">
        <div>
          <p className="font-semibold text-primary-foreground">{shop?.shop_name ?? "PharmaFlow Pharmacy"}</p>
          {shop?.shop_address && <p>{shop.shop_address}</p>}
          {shop?.shop_phone && <p>{shop.shop_phone}</p>}
        </div>
        <nav className="flex flex-col gap-1">
          <Link href="/about" className="hover:underline">{t("nav.about")}</Link>
          <Link href="/contact" className="hover:underline">{t("nav.contact")}</Link>
          <Link href="/products" className="hover:underline">{t("nav.products")}</Link>
        </nav>
        <div>
          <p data-testid="licence">
            {t("footer.licence")}: <b className="text-primary-foreground">{shop?.licence_no || "-"}</b>
          </p>
          <p className="text-xs mt-2 text-primary-foreground/70">{t("footer.notAdvice")}</p>
        </div>
      </div>
    </footer>
  );
}
