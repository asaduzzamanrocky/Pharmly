import type { Key } from "@/lib/i18n";

/**
 * The starter menu labels are plain English words that the storefront already has reviewed Bangla for. When the menu still has the starter label and the
 * visitor reads Bangla, that reviewed text is used; an owner's own label (or Bangla label) always wins.
 */
const REVIEWED: Record<string, Key> = {
  Medicines: "nav.products",
  "Track order": "nav.track",
  About: "nav.about",
  Contact: "nav.contact",
  "Request a medicine": "req.title",
};

export function menuLabel(label: string, lang: "en" | "bn", t: (k: Key) => string): string {
  const key = REVIEWED[label];
  return lang === "bn" && key ? t(key) : label;
}
