import type { Metadata } from "next";
import { dirGet, type DirPage } from "@/lib/directory";
import { dirRobots, loadDir } from "@/lib/directoryServer";
import { DirListView, DirUnavailable } from "@/components/directory/DirViews";

type Props = { searchParams: Promise<Record<string, string | string[] | undefined>> };

const one = (v: string | string[] | undefined) => (Array.isArray(v) ? v[0] : v) ?? "";

export async function generateMetadata(): Promise<Metadata> {
  const { cfg } = await loadDir();

  // search results are never indexed: they are endless combinations, not pages worth listing
  return { title: "Search the medicine directory", robots: dirRobots(cfg, true) };
}

export default async function DirectorySearchPage({ searchParams }: Props) {
  const sp = await searchParams;
  const { lang, cfg } = await loadDir();
  if (!cfg.enabled) return <DirUnavailable />;

  const query = { q: one(sp.q).slice(0, 80), form: one(sp.form), generic_id: one(sp.generic_id), brand_id: one(sp.brand_id) };
  const page = Math.min(Math.max(Number(one(sp.page)) || 1, 1), 2000);
  const empty: DirPage = { data: [], current_page: 1, last_page: 1, total: 0, per_page: 24 };
  const [list, forms] = await Promise.all([
    query.q.trim() ? dirGet<DirPage>("medicines", { ...query, page }, lang) : Promise.resolve(empty),
    dirGet<string[]>("forms", undefined, lang),
  ]);

  return <DirListView cfg={cfg} title={query.q ? `"${query.q}"` : "Search"} crumbs={[{ label: "Search" }]} list={list} base="/directory/search" query={Object.fromEntries(Object.entries(query).filter(([, v]) => v))} forms={forms ?? []} search />;
}
