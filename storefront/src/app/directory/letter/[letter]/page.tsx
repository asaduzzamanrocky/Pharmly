import type { Metadata } from "next";
import { notFound } from "next/navigation";
import { dirGet, type DirPage } from "@/lib/directory";
import { dirRobots, loadDir } from "@/lib/directoryServer";
import { DirListView, DirUnavailable } from "@/components/directory/DirViews";

type Props = { params: Promise<{ letter: string }>; searchParams: Promise<Record<string, string | string[] | undefined>> };

const one = (v: string | string[] | undefined) => (Array.isArray(v) ? v[0] : v) ?? "";
const valid = (l: string) => /^[a-z]$/.test(l) || l === "other";

export async function generateMetadata({ params, searchParams }: Props): Promise<Metadata> {
  const { letter } = await params;
  const sp = await searchParams;
  const { cfg } = await loadDir();
  const L = letter === "other" ? "#" : letter.toUpperCase();
  // a filtered or deeper page is a view of the same list: it points at the plain letter page and is not indexed itself
  const plain = !one(sp.form) && !one(sp.generic_id) && !one(sp.brand_id) && !one(sp.page);

  return { title: `Medicines starting with ${L}`, description: `Medicines, brands and generics starting with ${L}.`, alternates: { canonical: `/directory/letter/${letter}` }, robots: dirRobots(cfg, !plain) };
}

export default async function DirectoryLetterPage({ params, searchParams }: Props) {
  const { letter: raw } = await params;
  const letter = raw.toLowerCase();
  if (!valid(letter)) notFound();
  const sp = await searchParams;
  const { lang, cfg } = await loadDir();
  if (!cfg.enabled) return <DirUnavailable />;

  const query = { form: one(sp.form), generic_id: one(sp.generic_id), brand_id: one(sp.brand_id) };
  const page = Math.min(Math.max(Number(one(sp.page)) || 1, 1), 2000);
  const [list, forms] = await Promise.all([dirGet<DirPage>("medicines", { letter, ...query, page }, lang), dirGet<string[]>("forms", undefined, lang)]);
  const L = letter === "other" ? "#" : letter.toUpperCase();

  return <DirListView cfg={cfg} title={L} crumbs={[{ label: L }]} list={list} base={`/directory/letter/${letter}`} query={Object.fromEntries(Object.entries(query).filter(([, v]) => v))} forms={forms ?? []} />;
}
