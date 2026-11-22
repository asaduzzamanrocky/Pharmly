"use client";

import Link from "next/link";
import { taka, useI18n } from "@/lib/i18n";
import type { Product } from "@/lib/types";
import MedicineImage from "@/components/MedicineImage";
import { RxBadge, StockBadge } from "@/components/Badges";

export default function ProductCard({ p }: { p: Product }) {
  const { t } = useI18n();
  const cheapest = p.packs[0];

  return (
    <Link href={p.catalogue_only && p.directory ? `/directory/medicine/${p.directory.slug}` : `/products/${p.id}`} className="card sf-card p-3 flex flex-col gap-1.5" data-testid="product-card" data-reveal-item>
      <div className="sf-card__image"><MedicineImage p={p} size="card" /></div>
      <p className="font-semibold leading-tight text-[#2b2b2b]">{p.name}</p>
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
