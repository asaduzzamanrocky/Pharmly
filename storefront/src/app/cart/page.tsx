"use client";

import Link from "next/link";
import { useCart } from "@/lib/cart";
import { taka, useI18n, type Key } from "@/lib/i18n";
import { useShop } from "@/lib/useShop";
import { EmptyCartArt } from "@/components/CartDrawer";

export default function CartPage() {
  const { t } = useI18n();
  const cart = useCart();
  const incl = useShop()?.prices_include_vat ?? true;

  if (cart.lines.length === 0) {
    return (
      <div className="card p-8 text-center space-y-3">
        <h1 className="text-xl font-bold">{t("cart.title")}</h1>
        <EmptyCartArt />
        <p className="text-muted-foreground">{t("cart.empty")}</p>
        <Link href="/products" className="btn">{t("cart.continue")}</Link>
      </div>
    );
  }

  return (
    <div className="space-y-4 max-w-3xl">
      <h1 className="text-2xl font-bold">{t("cart.title")}</h1>
      <ul className="space-y-3">
        {cart.lines.map((l) => (
          <li key={`${l.medicine_id}-${l.sale_unit}`} className="card p-3 flex items-center gap-3" data-testid="cart-line">
            <div className="flex-1 min-w-0">
              <p className="font-semibold truncate">{l.name} {l.strength}</p>
              <p className="text-xs text-muted-foreground">
                {t(`unit.${l.sale_unit}` as Key)} · {taka(l.price)}
                {l.requires_prescription ? ` · ${t("p.rx")}` : ""}
              </p>
              {l.available === false && <p className="text-xs text-destructive" data-testid="cart-unavailable">{t("cart.unavailable")}</p>}
            </div>
            {l.available !== false && (
              <>
                <input
                  type="number"
                  min={1}
                  max={l.max_qty}
                  value={Math.min(l.quantity, l.max_qty || l.quantity)}
                  aria-label={t("p.qty")}
                  onChange={(e) => cart.setQty(l.medicine_id, l.sale_unit, Number(e.target.value) || 1)}
                  className="field w-16 text-center"
                />
                <p className="w-24 text-right font-semibold">{taka(Number(l.price) * Math.min(l.quantity, l.max_qty || l.quantity))}</p>
              </>
            )}
            <button className="text-sm text-destructive" onClick={() => cart.remove(l.medicine_id, l.sale_unit)}>{t("cart.remove")}</button>
          </li>
        ))}
      </ul>
      <div className="card p-4 space-y-1">
        <p className="flex justify-between font-semibold">
          <span>{t(incl ? "cart.subtotalIncl" : "cart.subtotal")}</span>
          <span>{taka(cart.subtotal)}</span>
        </p>
        <p className="text-xs text-muted-foreground">{t(incl ? "cart.noteIncl" : "cart.note")}</p>
      </div>
      <div className="flex flex-wrap gap-2">
        <Link href="/checkout" className="btn">{t("cart.checkout")}</Link>
        <Link href="/products" className="btn btn-outline">{t("cart.continue")}</Link>
      </div>
    </div>
  );
}
