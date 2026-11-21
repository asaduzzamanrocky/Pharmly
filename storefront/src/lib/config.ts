import { cookies } from "next/headers";
import { serverGet } from "@/lib/api";
import { isConfig } from "@/lib/configShape";
import { STARTER } from "@/lib/starter";
import type { StoreConfig } from "@/lib/types";

export const PREVIEW_COOKIE = "sf_preview";
export const CONFIG_TAG = "storefront-config";

/**
 * The published config in the visitor's language, or, with a preview cookie a staff member got from the admin, the draft (never cached, never
 * indexed). If the API cannot be reached or answers with something odd, the starter layout is used: the page is never blank or broken.
 */
export async function loadConfig(lang: "en" | "bn"): Promise<{ config: StoreConfig; preview: boolean; fallback: boolean }> {
  const token = (await cookies()).get(PREVIEW_COOKIE)?.value ?? "";
  if (/^[a-z0-9]{40}$/.test(token)) {
    const draft = await serverGet<unknown>("config", { preview: token }, lang, { noStore: true });
    if (isConfig(draft)) return { config: draft, preview: true, fallback: false };
  }
  const live = await serverGet<unknown>("config", undefined, lang, { tags: [CONFIG_TAG] });
  return isConfig(live) ? { config: live, preview: false, fallback: false } : { config: STARTER, preview: false, fallback: true };
}
