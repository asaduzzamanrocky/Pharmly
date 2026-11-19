"use client";

import Link from "next/link";
import { taka, useI18n } from "@/lib/i18n";
import type { Product } from "@/lib/types";

export function StockBadge({ p }: { p: Product }) {
  const { t } = useI18n();
  if (p.store_only) return <span className="text-xs font-medium text-muted-foreground">{t("p.storeOnly")}</span>;
  if (!p.in_stock) return <span className="text-xs font-medium text-destructive">{t("p.out")}</span>;
  if (p.low_stock) return <span className="text-xs font-medium text-warning">{t("p.low")}</span>;
  return <span className="text-xs font-medium text-success">{t("p.inStock")}</span>;
}

export function RxBadge() {
  const { t } = useI18n();
  return <span className="inline-block rounded bg-destructive/10 text-destructive text-[11px] font-semibold px-1.5 py-0.5">{t("p.rx")}</span>;
}

export default function ProductCard({ p }: { p: Product }) {
  const { t } = useI18n();
  const cheapest = p.packs[0];

  return (
    <Link href={`/products/${p.id}`} className="card p-3 flex flex-col gap-1.5 hover:shadow-md transition-shadow">
      <div className="h-20 rounded-lg bg-muted flex items-center justify-center text-3xl" aria-hidden>
        {"\u{1F48A}"}
      </div>
      <p className="font-semibold leading-tight">{p.name}</p>
      <p className="text-xs text-muted-foreground">
        {[p.strength, p.dosage_form].filter(Boolean).join(" · ")}
        {p.generic_name ? ` — ${p.generic_name}` : ""}
      </p>
      <div className="flex items-center justify-between mt-auto pt-1">
        {/* The price is shown for medicines in stock; an out-of-stock one shows only its status. */}
        {p.in_stock && cheapest ? <span className="font-bold">{taka(cheapest.price)}</span> : <span />}
        <StockBadge p={p} />
      </div>
      {p.in_stock && p.price_per_unit && (
        <p className="text-[11px] text-muted-foreground">
          {taka(p.price_per_unit)} {t("p.perUnit")}
        </p>
      )}
      {p.in_stock && p.sold_online === false && <p className="text-[11px] text-muted-foreground">{t("p.inShopOnly")}</p>}
      {p.requires_prescription && <RxBadge />}
    </Link>
  );
}
