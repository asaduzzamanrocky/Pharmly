"use client";

import { useI18n } from "@/lib/i18n";
import type { Product } from "@/lib/types";

/** Small line icons for the badges: a status is always a word AND a shape, never colour alone. */
function Glyph({ d }: { d: string }) {
  return (
    <svg viewBox="0 0 24 24" width="12" height="12" fill="none" stroke="currentColor" strokeWidth="2.4" strokeLinecap="round" strokeLinejoin="round" aria-hidden="true">
      <path d={d} />
    </svg>
  );
}

const CHECK = "M5 12l5 5 9-10";
const ALERT = "M12 8v5M12 17h.01M12 3l10 18H2z";
const CROSS = "M6 6l12 12M18 6L6 18";
const LOCK = "M7 11V8a5 5 0 0110 0v3M5 11h14v10H5z";
const DOC = "M7 3h8l4 4v14H7zM15 3v4h4M10 12h6M10 16h6";
const BELL = "M6 9a6 6 0 0112 0c0 6 2 7 2 7H4s2-1 2-7zM10 20a2 2 0 004 0";

export function StockBadge({ p }: { p: Product }) {
  const { t } = useI18n();
  if (p.store_only) return <span className="badge badge-store" data-stock="store_only"><Glyph d={LOCK} />{t("p.storeOnly")}</span>;
  if (!p.in_stock) return <span className="badge badge-out" data-stock="out"><Glyph d={CROSS} />{t("p.out")}</span>;
  if (p.low_stock) return <span className="badge badge-low" data-stock="low"><Glyph d={ALERT} />{t("p.low")}</span>;
  return <span className="badge badge-ok" data-stock="in"><Glyph d={CHECK} />{t("p.inStock")}</span>;
}

export function RxBadge() {
  const { t } = useI18n();
  return <span className="badge badge-rx"><Glyph d={DOC} />{t("p.rx")}</span>;
}

/** Shown on an out-of-stock medicine that can be requested. */
export function RequestBadge() {
  const { t } = useI18n();
  return <span className="badge badge-request"><Glyph d={BELL} />{t("req.button")}</span>;
}
