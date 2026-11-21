import type { Metadata } from "next";
import { dirGet, type DirHome } from "@/lib/directory";
import { dirRobots, loadDir } from "@/lib/directoryServer";
import { DirHomeView, DirUnavailable } from "@/components/directory/DirViews";

export async function generateMetadata(): Promise<Metadata> {
  const { cfg } = await loadDir();

  return {
    title: cfg.enabled ? cfg.title || "Medicine directory" : "Medicine directory",
    description: cfg.enabled ? (cfg.intro || "A to Z reference of medicines, generics and brands.").slice(0, 160) : undefined,
    alternates: { canonical: "/directory" },
    robots: dirRobots(cfg),
  };
}

export default async function DirectoryHomePage() {
  const { lang, cfg } = await loadDir();
  if (!cfg.enabled) return <DirUnavailable />;
  const home = (await dirGet<DirHome>("home", undefined, lang)) ?? { letters: [], popular_generics: [] };

  return <DirHomeView cfg={cfg} home={home} />;
}
