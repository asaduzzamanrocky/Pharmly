"use client";

import { useI18n } from "@/lib/i18n";
import type { ShopSettings } from "@/lib/types";

/**
 * "Call" and "WhatsApp" buttons built from the shop's phone and WhatsApp number (Settings > Shop identity). A button that has no number is not shown.
 * The links are made by the API from validated Bangladesh numbers (tel:+880..., https://wa.me/880...).
 */
export default function ContactButtons({ shop, className = "", tone = "dark" }: { shop: ShopSettings | null; className?: string; tone?: "dark" | "light" }) {
  const { t } = useI18n();
  if (!shop || (!shop.phone_tel && !shop.whatsapp_link)) return null;

  const base = "inline-flex items-center gap-1.5 rounded-md px-3 py-1.5 text-sm font-semibold border";
  const call = tone === "dark" ? "border-white/40 text-primary-foreground hover:bg-white/10" : "border-primary/40 text-primary hover:bg-primary/5";
  const wa = tone === "dark" ? "bg-[#25D366] border-[#25D366] text-[#053b1c] hover:brightness-95" : "bg-[#25D366] border-[#25D366] text-[#053b1c] hover:brightness-95";

  return (
    <div className={`flex flex-wrap gap-2 ${className}`} data-testid="contact-buttons">
      {shop.phone_tel && (
        <a href={shop.phone_tel} className={`${base} ${call}`} data-testid="call-button" aria-label={`${t("contact.call")} ${shop.shop_phone}`}>
          {t("contact.call")}
        </a>
      )}
      {shop.whatsapp_link && (
        <a href={shop.whatsapp_link} target="_blank" rel="noopener noreferrer" className={`${base} ${wa}`} data-testid="whatsapp-button" aria-label={`${t("contact.whatsapp")} ${shop.whatsapp ?? ""}`}>
          {t("contact.whatsapp")}
        </a>
      )}
    </div>
  );
}
