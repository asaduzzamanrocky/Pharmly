"use client";

import { useCallback, useEffect, useState } from "react";
import { Loader2, Printer, RotateCcw } from "lucide-react";
import { toast } from "sonner";
import { Button } from "@/components/ui/button";
import { Dialog, DialogContent, DialogDescription, DialogHeader, DialogTitle } from "@/components/ui/dialog";
import { useAuth } from "@/components/providers/AuthProvider";
import { api, ApiError } from "@/lib/api";
import { METHOD_LABEL, packOptions, type SaleUnitKey } from "@/lib/pos";
import ReceiptOptionsControl, { useReceiptOptions } from "@/components/pos/ReceiptOptions";
import { printReceipt } from "@/lib/receipt";
import { SALE_STATUS, unitText, type SaleDetail, type SaleLine } from "@/lib/sales";
import { breakdown, medicineLabel } from "@/lib/stock";
import { describeError } from "@/lib/useResource";
import { cn, formatCurrency, formatDhakaTime } from "@/lib/utils";

import { useLang } from "@/lib/i18n";
interface ReturnInput {
  unit: SaleUnitKey;
  qty: string;
}

/** Invoice view for one sale: items, payments, past returns, reprint, and (for managers) a new return. */
export default function SaleDetailDialog({
  saleId,
  startInReturn = false,
  onClose,
  onChanged,
}: {
  saleId: number | null;
  startInReturn?: boolean;
  onClose: () => void;
  onChanged?: () => void;
}) {
  const { t } = useLang();
  const { hasRole } = useAuth();
  const canReturn = hasRole("Admin", "Manager");

  const [sale, setSale] = useState<SaleDetail | null>(null);
  const [receiptOptions, setReceiptOptions] = useReceiptOptions();
  const [loading, setLoading] = useState(false);
  const [error, setError] = useState<string | null>(null);

  const [returning, setReturning] = useState(false);
  const [inputs, setInputs] = useState<Record<number, ReturnInput>>({});
  const [reason, setReason] = useState("");
  const [saving, setSaving] = useState(false);
  const [formError, setFormError] = useState<string | null>(null);

  const load = useCallback(async (id: number) => {
    setLoading(true);
    setError(null);
    try {
      setSale(await api.get<SaleDetail>(`/api/sales/${id}`));
    } catch (e) {
      setError(describeError(e).message);
    } finally {
      setLoading(false);
    }
  }, []);

  useEffect(() => {
    const t = setTimeout(() => {
      if (saleId === null) {
        setSale(null);
        return;
      }
      setReturning(startInReturn);
      setReason("");
      setInputs({});
      setFormError(null);
      load(saleId);
    }, 0);
    return () => clearTimeout(t);
  }, [saleId, startInReturn, load]);

  const inputFor = (line: SaleLine): ReturnInput => inputs[line.line_no] ?? { unit: line.sale_unit, qty: "" };

  const sizeOf = (line: SaleLine, unit: SaleUnitKey) =>
    unit === line.sale_unit ? line.unit_size : (packOptions(line.medicine).find((p) => p.key === unit)?.size ?? 1);

  const maxQty = (line: SaleLine, unit: SaleUnitKey) => Math.floor(line.remaining_base_qty / sizeOf(line, unit));

  const returnable = sale?.lines.some((l) => l.remaining_base_qty > 0) ?? false;
  const chosen = sale?.lines.filter((l) => Number(inputFor(l).qty) > 0) ?? [];

  const submit = async () => {
    if (!sale) return;
    setSaving(true);
    setFormError(null);
    try {
      const res = await api.post<{ refund_total: string; refunds: { method: keyof typeof METHOD_LABEL; amount: string }[] }>(
        `/api/sales/${sale.id}/returns`,
        {
          items: chosen.map((l) => ({ line_no: l.line_no, unit: inputFor(l).unit, quantity: Number(inputFor(l).qty) })),
          reason: reason.trim() || undefined,
        },
      );
      toast.success(
        `Return saved. Refund ${formatCurrency(res.refund_total)}: ` + res.refunds.map((r) => `${METHOD_LABEL[r.method]} ${formatCurrency(r.amount)}`).join(" · "),
      );
      setReturning(false);
      setInputs({});
      setReason("");
      await load(sale.id);
      onChanged?.();
    } catch (e) {
      setFormError(e instanceof ApiError ? (Object.values(e.errors)[0]?.[0] ?? e.message) : "Something went wrong.");
    } finally {
      setSaving(false);
    }
  };

  const status = sale ? SALE_STATUS[sale.status] : null;

  return (
    <Dialog open={saleId !== null} onOpenChange={(open) => !open && !saving && onClose()}>
      <DialogContent className="max-w-3xl max-h-[90vh] overflow-y-auto">
        <DialogHeader>
          <DialogTitle className="flex items-center gap-2 flex-wrap">
            {sale?.invoice_no ?? "Invoice"}
            {status && <span className={cn("px-2 py-0.5 rounded-full text-xs font-medium border", status.color)}>{status.label}</span>}
          </DialogTitle>
          <DialogDescription>
            {sale
              ? `${formatDhakaTime(sale.created_at)} · cashier ${sale.cashier ?? "-"}${sale.customer ? ` · ${sale.customer.name} (${sale.customer.phone})` : " · walk-in customer"}`
              : "Loading sale..."}
          </DialogDescription>
        </DialogHeader>

        {loading && !sale && <div className="flex justify-center py-10"><Loader2 className="h-5 w-5 animate-spin text-muted-foreground" /></div>}
        {error && <p className="text-sm text-destructive py-6 text-center">{error}</p>}

        {sale && (
          <div className="space-y-5">
            {/* Items */}
            <div className="rounded-xl border border-border overflow-hidden">
              <table className="w-full text-sm">
                <thead className="bg-muted/40 text-xs text-muted-foreground uppercase tracking-wider">
                  <tr>
                    <th className="text-left px-3 py-2">{t("Item")}</th>
                    <th className="text-left px-3 py-2">{t("Sold")}</th>
                    <th className="text-right px-3 py-2 hidden sm:table-cell">{t("Price")}</th>
                    <th className="text-right px-3 py-2">{t("Total")}</th>
                    <th className="text-left px-3 py-2">{returning ? "Return" : "Returned"}</th>
                  </tr>
                </thead>
                <tbody className="divide-y divide-border">
                  {sale.lines.map((line) => {
                    const input = inputFor(line);
                    const options = packOptions(line.medicine);
                    const max = maxQty(line, input.unit);
                    return (
                      <tr key={line.line_no} className="align-top">
                        <td className="px-3 py-2.5">
                          <p className="font-medium">{medicineLabel(line.medicine)}</p>
                          <p className="text-[11px] text-muted-foreground">
                            Batch {line.batches.map((b) => b.batch_no).join(", ")}
                          </p>
                        </td>
                        <td className="px-3 py-2.5">{unitText(line.medicine, line.sale_unit, line.base_qty / line.unit_size)}</td>
                        <td className="px-3 py-2.5 text-right hidden sm:table-cell">{formatCurrency(Number(line.unit_price) * line.unit_size)}</td>
                        <td className="px-3 py-2.5 text-right">{formatCurrency(Number(line.line_total) + (sale.prices_include_vat ? Number(line.tax_amount) : 0))}</td>
                        <td className="px-3 py-2.5">
                          {returning ? (
                            line.remaining_base_qty > 0 ? (
                              <div className="space-y-1">
                                <div className="flex items-center gap-1.5">
                                  <input
                                    type="number" min={0} max={max} value={input.qty} placeholder="0"
                                    aria-label={`Return quantity for ${line.medicine.name}`}
                                    onChange={(e) => setInputs({ ...inputs, [line.line_no]: { ...input, qty: e.target.value } })}
                                    className="w-16 py-1 px-2 rounded-lg border border-border bg-background text-sm"
                                  />
                                  <select
                                    aria-label={`Return unit for ${line.medicine.name}`}
                                    value={input.unit}
                                    onChange={(e) => setInputs({ ...inputs, [line.line_no]: { unit: e.target.value as SaleUnitKey, qty: "" } })}
                                    className="py-1 px-2 rounded-lg border border-border bg-background text-sm"
                                  >
                                    {options.map((o) => (
                                      <option key={o.key} value={o.key}>{o.label}</option>
                                    ))}
                                  </select>
                                </div>
                                <p className="text-[11px] text-muted-foreground">
                                  up to {max} ({breakdown(line.remaining_base_qty, line.medicine)} left to return)
                                </p>
                              </div>
                            ) : (
                              <span className="text-xs text-muted-foreground">{t("All returned")}</span>
                            )
                          ) : line.returned_base_qty > 0 ? (
                            <span className="text-warning text-xs font-medium">{breakdown(line.returned_base_qty, line.medicine)}</span>
                          ) : (
                            <span className="text-muted-foreground">-</span>
                          )}
                        </td>
                      </tr>
                    );
                  })}
                </tbody>
              </table>
            </div>

            <div className="grid sm:grid-cols-2 gap-5">
              {/* Payments */}
              <div>
                <h3 className="text-xs font-semibold text-muted-foreground uppercase tracking-wider mb-2">{t("Payments")}</h3>
                <ul className="space-y-1.5 text-sm">
                  {sale.payments.map((p) => (
                    <li key={p.id} className="flex justify-between gap-2">
                      <span>
                        {METHOD_LABEL[p.method]}
                        {p.reference && <span className="text-muted-foreground text-xs"> ({p.reference})</span>}
                        {Number(p.refunded) > 0 && <span className="text-warning text-xs"> · refunded {formatCurrency(p.refunded)}</span>}
                      </span>
                      <span className="font-medium">{formatCurrency(p.amount)}</span>
                    </li>
                  ))}
                  {Number(sale.change_given) > 0 && (
                    <li className="flex justify-between text-xs text-muted-foreground">
                      <span>Cash tendered {formatCurrency(sale.amount_paid)}</span>
                      <span>change {formatCurrency(sale.change_given)}</span>
                    </li>
                  )}
                </ul>
              </div>

              {/* Totals */}
              <div className="space-y-1 text-sm">
                <h3 className="text-xs font-semibold text-muted-foreground uppercase tracking-wider mb-2">{t("Totals")}</h3>
                <div className="flex justify-between text-muted-foreground"><span>{t("Subtotal (excl. VAT)")}</span><span>{formatCurrency(sale.subtotal)}</span></div>
                <div className="flex justify-between text-muted-foreground"><span>{sale.prices_include_vat ? "VAT (included in prices)" : "VAT (added)"}</span><span>{formatCurrency(sale.tax_total)}</span></div>
                {Number(sale.discount) > 0 && <div className="flex justify-between text-muted-foreground"><span>{t("Discount")}</span><span>-{formatCurrency(sale.discount)}</span></div>}
                <div className="flex justify-between font-bold text-base pt-1 border-t border-border"><span>{t("Total")}</span><span>{formatCurrency(sale.total)}</span></div>
              </div>
            </div>

            {/* Returns so far */}
            {sale.returns.length > 0 && (
              <div>
                <h3 className="text-xs font-semibold text-muted-foreground uppercase tracking-wider mb-2">{t("Returns")}</h3>
                <ul className="space-y-2">
                  {sale.returns.map((r) => (
                    <li key={r.id} className="rounded-lg border border-border p-3 text-sm">
                      <div className="flex justify-between gap-2">
                        <span className="font-medium">{formatDhakaTime(r.created_at)} · by {r.user ?? "-"}</span>
                        <span className="font-semibold">{formatCurrency(r.refund_total)} refunded</span>
                      </div>
                      <p className="text-xs text-muted-foreground">
                        {r.items.map((i) => `${i.medicine} (batch ${i.batch_no}) ${i.base_qty}`).join(" · ")}
                      </p>
                      <p className="text-xs text-muted-foreground">
                        {r.refunds.map((f) => `${METHOD_LABEL[f.method]} ${formatCurrency(f.amount)}`).join(" · ")}
                        {r.reason && <> · {r.reason}</>}
                      </p>
                    </li>
                  ))}
                </ul>
              </div>
            )}

            {returning && (
              <div className="space-y-2">
                <input
                  type="text" value={reason} onChange={(e) => setReason(e.target.value)} maxLength={255} placeholder={t("Reason for the return (optional)")}
                  className="w-full py-2 px-3 rounded-lg border border-border bg-background text-sm"
                />
                <p className="text-[11px] text-muted-foreground">
                  The stock goes back into the batch it was sold from. The refund goes back by the method(s) the customer paid with,
                  and includes tax and a share of any discount.
                </p>
                {formError && <p className="text-sm text-destructive">{formError}</p>}
              </div>
            )}

            <div className="flex flex-wrap justify-end gap-2 pt-1">
              {returning ? (
                <>
                  <Button variant="outline" onClick={() => { setReturning(false); setFormError(null); }} disabled={saving}>{t("Cancel")}</Button>
                  <Button onClick={submit} disabled={saving || chosen.length === 0}>
                    {saving && <Loader2 className="h-4 w-4 mr-2 animate-spin" />}
                    Return selected items
                  </Button>
                </>
              ) : (
                <>
                  <ReceiptOptionsControl options={receiptOptions} onChange={setReceiptOptions} />
                  <Button variant="outline" onClick={() => printReceipt(sale, receiptOptions)}>
                    <Printer className="h-4 w-4 mr-2" /> {t("Print receipt")}
                  </Button>
                  {canReturn && returnable && (
                    <Button onClick={() => setReturning(true)}>
                      <RotateCcw className="h-4 w-4 mr-2" /> {t("Return items")}
                    </Button>
                  )}
                </>
              )}
            </div>
          </div>
        )}
      </DialogContent>
    </Dialog>
  );
}

