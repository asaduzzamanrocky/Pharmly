// The shop's own details (name, address, BIN, VAT rate...). They mirror /api/settings/business.

import { api } from "@/lib/api";

export interface BusinessSettings {
  shop_name: string;
  shop_address: string;
  shop_phone: string;
  /** NBR Business Identification Number. */
  bin: string;
  /** DGDA drug licence number. */
  licence_no: string;
  /** Standard VAT %, the default for new medicines. */
  vat_rate: string;
  /** "1" = a price already contains VAT (default); "0" = VAT is added on top of the price. */
  prices_include_vat: string;
  /** "1" = receipts are titled TAX INVOICE; otherwise just Receipt. */
  tax_invoice_enabled: string;
  /** Shop identity (Settings > Shop identity). */
  shop_name_bn: string;
  whatsapp: string;
  shop_email: string;
  map_url: string;
  /** "1" = Bangla numerals (০-৯) when the language is Bangla; "0" (default) = 0-9. */
  bangla_digits: string;
  /** "1" = the owner confirms the catalogue is the verified list, not the test catalogue (go-live checklist). */
  catalogue_verified: string;
  /** "1" = the accountant confirmed the VAT mode and the VAT on the delivery charge (go-live checklist). */
  vat_confirmed: string;
  /** Largest bill discount (%) without a Manager / Admin. */
  max_discount_percent: string;
  /** Prefilled reorder level for a new medicine. */
  default_reorder_level: string;
  /** A browser session is signed out after this many idle minutes. */
  session_timeout_minutes: string;
  receipt_footer: string;
  /** "1" when prescription medicines may be ordered online (only after the owner confirms the DGDA rules). */
  online_rx_enabled: string;
  /** "1" when an uploaded prescription image may be sent to the AI provider to be read (Admin only). */
  rx_image_to_ai_enabled: string;
  /** "1" when cash paid to suppliers / for expenses during a shift reduces that shift's expected cash. */
  cash_paid_affects_shift: string;
  /** "1" when sales on account are checked against the customer's credit limit. */
  credit_limit_enabled: string;
  /** BDT limit for customers who have none of their own (0 = no credit). */
  default_credit_limit: string;
  /** Audit entries older than this lose personal free text (never deleted); at least 90. */
  audit_retention_days: string;
  /** Customer chat messages older than this lose their text (rows kept); at least 30. */
  chat_retention_days: string;
  /** Closed agent tasks lose notes and personal text this many days after they closed (rows kept); at least 30. */
  task_note_retention_days: string;
  /** Closed medicine requests lose name, phone and note this many days after closing (rows kept); at least 30. */
  request_retention_days: string;
  /** Flat home-delivery fee (BDT) for online orders. */
  /** 1 = online delivery uses zones, partners and rates (an order needs a deliverable area or pickup); 0 = the flat fee. */
  delivery_zones_enabled: string;
  delivery_fee: string;
}

let cached: Promise<BusinessSettings> | null = null;

/** Read once, then reuse: every receipt needs these and they rarely change. */
export function getBusinessSettings(force = false): Promise<BusinessSettings> {
  if (!cached || force) {
    cached = api.get<BusinessSettings>("/api/settings/business").catch((e) => {
      cached = null;
      throw e;
    });
  }
  return cached;
}

/** These moved to Settings > Shop identity: the Business page neither edits nor sends them. */
const IDENTITY_KEYS = ["shop_name", "shop_name_bn", "shop_address", "shop_phone", "bin", "licence_no", "whatsapp", "shop_email", "map_url"] as const;

export async function saveBusinessSettings(values: BusinessSettings): Promise<BusinessSettings> {
  const body: Partial<BusinessSettings> = { ...values };
  for (const k of IDENTITY_KEYS) delete body[k];
  const saved = await api.put<BusinessSettings>("/api/settings/business", body);
  cached = Promise.resolve(saved);
  return saved;
}

/** The default reorder level has its own endpoint: an Admin or a Manager may change it (everything else here is Admin only). */
export async function saveReorderLevel(level: string): Promise<BusinessSettings> {
  const saved = await api.put<BusinessSettings>("/api/settings/stock-defaults", { default_reorder_level: level });
  cached = Promise.resolve(saved);
  return saved;
}

/** Shown if the settings cannot be loaded, so a receipt can still be printed. */
export const FALLBACK_SETTINGS: BusinessSettings = {
  shop_name: "PharmaFlow Pharmacy",
  shop_address: "",
  shop_phone: "",
  bin: "",
  licence_no: "",
  vat_rate: "0.00",
  prices_include_vat: "1",
  tax_invoice_enabled: "0",
  bangla_digits: "0",
  shop_name_bn: "",
  whatsapp: "",
  shop_email: "",
  map_url: "",
  catalogue_verified: "0",
  vat_confirmed: "0",
  max_discount_percent: "10",
  default_reorder_level: "10",
  session_timeout_minutes: "120",
  receipt_footer: "Thank you for your purchase!",
  online_rx_enabled: "0",
  rx_image_to_ai_enabled: "0",
  cash_paid_affects_shift: "0",
  credit_limit_enabled: "0",
  default_credit_limit: "0.00",
  audit_retention_days: "365",
  chat_retention_days: "90",
  task_note_retention_days: "90",
  request_retention_days: "90",
  delivery_zones_enabled: "0",
  delivery_fee: "60.00",
};
