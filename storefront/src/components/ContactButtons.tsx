"use client";

import { useEffect, useState } from "react";
import { useI18n } from "@/lib/i18n";
import { isOpenNow } from "@/lib/shop";
import type { ShopSettings } from "@/lib/types";

/**
 * "Call" and "WhatsApp" buttons built from the shop's phone and WhatsApp number (Settings > Shop identity), with "Open now" / "Closed now" from
 * the opening hours (in the shop's own timezone). A button that has no number is not shown. The links are made by the API from validated
 * Bangladesh numbers (tel:+880..., https://wa.me/880...).
 */
export default function ContactButtons({ shop, className = "", tone = "dark" }: { shop: ShopSettings | null; className?: string; tone?: "dark" | "light" }) {
  const { t } = useI18n();
  const [open, setOpen] = useState<boolean | null>(null);

  // after the page is drawn (the server cannot know the visitor's moment), then every minute
  useEffect(() => {
    if (!shop?.hours_filled) return;
    const update = () => setOpen(isOpenNow(shop.opening_hours, new Date(), shop.timezone || "Asia/Dhaka"));
    update();
    const id = setInterval(update, 60_000);
    return () => clearInterval(id);
  }, [shop?.hours_filled, shop?.opening_hours, shop?.timezone]);

  if (!shop || (!shop.phone_tel && !shop.whatsapp_link)) return null;

  const base = "inline-flex items-center gap-1.5 px-3 py-1.5 text-xs uppercase tracking-wider font-semibold border";
  const call = tone === "dark" ? "border-white/40 text-primary-foreground hover:bg-white/10" : "border-primary text-primary hover:bg-primary hover:text-primary-foreground";
  const wa = "bg-[#25D366] border-[#25D366] text-[#053b1c] hover:brightness-95";

  return (
    <div className={className} data-testid="contact-buttons">
      <div className="flex flex-wrap items-center gap-2">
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
        {open !== null && (
          <span className="text-xs font-semibold" data-testid="open-status" data-open={open ? "yes" : "no"}>
            <span aria-hidden className={`inline-block h-2 w-2 rounded-full mr-1 ${open ? "bg-[#25D366]" : "bg-red-400"}`} />
            {open ? t("hours.openNow") : t("hours.closedNow")}
          </span>
        )}
      </div>
    </div>
  );
}
