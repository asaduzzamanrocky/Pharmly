"use client";

import { METHOD_LABEL } from "@/lib/pos";
import { METHODS_IN_ORDER, type Shift } from "@/lib/shifts";
import { formatCurrency } from "@/lib/utils";
import { useLang } from "@/lib/i18n";

/** Takings, refunds and net by payment method for one shift. */
export default function ShiftFigures({ shift }: { shift: Shift }) {
  const { t } = useLang();
  return (
    <div className="rounded-xl border border-border overflow-hidden">
      <table className="w-full text-sm">
        <thead className="bg-muted/40 text-xs text-muted-foreground uppercase tracking-wider">
          <tr>
            <th className="text-left px-4 py-2">Method</th>
            <th className="text-right px-4 py-2">{t("Sales")}</th>
            <th className="text-right px-4 py-2">Refunds</th>
            <th className="text-right px-4 py-2">Net</th>
          </tr>
        </thead>
        <tbody className="divide-y divide-border">
          {METHODS_IN_ORDER.map((m) => (
            <tr key={m}>
              <td className="px-4 py-2.5 font-medium">{METHOD_LABEL[m]}</td>
              <td className="px-4 py-2.5 text-right">{formatCurrency(shift.methods[m].sales)}</td>
              <td className="px-4 py-2.5 text-right text-muted-foreground">{Number(shift.methods[m].refunds) > 0 ? `-${formatCurrency(shift.methods[m].refunds)}` : "-"}</td>
              <td className="px-4 py-2.5 text-right font-semibold">{formatCurrency(shift.methods[m].net)}</td>
            </tr>
          ))}
          {(shift.cash_paid_affects_shift || Number(shift.cash_supplier_payments) > 0 || Number(shift.cash_expenses) > 0) && (
            <>
              <tr>
                <td className="px-4 py-2.5 font-medium" colSpan={3}>Cash paid to suppliers</td>
                <td className="px-4 py-2.5 text-right font-semibold">{Number(shift.cash_supplier_payments) > 0 ? `-${formatCurrency(shift.cash_supplier_payments)}` : formatCurrency(0)}</td>
              </tr>
              <tr>
                <td className="px-4 py-2.5 font-medium" colSpan={3}>Cash paid for expenses</td>
                <td className="px-4 py-2.5 text-right font-semibold">{Number(shift.cash_expenses) > 0 ? `-${formatCurrency(shift.cash_expenses)}` : formatCurrency(0)}</td>
              </tr>
            </>
          )}
        </tbody>
      </table>
    </div>
  );
}
