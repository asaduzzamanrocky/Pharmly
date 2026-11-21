import { notFound } from "next/navigation";
import { siteUrl } from "@/lib/site";
import { urlset, xml } from "@/lib/sitemapXml";

export const dynamic = "force-dynamic";

/** One chunk of the Medicine directory sitemap (/sitemap-directory/0.xml, 1.xml ...). 404 until the directory is on AND verified. Never lists a controlled medicine: the API does not return one. */
export async function GET(_req: Request, { params }: { params: Promise<{ file: string }> }) {
  const { file } = await params;
  const m = /^(\d{1,4})\.xml$/.exec(file);
  if (!m) notFound();

  const apiBase = (process.env.API_URL || process.env.API_PROXY_TARGET || "http://127.0.0.1:8000").replace(/\/$/, "");
  let paths: { path: string }[] | null = null;
  try {
    const res = await fetch(`${apiBase}/api/public/directory/sitemap/${Number(m[1])}`, { headers: { Accept: "application/json" }, cache: "no-store" });
    paths = res.ok ? ((await res.json()) as { paths: { path: string }[] }).paths : null;
  } catch {
    paths = null;
  }
  if (!paths) notFound();
  const base = siteUrl();

  return xml(urlset(paths.map((p) => `${base}${p.path}`)));
}
