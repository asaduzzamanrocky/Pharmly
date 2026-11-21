// Types and helpers for the POS. They mirror the Laravel /api/pos endpoints.

import { api, type Customer } from "@/lib/api";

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

/** A payment on a sale can also be "due": the part left on the customer's account (baki khata). */
export type SaleMethod = PaymentMethod | "due";

export const METHOD_LABEL: Record<SaleMethod, string> = { cash: "Cash", card: "Card", bkash: "bKash", nagad: "Nagad", due: "On account (due)" };

export interface SaleItemRow {
  line_no: number;
  sale_unit: SaleUnitKey;
  unit_size: number;
  base_qty: number;
  unit_price: string;
  tax_amount: string;
  tax_rate: string;
  line_total: string;
  medicine: { name: string; strength?: string };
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
  customer: Customer | null;
  user?: { id: number; name: string } | null;
  payments: { method: SaleMethod; amount: string; reference: string | null }[];
}

export interface SalePayload {
  customer_id?: number;
  /** Required when the cart has a controlled medicine: goes into the controlled drug register. */
  controlled?: { patient_name: string; patient_phone: string; doctor_id: number };
  items: { medicine_id: number; sale_unit: SaleUnitKey; quantity: number; pharmacist_confirmed?: boolean }[];
  discount?: number;
  /** A Manager or Admin can allow a sale on account over the customer's credit limit by giving a reason (logged). */
  credit_override_reason?: string;
  /** Split payment: card, bKash and Nagad need a reference; together they must cover the total. */
  payments: { method: SaleMethod; amount: number; reference?: string }[];
}

export const searchMedicines = (q: string) =>
  api.get<{ data: PosMedicine[] }>("/api/pos/search", { q, limit: 24 }).then((r) => r.data);

/** What the POS shows before anything is typed: stocked medicines sold most often lately. */
export const suggestedMedicines = () => api.get<{ data: PosMedicine[] }>("/api/pos/suggested").then((r) => r.data);

export const getAlternatives = (medicineId: number) =>
  api.get<Alternatives>(`/api/pos/medicines/${medicineId}/alternatives`);

export const createSale = (payload: SalePayload) => api.post<SaleResponse>("/api/pos/sales", payload);

/** "Box" -> "Boxes", "Tablet" -> "Tablets"; singular when n is 1. */
export function plural(label: string, n: number): string {
  const word = label.toLowerCase();
  if (n === 1) return word;
  return /(x|s|ch|sh)$/.test(word) ? `${word}es` : `${word}s`;
}

/** "5 boxes · 54 strips · 540 tablets" style stock summary. */
export function describeStock(m: PosMedicine): string {
  if (!m.in_stock) return "Out of stock";
  const unit = m.sale_units.find((u) => u.key === "unit");
  const parts = [...m.sale_units]
    .filter((u) => u.key !== "unit" && u.max_qty > 0)
    .reverse()
    .map((u) => `${u.max_qty} ${plural(u.label, u.max_qty)}`);
  return [...parts, `${m.stock_qty} ${plural(unit?.label ?? "unit", m.stock_qty)}`].join(" \u00b7 ");
}

// ---- receiving stock ----

export interface PackOption {
  key: SaleUnitKey;
  label: string;
  /** Smallest units (tablets) in one of these. */
  size: number;
}

/**
 * Ways stock can be counted for a medicine: by tablet, strip or box. Mirrors the
 * API's Medicine::saleUnitSizes(), so what you can receive is what you can sell.
 */
export function packOptions(m: { unit?: { name: string } | null; units_per_strip: number; strips_per_box: number }): PackOption[] {
  const strip = Math.max(1, m.units_per_strip || 1);
  const box = strip * Math.max(1, m.strips_per_box || 1);
  const options: PackOption[] = [{ key: "unit", label: m.unit?.name ?? "Unit", size: 1 }];
  if (strip > 1) options.push({ key: "strip", label: "Strip", size: strip });
  if (box > 1 && box !== strip) options.push({ key: "box", label: "Box", size: box });
  return options;
}

export interface ReceiveBatchPayload {
  medicine_id: number;
  batch_no: string;
  mfg_date: string | null;
  expiry_date: string;
  /** Per smallest unit. */
  purchase_price: number;
  /** In the smallest unit (tablets), never boxes or strips. */
  qty: number;
  /** The selling price of this stock per smallest unit (the catalogue price is suggested); above the MRP needs price_override_reason. */
  selling_price?: number;
  price_override_reason?: string;
  set_current_price?: boolean;
  /** The answer to the pack-size question for a medicine whose pack size was never checked. */
  pack_confirm?: { units_per_strip: number; strips_per_box: number; confirm_stock_change?: boolean };
}

export interface ReceivedBatch {
  id: number;
  batch_no: string;
  expiry_date: string;
  qty_received: number;
  qty_available: number;
}

export const receiveBatch = (payload: ReceiveBatchPayload) => api.post<ReceivedBatch>("/api/batches", payload);
