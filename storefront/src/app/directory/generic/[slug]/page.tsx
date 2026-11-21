import type { Metadata } from "next";
import { notFound, permanentRedirect } from "next/navigation";
import { dirGet, idFromSlug, type DirGeneric } from "@/lib/directory";
import { dirRobots, loadDir } from "@/lib/directoryServer";
import { siteUrl } from "@/lib/site";
import { DirGenericView, DirUnavailable } from "@/components/directory/DirViews";

type Props = { params: Promise<{ slug: string }> };

export async function generateMetadata({ params }: Props): Promise<Metadata> {
  const { slug } = await params;
  const { lang, cfg } = await loadDir();
  const id = idFromSlug(slug);
  const g = cfg.enabled && id ? await dirGet<DirGeneric>(`generics/${id}`, undefined, lang) : null;
  if (!g) return { title: "Medicine directory", robots: { index: false, follow: false } };

  return {
    title: `${g.name}: brands, strengths and forms`,
    description: `${g.name}${g.drug_class ? ` (${g.drug_class})` : ""}. ${g.brand_count} brands, strengths ${g.strengths.slice(0, 4).join(", ")}.`.slice(0, 160),
    alternates: { canonical: `/directory/generic/${g.slug}` },
    robots: dirRobots(cfg),
  };
}

export default async function DirectoryGenericPage({ params }: Props) {
  const { slug } = await params;
  const { lang, cfg } = await loadDir();
  if (!cfg.enabled) return <DirUnavailable />;
  const id = idFromSlug(slug);
  const g = id ? await dirGet<DirGeneric>(`generics/${id}`, undefined, lang) : null;
  if (!g) notFound();
  if (slug !== g.slug) permanentRedirect(`/directory/generic/${g.slug}`);

  const base = siteUrl();
  const crumbs = {
    "@context": "https://schema.org",
    "@type": "BreadcrumbList",
    itemListElement: [
      { "@type": "ListItem", position: 1, name: cfg.title || "Medicine directory", item: `${base}/directory` },
      { "@type": "ListItem", position: 2, name: g.name, item: `${base}/directory/generic/${g.slug}` },
    ],
  };

  return (
    <>
      {cfg.indexable && <script type="application/ld+json" dangerouslySetInnerHTML={{ __html: JSON.stringify(crumbs).replace(/</g, "\\u003c") }} />}
      <DirGenericView cfg={cfg} g={g} />
    </>
  );
}
