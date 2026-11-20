"use client";

import AddToCart from "@/components/AddToCart";
import RequestMedicine from "@/components/RequestMedicine";
import ProductCard, { RxBadge, StockBadge } from "@/components/ProductCard";
import { taka, useI18n, type Key } from "@/lib/i18n";
import { useShop } from "@/lib/useShop";
import ContactButtons from "@/components/ContactButtons";
import type { Product } from "@/lib/types";
import MedicineImage from "@/components/MedicineImage";

export default function ProductView({ p }: { p: Product }) {
  const { t } = useI18n();
  const shop = useShop();

  return (
    <div className="space-y-8">
      <div className="grid md:grid-cols-[18rem_1fr] gap-6">
        <MedicineImage p={p} size="page" eager />
        <div className="space-y-3">
          <h1 className="text-2xl font-bold">
            {p.name} {p.strength}
          </h1>
          <p className="text-muted-foreground">
            {[p.dosage_form, p.generic_name, p.brand].filter(Boolean).join(" · ")}
          </p>
          <div className="flex items-center gap-3 flex-wrap">
            <StockBadge p={p} />
            {p.requires_prescription && <RxBadge />}
          </div>

          {p.packs.length > 0 && (
            <ul className="text-sm space-y-0.5">
              {p.packs.map((x) => (
                <li key={x.unit}>
                  {t(`unit.${x.unit}` as Key)}
                  {x.size > 1 ? ` (${x.size})` : ""}: <b>{taka(x.price)}</b>
                </li>
              ))}
            </ul>
          )}

          {p.store_only && <p className="rounded-lg bg-muted p-3 text-sm font-medium">{t("p.storeOnly")}</p>}
          {p.in_stock && p.sold_online === false && !p.store_only && <p className="rounded-lg bg-muted p-3 text-sm">{t("p.inShopOnly")}</p>}
          {p.requires_prescription && p.can_order_online && (
            <p className="rounded-lg bg-destructive/5 border border-destructive/20 p-3 text-sm">{t("co.rxHelp")}</p>
          )}
          {p.requires_prescription && !p.can_order_online && p.in_stock && (
            <p className="rounded-lg bg-muted p-3 text-sm">{t("p.rxOff")}</p>
          )}

          <AddToCart p={p} />
          {/* Questions about this medicine go to the pharmacy: a Call and a WhatsApp button from the shop identity */}
          {shop && (shop.phone_tel || shop.whatsapp_link) && (
            <div className="rounded-lg border border-border p-3 space-y-2" data-testid="product-help">
              <p className="text-sm font-medium">{t("need.help")}</p>
              <ContactButtons shop={shop} tone="light" />
            </div>
          )}
          {p.can_request && !p.store_only && <RequestMedicine medicine={{ id: p.id, name: p.name }} />}
        </div>
      </div>

      {!p.in_stock && !p.store_only && (
        <section className="space-y-3">
          <h2 className="text-lg font-bold">{t("p.alternatives")}</h2>
          <p className="text-sm text-muted-foreground">{p.alternatives_note ?? t("p.altNote")}</p>
          {p.alternatives && p.alternatives.length > 0 ? (
            <>
              <div className="grid grid-cols-2 sm:grid-cols-3 lg:grid-cols-4 gap-3">
                {p.alternatives.filter((a) => a.alt_level !== 2).map((a) => (
                  <ProductCard key={a.id} p={a} />
                ))}
              </div>
              {p.alternatives.some((a) => a.alt_level === 2) && (
                <div className="space-y-2" data-testid="alt-level-2">
                  <h3 className="font-semibold">{t("p.altL2Title")}</h3>
                  <p className="text-sm rounded-lg bg-warning/10 border border-warning/30 p-2">{t("p.altL2")}</p>
                  <div className="grid grid-cols-2 sm:grid-cols-3 lg:grid-cols-4 gap-3">
                    {p.alternatives.filter((a) => a.alt_level === 2).map((a) => (
                      <ProductCard key={a.id} p={a} />
                    ))}
                  </div>
                </div>
              )}
            </>
          ) : (
            <p className="text-muted-foreground">{t("p.altNone")}</p>
          )}
        </section>
      )}
    </div>
  );
}
