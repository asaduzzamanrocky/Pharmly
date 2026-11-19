// Types and helpers for purchasing: purchase orders, goods received, supplier returns, payments.
// They mirror /api/purchase-orders and friends. Quantities are in the smallest unit unless a field
// says otherwise; costs per pack are what the supplier charges for one box / strip / tablet.

import type { StockMedicine } from "@/lib/stock";

export type PurchaseUnit = "unit" | "strip" | "box";

export type PoStatus = "draft" | "sent" | "partially_received" | "received" | "cancelled";

export const PO_STATUS: Record<PoStatus, { label: string; color: string }> = {
  draft: { label: "Draft", color: "bg-muted text-muted-foreground border-border" },
  sent: { label: "Sent", color: "bg-info/10 text-info border-info/20" },
  partially_received: { label: "Partly received", color: "bg-warning/10 text-warning border-warning/20" },
  received: { label: "Received", color: "bg-success/10 text-success border-success/20" },
  cancelled: { label: "Cancelled", color: "bg-destructive/10 text-destructive border-destructive/20" },
};

export const UNIT_LABEL: Record<PurchaseUnit, string> = { unit: "Tablet / unit", strip: "Strip", box: "Box" };

export interface PoRow {
  id: number;
  po_no: string;
  status: PoStatus;
  supplier: string;
  order_date: string;
  expected_date: string | null;
  total: string;
  items_count: number;
}

export interface PoItem {
  id: number;
  medicine: StockMedicine;
  purchase_unit: PurchaseUnit;
  unit_size: number;
  quantity: number;
  base_qty: number;
  pack_cost: string;
  unit_cost: string;
  line_total: string;
  received_base_qty: number;
  remaining_base_qty: number;
}

export interface PoDetail {
  id: number;
  po_no: string;
  status: PoStatus;
  supplier: { id: number; name: string };
  order_date: string;
  expected_date: string | null;
  total: string;
  notes: string | null;
  created_by: string | null;
  items: PoItem[];
}

/** Sizes available for a medicine, as the API's saleUnitSizes(): unit always, strip and box when packed that way. */
export function unitSizes(m: { units_per_strip: number; strips_per_box: number }): Partial<Record<PurchaseUnit, number>> {
  const strip = Math.max(1, m.units_per_strip || 1);
  const box = strip * Math.max(1, m.strips_per_box || 1);
  const sizes: Partial<Record<PurchaseUnit, number>> = { unit: 1 };
  if (strip > 1) sizes.strip = strip;
  if (box > 1 && box !== strip) sizes.box = box;
  return sizes;
}

export const today = () => new Date().toLocaleDateString("en-CA", { timeZone: "Asia/Dhaka" });

/** How a stock quantity (in the smallest unit) reads with the given pack sizes: "5 boxes, 4 strips". Same wording as the API. */
export function stockDisplay(qty: number, unitsPerStrip: number, stripsPerBox: number): string {
  const u = Math.max(1, unitsPerStrip || 1);
  const s = Math.max(1, stripsPerBox || 1);
  const perBox = u * s;
  const boxes = s > 1 ? Math.floor(qty / perBox) : 0;
  const rest = qty - boxes * perBox;
  const strips = u > 1 ? Math.floor(rest / u) : 0;
  const units = rest - strips * u;
  const parts: string[] = [];
  if (boxes) parts.push(`${boxes} ${boxes === 1 ? "box" : "boxes"}`);
  if (strips) parts.push(`${strips} ${strips === 1 ? "strip" : "strips"}`);
  if (units || parts.length === 0) parts.push(`${units} ${units === 1 ? "unit" : "units"}`);
  return parts.join(", ");
}
