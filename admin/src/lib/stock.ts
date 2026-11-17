// Types and helpers for the stock pages (batches, stock levels, expiry).
// Quantities from the API are always in the smallest unit (one tablet / capsule / bottle).

import { packOptions, plural } from "@/lib/pos";

export interface StockMedicine {
  id: number;
  name: string;
  strength: string;
  dosage_form: string;
  generic_name: string | null;
  unit?: { name: string } | null;
  units_per_strip: number;
  strips_per_box: number;
}

export type BatchStatus = "active" | "expired" | "depleted";

export interface BatchRow {
  id: number;
  batch_no: string;
  mfg_date: string | null;
  expiry_date: string;
  /** Per smallest unit. */
  purchase_price: string;
  qty_received: number;
  qty_available: number;
  status: BatchStatus;
  days_to_expiry: number;
  medicine: StockMedicine;
}

export interface StockRow extends StockMedicine {
  brand: string | null;
  reorder_level: number;
  stock_qty: number;
  expired_qty: number;
  next_expiry: string | null;
  stock_value: string;
  status: "in" | "low" | "out";
}

export interface StockSummary {
  total: number;
  in: number;
  low: number;
  out: number;
  stock_value: string;
}

export type ExpiryWindowKey = "expired" | "within_7" | "within_30" | "within_60" | "within_90";

export interface ExpiryBucket {
  batches: number;
  qty: number;
  value: string;
}

export type ExpirySummary = Record<ExpiryWindowKey, ExpiryBucket>;

/** "5 boxes · 4 strips · 3 tablets": a quantity split into the packs it is made of. */
export function breakdown(qty: number, m: Pick<StockMedicine, "unit" | "units_per_strip" | "strips_per_box">): string {
  const packs = packOptions(m);
  const smallest = packs[0];
  let left = qty;
  const parts: string[] = [];

  for (const pack of [...packs].reverse()) {
    if (pack.size === 1) break;
    const n = Math.floor(left / pack.size);
    if (n > 0) parts.push(`${n} ${plural(pack.label, n)}`);
    left -= n * pack.size;
  }
  if (left > 0 || parts.length === 0) parts.push(`${left} ${plural(smallest.label, left)}`);

  return parts.join(" · ");
}

export const medicineLabel = (m: Pick<StockMedicine, "name" | "strength">) => `${m.name} ${m.strength}`;

/** Expiry badge text and colour from the days left (negative = already expired). */
export function expiryStatus(days: number): { label: string; color: string; tone: "danger" | "warning" | "info" | "ok" } {
  if (days < 0) {
    const n = Math.abs(days);
    return { label: `Expired ${n} day${n === 1 ? "" : "s"} ago`, color: "bg-destructive/10 text-destructive", tone: "danger" };
  }
  if (days === 0) return { label: "Expires today", color: "bg-destructive/10 text-destructive", tone: "danger" };
  if (days <= 7) return { label: `${days} day${days === 1 ? "" : "s"} left`, color: "bg-destructive/10 text-destructive", tone: "danger" };
  if (days <= 30) return { label: `${days} days left`, color: "bg-warning/10 text-warning", tone: "warning" };
  if (days <= 90) return { label: `${days} days left`, color: "bg-info/10 text-info", tone: "info" };
  return { label: "Valid", color: "bg-success/10 text-success", tone: "ok" };
}

export const STOCK_STATUS: Record<StockRow["status"], { label: string; color: string }> = {
  in: { label: "In stock", color: "bg-success/10 text-success border-success/20" },
  low: { label: "Low stock", color: "bg-warning/10 text-warning border-warning/20" },
  out: { label: "Out of stock", color: "bg-destructive/10 text-destructive border-destructive/20" },
};

export const BATCH_STATUS: Record<BatchStatus, { label: string; color: string }> = {
  active: { label: "Active", color: "bg-success/10 text-success border-success/20" },
  expired: { label: "Expired", color: "bg-destructive/10 text-destructive border-destructive/20" },
  depleted: { label: "Depleted", color: "bg-muted text-muted-foreground border-border" },
};
