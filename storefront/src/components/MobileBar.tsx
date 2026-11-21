"use client";

import Link from "next/link";
import { useCart } from "@/lib/cart";
import { useI18n } from "@/lib/i18n";
import { useCartDrawer } from "@/components/CartDrawer";
import { useShop } from "@/lib/useShop";

const ICONS = {
  search: "M11 19a8 8 0 100-16 8 8 0 000 16zM21 21l-4.3-4.3",
  grid: "M4 4h6v6H4zM14 4h6v6h-6zM4 14h6v6H4zM14 14h6v6h-6z",
  bag: "M5 8h14l-1 12H6zM9 8V6a3 3 0 016 0v2",
  chat: "M4 5h16v11H9l-5 4z",
};

function Glyph({ d }: { d: string }) {
  return (
    <svg viewBox="0 0 24 24" className="h-6 w-6" fill="none" stroke="currentColor" strokeWidth="1.8" strokeLinecap="round" strokeLinejoin="round" aria-hidden="true">
      <path d={d} />
    </svg>
  );
}

/**
 * On a phone: a bar fixed to the bottom with the four things people reach for: search, the medicine list (categories and filters), the cart and the
 * pharmacy (WhatsApp, else the phone). Large touch targets; hidden from a tablet up. The page has room at the bottom so the bar never covers content.
 */
export default function MobileBar() {
  const { t, n } = useI18n();
  const { count } = useCart();
  const { show } = useCartDrawer();
  const shop = useShop();
  const contact = shop?.whatsapp_link ?? shop?.phone_tel ?? null;
  const item = "flex flex-col items-center justify-center gap-0.5 min-h-14 flex-1 text-[11px] font-semibold text-[#2b2b2b] hover:text-[var(--brand)]";

  return (
    <nav className="md:hidden fixed bottom-0 inset-x-0 z-30 bg-white border-t border-[var(--line)] flex" aria-label={t("nav.bottom")} data-testid="mobile-bar">
      <Link href="/products?focus=search" className={item} data-testid="mbar-search"><Glyph d={ICONS.search} />{t("nav.search")}</Link>
      <Link href="/products" className={item} data-testid="mbar-categories"><Glyph d={ICONS.grid} />{t("nav.categories")}</Link>
      <button type="button" onClick={show} className={`${item} relative`} aria-label={t("nav.cart")} data-testid="mbar-cart">
        <Glyph d={ICONS.bag} />
        {t("nav.cart")}
        {count > 0 && <span className="absolute top-1 left-1/2 ml-2 min-w-5 h-5 px-1 rounded-full bg-[var(--brand)] text-[var(--brand-contrast)] text-[11px] font-bold flex items-center justify-center">{n(count)}</span>}
      </button>
      {contact && (
        <a href={contact} className={item} {...(contact.startsWith("http") ? { target: "_blank", rel: "noopener noreferrer" } : {})} data-testid="mbar-contact"><Glyph d={ICONS.chat} />{shop?.whatsapp_link ? t("contact.whatsapp") : t("contact.call")}</a>
      )}
    </nav>
  );
}
