import type { MetadataRoute } from "next";
import { serverGet } from "@/lib/api";
import type { Page, Product } from "@/lib/types";

export const dynamic = "force-dynamic";

export default async function sitemap(): Promise<MetadataRoute.Sitemap> {
  const base = (process.env.NEXT_PUBLIC_SITE_URL || "http://localhost:3001").replace(/\/$/, "");
  const entries: MetadataRoute.Sitemap = ["", "/products", "/about", "/contact"].map((p) => ({ url: `${base}${p}` }));

  // Every product page that is listed in the store (the API pages through them).
  for (let page = 1; page <= 200; page++) {
    const res = await serverGet<Page<Product>>("products", { page, per_page: 48 });
    if (!res) break;
    for (const p of res.data) entries.push({ url: `${base}/products/${p.id}` });
    if (page >= res.last_page) break;
  }

  return entries;
}
