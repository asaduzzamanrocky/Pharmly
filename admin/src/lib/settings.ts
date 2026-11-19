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
  /** Flat home-delivery fee (BDT) for online orders. */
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

export async function saveBusinessSettings(values: BusinessSettings): Promise<BusinessSettings> {
  const saved = await api.put<BusinessSettings>("/api/settings/business", values);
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
  max_discount_percent: "10",
  default_reorder_level: "10",
  session_timeout_minutes: "120",
  receipt_footer: "Thank you for your purchase!",
  online_rx_enabled: "0",
  rx_image_to_ai_enabled: "0",
  delivery_fee: "60.00",
};
