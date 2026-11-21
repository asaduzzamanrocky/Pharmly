import { ImageResponse } from "next/og";
import { serverGet } from "@/lib/api";
import { shopName } from "@/lib/shop";
import type { ShopSettings } from "@/lib/types";

export const alt = "Online pharmacy";
export const size = { width: 1200, height: 630 };
export const contentType = "image/png";
export const dynamic = "force-dynamic";

/** The share card (WhatsApp, Facebook): the shop name on the brand colour. No photo of any medicine. */
export default async function Image() {
  const shop = await serverGet<ShopSettings>("settings");
  return new ImageResponse(
    (
      <div style={{ width: "100%", height: "100%", display: "flex", flexDirection: "column", justifyContent: "center", padding: 80, background: "#003032", color: "white" }}>
        <div style={{ fontSize: 84, fontWeight: 700 }}>{shopName(shop, "en")}</div>
        <div style={{ fontSize: 38, marginTop: 24, opacity: 0.85 }}>Genuine medicines, delivered to your door</div>
      </div>
    ),
    size,
  );
}
