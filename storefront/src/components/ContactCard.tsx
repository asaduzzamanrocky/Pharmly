"use client";

import { useI18n } from "@/lib/i18n";
import type { ShopSettings } from "@/lib/types";
import ContactButtons from "@/components/ContactButtons";
import OpeningHours from "@/components/OpeningHours";

/** Live contact details for the contact page: address with the map link, the Call and WhatsApp buttons, email and the opening hours. */
export default function ContactCard({ shop }: { shop: ShopSettings | null }) {
  const { t, n } = useI18n();
  if (!shop) return null;
  return (
    <div className="border-t border-border pt-4 space-y-3 text-sm" data-testid="contact-card">
      {shop.shop_address && (
        <p>
          <b>{t("contact.visit")}:</b> {shop.map_url ? <a href={shop.map_url} target="_blank" rel="noopener noreferrer" className="underline text-accent">{shop.shop_address}</a> : shop.shop_address}
        </p>
      )}
      {shop.shop_phone && (
        <p>
          <b>{t("contact.call")}:</b> {n(shop.shop_phone)}
        </p>
      )}
      {shop.shop_email && (
        <p>
          <b>Email:</b> <a href={`mailto:${shop.shop_email}`} className="underline text-accent">{shop.shop_email}</a>
        </p>
      )}
      <ContactButtons shop={shop} tone="light" />
      <OpeningHours shop={shop} />
    </div>
  );
}
