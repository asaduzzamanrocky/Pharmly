import type { Metadata } from "next";
import { cookies } from "next/headers";
import { dirGet, type DirConfig } from "@/lib/directory";

/** The visitor's language (cookie) and the directory settings. `cfg.enabled` false means every page says "not available". */
export async function loadDir(): Promise<{ lang: "en" | "bn"; cfg: DirConfig }> {
  const lang = (await cookies()).get("lang")?.value === "bn" ? "bn" : "en";
  const cfg = (await dirGet<DirConfig>("config", undefined, lang)) ?? { enabled: false, indexable: false, requests_allowed: false };

  return { lang, cfg };
}

/** Directory pages are noindex until an Admin marks the directory verified; search pages and the unavailable page are never indexed. */
export function dirRobots(cfg: DirConfig, never = false): Metadata["robots"] {
  return never || !cfg.enabled || !cfg.indexable ? { index: false, follow: false } : { index: true, follow: true };
}
