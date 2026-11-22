// Receipt printing for the POS and for reprints from the sales pages.
// The title is "Receipt" unless the shop has turned on tax_invoice_enabled (then "TAX INVOICE").
// A sale remembers its VAT mode: prices_include_vat = VAT is inside the price, otherwise it was added on top.
// 58 mm or 80 mm thermal layout, English or Bangla labels, shop details and BIN from the
// business settings, and VAT shown per line and per rate (the fields an NBR tax invoice needs:
// seller name, address and BIN, invoice number, date and time, item, quantity, price, VAT, total).

import { withBase } from "@/lib/basePath";
import { toast } from "sonner";
import { banglaDigits, formatCurrency } from "@/lib/utils";
import { METHOD_LABEL, type SaleMethod, type SaleUnitKey } from "@/lib/pos";
import { FALLBACK_SETTINGS, getBusinessSettings, type BusinessSettings } from "@/lib/settings";

export interface ReceiptItem {
  line_no: number;
  sale_unit: SaleUnitKey;
  unit_size: number;
  base_qty: number;
  /** Per smallest unit. */
  unit_price: string;
  tax_amount: string;
  /** VAT % that applied when it was sold. */
  tax_rate: string;
  line_total: string;
  medicine: { name: string; strength?: string };
}

/** What a receipt needs from a sale. The POS response and the sale detail both fit. */
export interface ReceiptSale {
  invoice_no: string;
  created_at: string;
  subtotal: string;
  tax_total: string;
  /** true = the prices on this sale already contain VAT. Missing on old data = VAT was added on top. */
  prices_include_vat?: boolean;
  discount: string;
  /** Set when the discount was given as a percentage. */
  discount_percent?: string | null;
  total: string;
  amount_paid: string;
  change_given: string;
  items: ReceiptItem[];
  payments: { method: SaleMethod; amount: string; reference: string | null }[];
  customer?: { name: string; phone: string } | null;
  /** Sale detail has `cashier`, the POS response has `user`. */
  cashier?: string | null;
  user?: { name: string } | null;
}

export type ReceiptWidth = "58" | "80";
export type ReceiptLang = "en" | "bn";

export interface ReceiptOptions {
  width: ReceiptWidth;
  lang: ReceiptLang;
}

export const DEFAULT_RECEIPT_OPTIONS: ReceiptOptions = { width: "80", lang: "en" };

const LABELS = {
  en: {
    title: "RECEIPT",
    taxInvoice: "TAX INVOICE",
    bin: "BIN",
    licence: "Drug licence",
    phone: "Phone",
    invoice: "Invoice",
    date: "Date",
    cashier: "Cashier",
    customer: "Customer",
    item: "Item",
    total: "Total",
    vat: "VAT",
    subtotal: "Subtotal (excl. VAT)",
    discount: "Discount",
    grandTotal: "TOTAL",
    paid: "Paid",
    tendered: "Cash tendered",
    change: "Change",
    unit: { unit: "pc", strip: "strip", box: "box" } as Record<SaleUnitKey, string>,
    method: METHOD_LABEL as Record<SaleMethod, string>,
    vatIncluded: "Prices include VAT",
    vatAdded: "VAT is added to the prices",
  },
  bn: {
    title: "রসিদ",
    taxInvoice: "কর চালান",
    bin: "বিআইএন",
    licence: "ড্রাগ লাইসেন্স",
    phone: "ফোন",
    invoice: "চালান নং",
    date: "তারিখ",
    cashier: "বিক্রেতা",
    customer: "ক্রেতা",
    item: "পণ্য",
    total: "মোট",
    vat: "ভ্যাট",
    subtotal: "সাবটোটাল (ভ্যাট ছাড়া)",
    discount: "ছাড়",
    grandTotal: "সর্বমোট",
    paid: "পরিশোধ",
    tendered: "নগদ প্রদান",
    change: "ফেরত",
    unit: { unit: "পিস", strip: "স্ট্রিপ", box: "বক্স" } as Record<SaleUnitKey, string>,
    method: { cash: "ক্যাশ", card: "কার্ড", bkash: "bKash", nagad: "Nagad", due: "বাকি (অ্যাকাউন্টে)" } as Record<SaleMethod, string>,
    vatIncluded: "মূল্যে ভ্যাট অন্তর্ভুক্ত",
    vatAdded: "মূল্যের সাথে ভ্যাট যোগ হয়েছে",
  },
} as const;

/**
 * Bangla receipts embed Hind Siliguri (Latin + Bangla, SIL Open Font License, served from /fonts) so the conjuncts print correctly even on a
 * counter PC that has no Bangla font. A root-relative URL works in the print window and in the settings preview (both inherit the page's origin).
 */
