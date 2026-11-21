"use client";

import { Input } from "@/components/ui/input";
import { Label } from "@/components/ui/label";
import { useAuth } from "@/components/providers/AuthProvider";
import { sellingPerUnit, type CatalogueItem, type PriceState } from "@/lib/catalogue";
import { useLang } from "@/lib/i18n";

const money = (n: number) => `৳${n.toFixed(2)}`;

/**
 * The price part of a stock line: pack sizes, the catalogue price as the suggestion per tablet / strip / box (with "Use suggested price" as the default),
 * an editable price, the live margin and the warnings. A price above the catalogue MRP needs a Manager or an Admin and a reason (the printed MRP is the
 * maximum retail price). Prices are per smallest unit; the strip and box figures are that price times the pack size.
 */
export default function PriceFields({ item, value, onChange, purchasePerUnit }: { item: CatalogueItem; value: PriceState; onChange: (s: PriceState) => void; purchasePerUnit: number | null }) {
  const { t } = useLang();
  const { hasRole } = useAuth();
  const manager = hasRole("Admin", "Manager");
  const strip = item.pack_sizes.strip;
  const box = item.pack_sizes.box;
  const price = sellingPerUnit(item, value);
  const mrp = Number(item.mrp);
  const above = mrp > 0 && Number.isFinite(price) && price > mrp + 0.004;
  const buy = purchasePerUnit && purchasePerUnit > 0 ? purchasePerUnit : null;
  const margin = buy !== null && Number.isFinite(price) ? price - buy : null;
  const pct = margin !== null && buy ? (margin / buy) * 100 : null;
  const changes = Number.isFinite(price) && Math.abs(price - Number(item.selling_price)) > 0.004;
  const s = item.suggested;

  return (
    <div className="rounded-lg border border-border p-3 space-y-3" data-testid="price-fields">
      <p className="text-xs text-muted-foreground" data-testid="pack-line">
        {t("Pack")}: {strip ? `1 ${t("strip")} = ${strip} ${t("units")}` : t("single units")}
        {box ? ` · 1 ${t("box")} = ${box} ${t("units")}` : ""} · MRP {money(mrp)} {t("per unit")}
      </p>

      <div className="text-sm" data-testid="suggested-price">
        <b>{t("Suggested price")}</b> ({t("from catalogue")}): {money(Number(s.unit))} {t("per unit")}
        {s.strip ? ` · ${money(Number(s.strip))} ${t("per strip")}` : ""}
        {s.box ? ` · ${money(Number(s.box))} ${t("per box")}` : ""}
        {s.rounded && <span className="text-[11px] text-muted-foreground"> ({t("strip and box rounded to whole taka")})</span>}
      </div>

      <div className="flex flex-wrap items-end gap-3">
        <button
          type="button"
          onClick={() => onChange({ ...value, mode: "suggested" })}
          className={`px-3 py-1.5 rounded-lg border text-sm ${value.mode === "suggested" ? "border-accent bg-accent/10 font-semibold" : "border-border"}`}
          aria-pressed={value.mode === "suggested"}
          data-testid="use-suggested"
        >
          {t("Use suggested price")}
        </button>
        <div className="space-y-1">
          <Label htmlFor="sell_price">{t("Selling price per unit (৳)")}</Label>
          <Input
            id="sell_price"
            type="number"
            step="0.01"
            min="0"
            className="w-36"
            value={value.mode === "suggested" ? s.unit : value.custom}
            onChange={(e) => onChange({ ...value, mode: "custom", custom: e.target.value })}
            data-testid="selling-price"
          />
        </div>
        {margin !== null && (
          <p className={`text-sm pb-2 ${margin < 0 ? "text-destructive font-semibold" : "text-muted-foreground"}`} data-testid="margin">
            {t("Margin")}: {money(margin)} {pct !== null && `(${pct.toFixed(1)}%)`} {t("per unit")}
          </p>
        )}
      </div>

      {margin !== null && margin < 0 && (
        <p className="text-sm text-destructive" role="alert" data-testid="below-cost">{t("The selling price is below the purchase price: you would sell at a loss.")}</p>
      )}

      {above && (
        <div className="space-y-1.5" data-testid="above-mrp">
          <p className="text-sm text-warning" role="alert">{t("This price is above the catalogue MRP (the printed maximum retail price).")}</p>
          {manager ? (
            <>
              <Label htmlFor="override_reason">{t("Reason for a price above the MRP")}</Label>
              <Input id="override_reason" value={value.reason} onChange={(e) => onChange({ ...value, reason: e.target.value })} data-testid="override-reason" />
            </>
          ) : (
            <p className="text-xs text-muted-foreground">{t("Only a Manager or an Admin can do this. Lower the price, or ask one of them.")}</p>
          )}
        </div>
      )}

      {manager && changes && (
        <label className="flex items-center gap-2 text-sm">
          <input type="checkbox" checked={value.setCurrent} onChange={(e) => onChange({ ...value, setCurrent: e.target.checked })} data-testid="set-current" />
          {t("Make this the current selling price of the medicine")} ({t("now")} {money(Number(item.selling_price))})
        </label>
      )}
    </div>
  );
}
