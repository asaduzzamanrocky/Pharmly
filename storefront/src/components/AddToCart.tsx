"use client";

import { useState } from "react";
import { useCart } from "@/lib/cart";
import { taka, useI18n, type Key } from "@/lib/i18n";
import type { Product, SaleUnit } from "@/lib/types";

/** Pack picker (tablet / strip / box), quantity and the add button. */
export default function AddToCart({ p }: { p: Product }) {
  const { t } = useI18n();
  const cart = useCart();
  const available = p.packs.filter((x) => x.max_qty > 0);
  const [unit, setUnit] = useState<SaleUnit>(available[0]?.unit ?? "unit");
  const [qty, setQty] = useState(1);
  const [done, setDone] = useState(false);

  if (!p.can_order_online || available.length === 0) return null;
  const pack = available.find((x) => x.unit === unit) ?? available[0];

  return (
    <div className="space-y-3">
      <div>
        <p className="text-sm font-medium mb-1">{t("p.pack")}</p>
        <div className="flex flex-wrap gap-2">
          {available.map((x) => (
            <button
              key={x.unit}
              onClick={() => {
                setUnit(x.unit);
                setQty(1);
              }}
              className={`border px-3 py-2 text-sm text-left min-h-11 ${x.unit === pack.unit ? "border-primary bg-primary/5 font-semibold" : "border-border"}`} aria-pressed={x.unit === pack.unit}
            >
              {t(`unit.${x.unit}` as Key)}
              {x.size > 1 ? ` (${x.size})` : ""}
              <span className="block text-xs text-muted-foreground">{taka(x.price)}</span>
            </button>
          ))}
        </div>
      </div>
      <div className="flex items-center gap-3">
        <label className="text-sm font-medium" htmlFor="qty">{t("p.qty")}</label>
        <div className="flex items-center border border-border bg-card">
          <button className="px-3 py-2 min-h-11 min-w-11" aria-label="-" onClick={() => setQty((q) => Math.max(1, q - 1))}>-</button>
          <input
            id="qty"
            type="number"
            min={1}
            max={pack.max_qty}
            value={qty}
            onChange={(e) => setQty(Math.max(1, Math.min(pack.max_qty, Number(e.target.value) || 1)))}
            className="w-14 text-center py-2 bg-transparent"
          />
          <button className="px-3 py-2 min-h-11 min-w-11" aria-label="+" onClick={() => setQty((q) => Math.min(pack.max_qty, q + 1))}>+</button>
        </div>
      </div>
      <button
        className="btn w-full sm:w-auto" data-testid="add-to-cart"
        onClick={(e) => {
          cart.add(p, pack.unit, qty);
          // a small "fly to cart" and a badge bump (GSAP is loaded now, not before; nothing happens with reduced motion)
          const from = e.currentTarget;
          import("@/lib/motion").then((m) => m.flyToCart(from)).catch(() => {});
          setDone(true);
          setTimeout(() => setDone(false), 1800);
        }}
      >
        {done ? t("p.added") : `${t("p.add")} · ${taka(Number(pack.price) * qty)}`}
      </button>
    </div>
  );
}
