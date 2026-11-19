// Cash register shifts. They mirror /api/shifts.

import { api } from "@/lib/api";
import type { PaymentMethod } from "@/lib/pos";

export interface ShiftMethodFigures {
  sales: string;
  refunds: string;
  net: string;
}

export interface Shift {
  id: number;
  user: { id: number; name: string } | null;
  status: "open" | "closed";
  opened_at: string;
  closed_at: string | null;
  opening_cash: string;
  sales_count: number;
  sales_total: string;
  methods: Record<PaymentMethod, ShiftMethodFigures>;
  /** Open: worked out now. Closed: the figure saved at closing. */
  expected_cash: string;
  /** Cash paid out of the drawer to suppliers / for expenses (only counted when the Admin switched cash_paid_affects_shift on). */
  cash_supplier_payments: string;
  cash_expenses: string;
  cash_paid_affects_shift: boolean;
  counted_cash: string | null;
  /** counted - expected; negative means the drawer was short. */
  difference: string | null;
  notes: string | null;
}

export const currentShift = () => api.get<{ shift: Shift | null }>("/api/shifts/current").then((r) => r.shift);

export const openShift = (openingCash: number) => api.post<Shift>("/api/shifts/open", { opening_cash: openingCash });

export const closeShift = (id: number, countedCash: number, notes?: string) =>
  api.post<Shift>(`/api/shifts/${id}/close`, { counted_cash: countedCash, notes: notes || undefined });

export const METHODS_IN_ORDER: PaymentMethod[] = ["cash", "card", "bkash", "nagad"];

/** Tone for a closing difference: short is bad, over is worth a look, zero is good. */
export function differenceTone(difference: string | null): { label: string; color: string } {
  if (difference === null) return { label: "-", color: "text-muted-foreground" };
  const n = Number(difference);
  if (n === 0) return { label: "Balanced", color: "text-success" };
  return n < 0 ? { label: "Short", color: "text-destructive" } : { label: "Over", color: "text-warning" };
}
