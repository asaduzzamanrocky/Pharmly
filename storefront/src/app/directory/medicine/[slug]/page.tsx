import type { Metadata } from "next";
import { notFound, permanentRedirect } from "next/navigation";
import { dirGet, idFromSlug, type DirMedicine } from "@/lib/directory";
import { dirRobots, loadDir } from "@/lib/directoryServer";
import { siteUrl } from "@/lib/site";
import { DirMedicineView, DirUnavailable } from "@/components/directory/DirViews";

type Props = { params: Promise<{ slug: string }> };

const plain = (html: string) => html.replace(/<[^>]*>/g, " ").replace(/\s+/g, " ").trim();

export async function generateMetadata({ params }: Props): Promise<Metadata> {
  const { slug } = await params;
  const { lang, cfg } = await loadDir();
  const id = idFromSlug(slug);
  const m = cfg.enabled && id ? await dirGet<DirMedicine>(`medicines/${id}`, undefined, lang) : null;
  // A controlled or hidden medicine is a plain 404 (see the page); it is never described here.
  if (!m) return { title: "Medicine directory", robots: { index: false, follow: false } };
  const overview = m.description?.sections.find((s) => s.key === "overview")?.html;

  return {
    title: `${m.name} ${m.strength ?? ""} ${m.dosage_form ?? ""}`.replace(/\s+/g, " ").trim(),
    // Only facts we have: the reviewed overview, otherwise the catalogue facts. Nothing is claimed about effects.
    description: (overview ? plain(overview) : [m.name, m.strength, m.dosage_form, m.generic ? `(${m.generic.name})` : "", m.manufacturer ? `by ${m.manufacturer}` : ""].filter(Boolean).join(" ")).slice(0, 160),
    alternates: { canonical: `/directory/medicine/${m.slug}` },
    robots: dirRobots(cfg),
  };
}

export default async function DirectoryMedicinePage({ params }: Props) {
  const { slug } = await params;
  const { lang, cfg } = await loadDir();
  if (!cfg.enabled) return <DirUnavailable />;
  const id = idFromSlug(slug);
  const m = id ? await dirGet<DirMedicine>(`medicines/${id}`, undefined, lang) : null;
  if (!m) notFound();
  if (slug !== m.slug) permanentRedirect(`/directory/medicine/${m.slug}`);

  const base = siteUrl();
  // schema.org Drug with the fields we really have (no claims about use or effects), and breadcrumbs. Only when the pages may be indexed.
  const drug = {
    "@context": "https://schema.org",
    "@type": "Drug",
    name: m.name,
    ...(m.generic ? { nonProprietaryName: m.generic.name, activeIngredient: m.generic.name } : {}),
    ...(m.dosage_form ? { dosageForm: m.dosage_form } : {}),
    ...(m.strength ? { availableStrength: { "@type": "DrugStrength", strengthValue: m.strength } } : {}),
    ...(m.manufacturer ? { manufacturer: { "@type": "Organization", name: m.manufacturer } } : {}),
    ...(m.facts.requires_prescription ? { prescriptionStatus: "https://schema.org/PrescriptionOnly" } : {}),
  };
  const crumbs = {
    "@context": "https://schema.org",
    "@type": "BreadcrumbList",
    itemListElement: [
      { "@type": "ListItem", position: 1, name: cfg.title || "Medicine directory", item: `${base}/directory` },
      ...(m.generic?.slug ? [{ "@type": "ListItem", position: 2, name: m.generic.name, item: `${base}/directory/generic/${m.generic.slug}` }] : []),
      { "@type": "ListItem", position: m.generic?.slug ? 3 : 2, name: m.name, item: `${base}/directory/medicine/${m.slug}` },
    ],
  };
  const ld = (o: object) => JSON.stringify(o).replace(/</g, "\\u003c");

  return (
    <>
      {cfg.indexable && (
        <>
          <script type="application/ld+json" dangerouslySetInnerHTML={{ __html: ld(drug) }} />
          <script type="application/ld+json" dangerouslySetInnerHTML={{ __html: ld(crumbs) }} />
        </>
      )}
      <DirMedicineView cfg={cfg} m={m} />
    </>
  );
}
