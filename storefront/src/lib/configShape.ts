import type { StoreConfig } from "@/lib/types";

const HEX = /^#[0-9a-fA-F]{6}$/;

/** Is this the shape the storefront can draw? A config that is not (an old API, a half-written answer) is never drawn: the starter layout is shown instead. */
export function isConfig(x: unknown): x is StoreConfig {
  const c = x as StoreConfig | null;
  return (
    !!c &&
    typeof c === "object" &&
    Array.isArray(c.sections) &&
    c.sections.every((s) => s && typeof s === "object" && typeof s.type === "string") &&
    !!c.menus &&
    Array.isArray(c.menus.header) &&
    Array.isArray(c.menus.footer) &&
    !!c.theme &&
    HEX.test(c.theme.brand_color) &&
    HEX.test(c.theme.accent_color)
  );
}
