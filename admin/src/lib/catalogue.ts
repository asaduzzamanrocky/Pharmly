import { api } from "@/lib/api";

/** A medicine from the catalogue search, with what a stock line needs. Prices are per smallest unit unless the name says otherwise. */
export interface CatalogueItem {
  id: number;
  name: string;
  generic_name: string | null;
  generic_id?: number | null;
  manufacturer: string | null;
  dosage_form: string;
  strength: string;
  barcode: string | null;
  units_per_strip: number;
  strips_per_box: number;
  pack_sizes: { unit: number; strip?: number; box?: number };
  needs_pack_confirmation: boolean;
  requires_prescription: boolean;
  is_controlled: boolean;
  mrp: string;
  selling_price: string;
  suggested: { unit: string; strip: string | null; box: string | null; mrp_unit: string; rounded: boolean };
  last_purchase_price: string | null;
  stock_qty: number;
}

export async function searchCatalogue(q: string, supplierId?: number | null): Promise<CatalogueItem[]> {
  const res = await api.get<{ data: CatalogueItem[] }>("/api/catalogue/search", { q, supplier_id: supplierId ?? undefined });
  return res.data;
}

/** The price state of one stock line, kept by the screen and edited by PriceFields. */
export interface PriceState {
  /** "suggested" = use the catalogue price (the default); "custom" = the typed price. */
  mode: "suggested" | "custom";
  /** Selling price per smallest unit, as typed. */
  custom: string;
  reason: string;
  setCurrent: boolean;
}

export const newPriceState = (): PriceState => ({ mode: "suggested", custom: "", reason: "", setCurrent: false });

/** The selling price per smallest unit that will be saved for this state. */
export function sellingPerUnit(item: CatalogueItem, s: PriceState): number {
  return s.mode === "suggested" ? Number(item.suggested.unit) : Number(s.custom);
}

/** What goes to the API for the price part of a stock line. */
export function pricePayload(item: CatalogueItem, s: PriceState) {
  const price = sellingPerUnit(item, s);
  const above = Number(item.mrp) > 0 && price > Number(item.mrp) + 0.004;
  return {
    selling_price: Number.isFinite(price) && price >= 0 ? Number(price.toFixed(2)) : undefined,
    ...(above && s.reason.trim() ? { price_override_reason: s.reason.trim() } : {}),
    ...(s.setCurrent ? { set_current_price: true } : {}),
  };
}
