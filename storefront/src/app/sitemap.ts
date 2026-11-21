import type { MetadataRoute } from "next";
import { serverGet } from "@/lib/api";
import { siteUrl } from "@/lib/site";
import type { Page, PageLink, Product } from "@/lib/types";

export const dynamic = "force-dynamic";

/**
 * Public pages only: home, the medicine list, the content pages an Admin has reviewed, and the product pages the API lists.
 * The API never lists controlled medicines or medicines held by the catalogue-review gate, so they cannot appear here.
 * Never carts, accounts, orders, tracking, prescriptions or requests.
 */
export default async function sitemap(): Promise<MetadataRoute.Sitemap> {
  const base = siteUrl();
  const entries: MetadataRoute.Sitemap = ["", "/products"].map((p) => ({ url: `${base}${p}` }));

  const pages = (await serverGet<(PageLink & { indexable?: boolean })[]>("pages")) ?? [];
  for (const p of pages) if (p.indexable) entries.push({ url: `${base}/${p.slug}` });

  for (let page = 1; page <= 100; page++) {
    const res = await serverGet<Page<Product>>("products", { page, per_page: 48 });
    if (!res) break;
    for (const p of res.data) if (!p.controlled) entries.push({ url: `${base}/products/${p.id}` });
    if (page >= res.last_page) break;
  }

  return entries;
}
