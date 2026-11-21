import { cookies } from "next/headers";
import { serverGet } from "@/lib/api";
import { loadConfig } from "@/lib/config";
import type { ShopSettings } from "@/lib/types";
import Sections from "@/components/home/Sections";

/** The home page is whatever the published storefront config says (Storefront > Home page in the admin). Without a readable config the starter layout is shown. */
export default async function HomePage() {
  const lang = (await cookies()).get("lang")?.value === "bn" ? "bn" : "en";
  const { config } = await loadConfig(lang);
  const shop = await serverGet<ShopSettings>("settings", undefined, lang);
  return <Sections sections={config.sections} shop={shop} />;
}
