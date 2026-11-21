import { siteUrl } from "@/lib/site";
import { sitemapIndex, xml } from "@/lib/sitemapXml";

export const dynamic = "force-dynamic";

/**
 * The sitemap INDEX. It always lists the main sitemap (home, medicine list, reviewed content pages, shop products). The Medicine directory
 * files (5,000 addresses each) are listed ONLY while the directory is switched on AND an Admin marked it verified; until then the directory
 * has no sitemap and its pages are noindex.
 */
export async function GET() {
  const base = siteUrl();
  const files = [`${base}/sitemap-main.xml`];
  const apiBase = (process.env.API_URL || process.env.API_PROXY_TARGET || "http://127.0.0.1:8000").replace(/\/$/, "");
  try {
    const res = await fetch(`${apiBase}/api/public/directory/sitemap`, { headers: { Accept: "application/json" }, cache: "no-store" });
    const info = res.ok ? ((await res.json()) as { indexable: boolean; chunks: number }) : null;
    if (info?.indexable) for (let i = 0; i < info.chunks; i++) files.push(`${base}/sitemap-directory/${i}.xml`);
  } catch {
    // the directory sitemap is simply left out when the API cannot be reached
  }

  return xml(sitemapIndex(files));
}