export const BANGLA_FONT_FAMILY = "Hind Siliguri";
const BANGLA_FONT_CSS = `
    @font-face { font-family: '${BANGLA_FONT_FAMILY}'; font-weight: 400; src: url('${withBase("/fonts/HindSiliguri-Regular.ttf")}') format('truetype'); }
    @font-face { font-family: '${BANGLA_FONT_FAMILY}'; font-weight: 700 800; src: url('${withBase("/fonts/HindSiliguri-Bold.ttf")}') format('truetype'); }`;

const toPaisa = (v: string | number) => Math.round(Number(v) * 100);
const fromPaisa = (p: number) => p / 100;
const esc = (s: string) => s.replace(/[&<>"']/g, (c) => `&#${c.charCodeAt(0)};`);
/** Names, phone numbers, BIN, licence and invoice numbers keep their digits (0-9) even when Bangla numerals are on. */
const keep = (s: string) => `<span class="keep">${esc(s)}</span>`;
const rateText = (rate: string) => `${Number(rate)}%`;

/** The receipt as a complete HTML document. Pure: the same sale always gives the same page. */
export function buildReceiptHtml(sale: ReceiptSale, settings: BusinessSettings, options: ReceiptOptions): string {
  const t = LABELS[options.lang];
  const narrow = options.width === "58";
  const when = new Date(sale.created_at).toLocaleString("en-GB", { timeZone: "Asia/Dhaka" });
  const cashier = sale.cashier ?? sale.user?.name ?? "";
  const includeVat = sale.prices_include_vat === true;
  const title = settings.tax_invoice_enabled === "1" ? t.taxInvoice : t.title;

  // One printed line per cart line: a line taken from two batches is still one line.
  const lines = new Map<number, { name: string; qty: number; unit: SaleUnitKey; unitPrice: number; total: number; vat: number; rate: string }>();
  for (const it of sale.items) {
    const row = lines.get(it.line_no) ?? {
      name: it.medicine.strength ? `${it.medicine.name} ${it.medicine.strength}` : it.medicine.name,
      qty: 0,
      unit: it.sale_unit,
      unitPrice: toPaisa(it.unit_price) * it.unit_size,
      total: 0,
      vat: 0,
      rate: it.tax_rate,
    };
    row.qty += it.base_qty / it.unit_size;
    // What the customer paid for the line: the net amount plus its VAT (in both VAT modes).
    row.total += toPaisa(it.line_total) + (includeVat ? toPaisa(it.tax_amount) : 0);
    row.vat += toPaisa(it.tax_amount);
    lines.set(it.line_no, row);
  }

  const itemRows = [...lines.values()]
    .map(
      (r) => `<div class="item">
        <div class="name">${keep(r.name)}</div>
        <div class="row"><span>${r.qty} ${t.unit[r.unit]} &times; ${formatCurrency(fromPaisa(r.unitPrice))}${Number(r.rate) > 0 ? ` &middot; ${t.vat} ${rateText(r.rate)}` : ""}</span><span>${formatCurrency(fromPaisa(r.total))}</span></div>
      </div>`,
    )
    .join("");

  // VAT per rate. Only rates that were actually charged.
  const byRate = new Map<string, { base: number; vat: number }>();
  for (const it of sale.items) {
    if (toPaisa(it.tax_amount) === 0 && Number(it.tax_rate) === 0) continue;
    const key = String(Number(it.tax_rate));
    const row = byRate.get(key) ?? { base: 0, vat: 0 };
    row.base += toPaisa(it.line_total);
    row.vat += toPaisa(it.tax_amount);
    byRate.set(key, row);
  }
  const vatRows = [...byRate.entries()]
    .sort((a, b) => Number(a[0]) - Number(b[0]))
    .map(([rate, v]) => `<div class="row"><span>${t.vat} ${rate}%</span><span>${formatCurrency(fromPaisa(v.vat))}</span></div>`)
    .join("");

  const payRows = sale.payments
    .map(
      (p) =>
        `<div class="row"><span>${esc(t.method[p.method])}${p.reference ? ` (${keep(p.reference)})` : ""}</span><span>${formatCurrency(p.amount)}</span></div>`,
    )
    .join("");
  const changeRows =
    toPaisa(sale.change_given) > 0
      ? `<div class="row"><span>${t.tendered}</span><span>${formatCurrency(sale.amount_paid)}</span></div>
         <div class="row"><span>${t.change}</span><span>${formatCurrency(sale.change_given)}</span></div>`
      : "";

  const header = [
    settings.shop_address && `<div class="small">${keep(settings.shop_address)}</div>`,
    settings.shop_phone && `<div class="small">${t.phone}: ${keep(settings.shop_phone)}</div>`,
    settings.bin && `<div class="small bold">${t.bin}: ${keep(settings.bin)}</div>`,
    settings.licence_no && `<div class="small">${t.licence}: ${keep(settings.licence_no)}</div>`,
  ]
    .filter(Boolean)
    .join("");

  const html = `<!DOCTYPE html><html lang="${options.lang}"><head><meta charset="utf-8"><title>${esc(sale.invoice_no)}</title><style>${options.lang === "bn" ? BANGLA_FONT_CSS : ""}
    @page { size: ${options.width}mm auto; margin: 0; }
    * { margin: 0; padding: 0; box-sizing: border-box; }
    body { width: ${narrow ? 54 : 76}mm; margin: 0 auto; padding: 2mm 0; font-family: ${options.lang === "bn" ? `'${BANGLA_FONT_FAMILY}', ` : ""}'Nirmala UI', 'Segoe UI', Arial, sans-serif;
           font-size: ${narrow ? 10 : 11.5}px; line-height: 1.35; color: #111; }
    .c { text-align: center; } .bold { font-weight: 700; } .small { font-size: ${narrow ? 9 : 10}px; }
    .shop { font-size: ${narrow ? 14 : 17}px; font-weight: 800; }
    .title { font-weight: 700; letter-spacing: 1px; margin: 3px 0; }
    hr { border: 0; border-top: 1px dashed #777; margin: 4px 0; }
    .row { display: flex; justify-content: space-between; gap: 6px; }
    .row span:last-child { white-space: nowrap; }
    .item { margin-bottom: 3px; } .item .name { font-weight: 600; }
    .total { font-size: ${narrow ? 12 : 14}px; font-weight: 800; }
    .foot { margin-top: 4px; }
  </style></head><body>
    <div class="c shop">${keep(options.lang === "bn" && settings.shop_name_bn ? settings.shop_name_bn : settings.shop_name)}</div>
    <div class="c">${header}</div>
    <div class="c title">${title}</div><hr>
    <div class="row"><span>${t.invoice}</span><span class="bold">${keep(sale.invoice_no)}</span></div>
    <div class="row"><span>${t.date}</span><span>${esc(when)}</span></div>
    ${cashier ? `<div class="row"><span>${t.cashier}</span><span>${keep(cashier)}</span></div>` : ""}
    ${sale.customer ? `<div class="row"><span>${t.customer}</span><span>${keep(sale.customer.name)}</span></div>` : ""}
    <hr>
    <div class="row bold"><span>${t.item}</span><span>${t.total}</span></div>
    ${itemRows}<hr>
    <div class="row"><span>${t.subtotal}</span><span>${formatCurrency(sale.subtotal)}</span></div>
    ${vatRows}
    ${vatRows ? `<div class="small">${includeVat ? t.vatIncluded : t.vatAdded}</div>` : ""}
    ${toPaisa(sale.discount) > 0 ? `<div class="row"><span>${t.discount}${sale.discount_percent ? ` (${Number(sale.discount_percent)}%)` : ""}</span><span>-${formatCurrency(sale.discount)}</span></div>` : ""}
    <div class="row total"><span>${t.grandTotal}</span><span>${formatCurrency(sale.total)}</span></div>
    <hr>
    ${payRows}${changeRows}
    <hr>
    <div class="c foot">${esc(settings.receipt_footer)}</div>
  </body></html>`;
  // Bangla numerals only when the shop asked for them; only the visible text changes (never tags or the style block).
  return options.lang === "bn" && settings.bangla_digits === "1" ? html.split(/(<style[\s\S]*?<\/style>|<span class="keep">[\s\S]*?<\/span>|<[^>]*>)/).map((part, i) => (i % 2 === 0 ? banglaDigits(part) : part)).join("") : html;
}

/**
 * Open the print window straight away (so the browser treats it as part of the click and does
 * not block it), fill it once the shop settings are known, then print.
 */
export async function printReceipt(sale: ReceiptSale, options: ReceiptOptions = DEFAULT_RECEIPT_OPTIONS): Promise<void> {
  const w = window.open("", "_blank", `width=${options.width === "58" ? 300 : 380},height=640`);
  if (!w) {
    toast.error("Pop-up blocked. Allow pop-ups to print receipts.");
    return;
  }
  w.document.write("<p style=\"font-family:sans-serif;padding:8px\">Preparing receipt...</p>");

  let settings = FALLBACK_SETTINGS;
  try {
    settings = await getBusinessSettings();
  } catch {
    toast.warning("Could not load the shop details; printing with defaults.");
  }

  w.document.open();
  w.document.write(buildReceiptHtml(sale, settings, options));
  w.document.close();
  w.focus();
  // Print once the embedded Bangla font is loaded (or after a short wait if the browser cannot tell).
  const ready = w.document.fonts?.ready ?? Promise.resolve();
  Promise.race([ready, new Promise((r) => setTimeout(r, 1500))]).then(() => setTimeout(() => w.print(), 100));
}
