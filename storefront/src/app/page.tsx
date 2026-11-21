import { cookies } from "next/headers";
import { serverGet } from "@/lib/api";
import { loadConfig } from "@/lib/config";
import type { ShopSettings } from "@/lib/types";
import Sections from "@/components/home/Sections";

/** The home page is whatever the published storefront config says (Storefront > Home page in the admin). Without a readable config the starter layout is shown. */
export default async function HomePage() {
  const lang = (await cookies()).get("lang")?.value === "bn" ? "bn" : "en";
  const { config } = await loadConfig(lang);
  const shop = await serverGet<ShopSettings>("settings", undefined, lang);
  // Facts only: nothing is invented. A field the shop has not filled in is left out.
  const social = Object.values(shop?.social ?? {}).filter((u): u is string => typeof u === "string" && /^https?:\/\//.test(u));
  const jsonLd = shop?.shop_name
    ? {
        "@context": "https://schema.org",
        "@type": "Pharmacy",
        name: shop.shop_name,
        ...(shop.shop_address ? { address: shop.shop_address } : {}),
        ...(shop.shop_phone ? { telephone: shop.shop_phone } : {}),
        ...(shop.shop_email ? { email: shop.shop_email } : {}),
        ...(shop.logo_url ? { image: shop.logo_url } : {}),
        ...(shop.map_url && /^https?:\/\//.test(shop.map_url) ? { hasMap: shop.map_url } : {}),
        ...(shop.licence_no ? { identifier: shop.licence_no } : {}),
        priceRange: "৳",
        currenciesAccepted: "BDT",
        ...(social.length ? { sameAs: social } : {}),
      }
    : null;
  return (
    <>
      {jsonLd && <script type="application/ld+json" dangerouslySetInnerHTML={{ __html: JSON.stringify(jsonLd).replace(/</g, "\\u003c") }} />}
      <Sections sections={config.sections} shop={shop} />
    </>
  );
}
