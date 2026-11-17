// Types and helpers for the POS. They mirror the Laravel /api/pos endpoints.

import { api } from "@/lib/api";

export type SaleUnitKey = "unit" | "strip" | "box";

export interface SaleUnit {
  key: SaleUnitKey;
  label: string; // "Tablet", "Strip", "Box"
  size: number; // smallest units in one of these
  price: string; // price of one of these
  max_qty: number; // how many of these are in stock
}

export interface PosBatch {
  id: number;
  batch_no: string;
  expiry_date: string;
  qty_available: number;
}

export interface PosMedicine {
  id: number;
  name: string;
  generic_name: string | null;
  brand: string | null;
  dosage_form: string;
  strength: string;
  barcode: string | null;
  requires_prescription: boolean;
  is_controlled: boolean;
  tax_rate: string;
  mrp: string;
  in_stock: boolean;
  stock_qty: number;
  next_expiry: string | null;
  sale_units: SaleUnit[];
  batches: PosBatch[];
}

export interface AlternativeLevel {
  level: 1 | 2 | 3;
  label: string;
  warning: string | null;
  items: PosMedicine[];
}

export interface Alternatives {
  medicine: { id: number; name: string };
  blocked: boolean;
  blocked_reason: string | null;
  levels: AlternativeLevel[];
}

export type PaymentMethod = "cash" | "card" | "bkash" | "nagad";

export interface SaleItemRow {
  line_no: number;
  sale_unit: SaleUnitKey;
  unit_size: number;
  base_qty: number;
  unit_price: string;
  tax_amount: string;
  line_total: string;
  medicine: { name: string };
}

export interface SaleResponse {
  id: number;
  invoice_no: string;
  subtotal: string;
  tax_total: string;
  discount: string;
  total: string;
  amount_paid: string;
  change_given: string;
  created_at: string;
  items: SaleItemRow[];
  payments: { method: PaymentMethod; amount: string; reference: string | null }[];
}

export interface SalePayload {
  items: { medicine_id: number; sale_unit: SaleUnitKey; quantity: number; pharmacist_confirmed?: boolean }[];
  discount?: number;
  /** Split payment: card, bKash and Nagad need a reference; together they must cover the total. */
  payments: { method: PaymentMethod; amount: number; reference?: string }[];
}

export const searchMedicines = (q: string) =>
  api.get<{ data: PosMedicine[] }>("/api/pos/search", { q, limit: 24 }).then((r) => r.data);

export const getAlternatives = (medicineId: number) =>
  api.get<Alternatives>(`/api/pos/medicines/${medicineId}/alternatives`);

export const createSale = (payload: SalePayload) => api.post<SaleResponse>("/api/pos/sales", payload);

/** "54 strips · 540 tablets" style stock summary. */
export function describeStock(m: PosMedicine): string {
  if (!m.in_stock) return "Out of stock";
  const unit = m.sale_units.find((u) => u.key === "unit");
  const parts = [...m.sale_units]
    .filter((u) => u.key !== "unit" && u.max_qty > 0)
    .reverse()
    .map((u) => `${u.max_qty} ${u.label.toLowerCase()}${u.max_qty === 1 ? "" : "s"}`);
  const base = `${m.stock_qty} ${(unit?.label ?? "unit").toLowerCase()}${m.stock_qty === 1 ? "" : "s"}`;
  return [...parts, base].join(" · ");
}
