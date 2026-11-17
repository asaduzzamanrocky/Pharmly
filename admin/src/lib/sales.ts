// Types and helpers for the sales list, invoice view and returns. They mirror /api/sales.

import type { Customer } from "@/lib/api";
import { plural, packOptions, type PaymentMethod, type SaleUnitKey } from "@/lib/pos";
import type { ReceiptSale } from "@/lib/receipt";
import type { StockMedicine } from "@/lib/stock";

export type SaleStatus = "completed" | "partially_returned" | "returned";

export const SALE_STATUS: Record<SaleStatus, { label: string; color: string }> = {
  completed: { label: "Completed", color: "bg-success/10 text-success border-success/20" },
  partially_returned: { label: "Partly returned", color: "bg-warning/10 text-warning border-warning/20" },
  returned: { label: "Returned", color: "bg-info/10 text-info border-info/20" },
};

export interface SaleRow {
  id: number;
  invoice_no: string;
  created_at: string;
  status: SaleStatus;
  total: string;
  refunded_total: string;
  items_count: number;
  customer: { id: number; name: string; phone: string } | null;
  cashier: string | null;
  payment_methods: PaymentMethod[];
}

export interface SaleLine {
  line_no: number;
  medicine: StockMedicine;
  sale_unit: SaleUnitKey;
  unit_size: number;
  base_qty: number;
  returned_base_qty: number;
  remaining_base_qty: number;
  unit_price: string;
  line_total: string;
  tax_amount: string;
  batches: { batch_no: string; base_qty: number; returned_qty: number }[];
}

export interface SalePaymentDetail {
  id: number;
  method: PaymentMethod;
  amount: string;
  reference: string | null;
  refunded: string;
}

export interface SaleReturnDetail {
  id: number;
  created_at: string;
  user: string | null;
  reason: string | null;
  refund_total: string;
  refunds: { method: PaymentMethod; amount: string }[];
  items: { medicine: string; batch_no: string; base_qty: number; refund_amount: string }[];
}

export interface SaleDetail extends Omit<ReceiptSale, "payments"> {
  id: number;
  status: SaleStatus;
  customer: Customer | null;
  cashier: string | null;
  lines: SaleLine[];
  payments: SalePaymentDetail[];
  returns: SaleReturnDetail[];
}

export interface SaleReturnRow {
  id: number;
  sale_id: number;
  invoice_no: string | null;
  created_at: string;
  user: string | null;
  reason: string | null;
  refund_total: string;
  refunds: { method: PaymentMethod; amount: string }[];
}

/** "2 strips" for a quantity of one sale unit of a medicine. */
export function unitText(medicine: StockMedicine, unit: SaleUnitKey, qty: number): string {
  const label = packOptions(medicine).find((p) => p.key === unit)?.label ?? "unit";
  return `${qty} ${plural(label, qty)}`;
}
