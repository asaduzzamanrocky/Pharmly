// Receipt printing (80 mm thermal style), used by the POS and by the sales pages for reprints.

import { toast } from "sonner";
import { formatCurrency } from "@/lib/utils";
import { METHOD_LABEL, type PaymentMethod, type SaleUnitKey } from "@/lib/pos";

/** What a receipt needs from a sale. The POS response and the sale detail both fit. */
export interface ReceiptSale {
  invoice_no: string;
  created_at: string;
  subtotal: string;
  tax_total: string;
  discount: string;
  total: string;
  amount_paid: string;
  change_given: string;
  items: { line_no: number; sale_unit: SaleUnitKey; unit_size: number; base_qty: number; line_total: string; medicine: { name: string } }[];
  payments: { method: PaymentMethod; amount: string; reference: string | null }[];
}

const toPaisa = (v: string | number) => Math.round(Number(v) * 100);
const fromPaisa = (p: number) => p / 100;


const esc = (s: string) => s.replace(/[&<>"']/g, (c) => `&#${c.charCodeAt(0)};`);

export function printReceipt(sale: ReceiptSale) {
  const lines = new Map<number, { name: string; unit: string; qty: number; total: number }>();
  for (const it of sale.items) {
    const row = lines.get(it.line_no) ?? { name: it.medicine.name, unit: it.sale_unit, qty: 0, total: 0 };
    row.qty += it.base_qty / it.unit_size;
    row.total += toPaisa(it.line_total);
    lines.set(it.line_no, row);
  }
  const rows = [...lines.values()]
    .map(
      (r) =>
        `<tr><td>${esc(r.name)}</td><td class="r">${r.qty} ${r.unit === "unit" ? "pc" : r.unit}</td><td class="r">${formatCurrency(fromPaisa(r.total))}</td></tr>`,
    )
    .join("");
  const when = new Date(sale.created_at).toLocaleString("en-GB", { timeZone: "Asia/Dhaka" });
  const payLines = sale.payments
    .map(
      (p) =>
        `<tr><td>${esc(METHOD_LABEL[p.method])}${p.reference ? ` (${esc(p.reference)})` : ""}</td><td class="r">${formatCurrency(p.amount)}</td></tr>`,
    )
    .join("");

  const html = `<!DOCTYPE html><html><head><title>${esc(sale.invoice_no)}</title><style>
    *{margin:0;padding:0;box-sizing:border-box}
    body{width:80mm;font-family:'Courier New',monospace;font-size:11px;padding:2mm;color:#111}
    .c{text-align:center}.r{text-align:right}.b{font-weight:700}
    hr{border:0;border-top:1px dashed #999;margin:4px 0}
    table{width:100%;border-collapse:collapse}td{padding:1px 0;vertical-align:top}
  </style></head><body>
    <div class="c b" style="font-size:15px">PHARMAFLOW</div>
    <div class="c">SALES INVOICE</div><hr>
    <div>Invoice: <span class="b">${esc(sale.invoice_no)}</span></div><div>${esc(when)}</div><hr>
    <table><tr class="b"><td>Item</td><td class="r">Qty</td><td class="r">Total</td></tr>${rows}</table><hr>
    <table>
      <tr><td>Subtotal</td><td class="r">${formatCurrency(sale.subtotal)}</td></tr>
      <tr><td>Tax</td><td class="r">${formatCurrency(sale.tax_total)}</td></tr>
      ${toPaisa(sale.discount) > 0 ? `<tr><td>Discount</td><td class="r">-${formatCurrency(sale.discount)}</td></tr>` : ""}
      <tr class="b"><td>TOTAL</td><td class="r">${formatCurrency(sale.total)}</td></tr>
    </table><hr>
    <table>
      ${payLines}
      ${toPaisa(sale.change_given) > 0 ? `<tr><td>Cash tendered</td><td class="r">${formatCurrency(sale.amount_paid)}</td></tr><tr><td>Change</td><td class="r">${formatCurrency(sale.change_given)}</td></tr>` : ""}
    </table><hr>
    <div class="c">Thank you!</div>
  </body></html>`;

  const w = window.open("", "_blank", "width=320,height=600");
  if (!w) {
    toast.error("Pop-up blocked. Allow pop-ups to print receipts.");
    return;
  }
  w.document.write(html);
  w.document.close();
  w.focus();
  setTimeout(() => w.print(), 300);
}
