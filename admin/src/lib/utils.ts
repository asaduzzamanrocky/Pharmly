import { clsx, type ClassValue } from "clsx";
import { twMerge } from "tailwind-merge";

export function cn(...inputs: ClassValue[]) {
  return twMerge(clsx(inputs));
}

const BN_DIGITS = "০১২৩৪৫৬৭৮৯";
/** 0-9 -> ০-৯ (only the digits; letters, signs and separators stay). */
export function banglaDigits(text: string): string {
  return text.replace(/[0-9]/g, (d) => BN_DIGITS[Number(d)]);
}

/** Set by the language provider: true when the language is Bangla AND the shop turned "Bangla numerals" on. Default: digits as today. */
let useBanglaDigits = false;
export function setBanglaDigits(on: boolean) {
  useBanglaDigits = on;
}

export function formatCurrency(amount: number | string): string {
  const text = formatCurrencyPlain(amount);
  return useBanglaDigits ? banglaDigits(text) : text;
}

function formatCurrencyPlain(amount: number | string): string {
  const value = typeof amount === "string" ? parseFloat(amount) : amount;
  // Bangladeshi Taka, with South Asian digit grouping (e.g. ৳1,23,456.00)
  return "৳" + (Number.isFinite(value) ? value : 0).toLocaleString("en-IN", {
    minimumFractionDigits: 2,
    maximumFractionDigits: 2,
  });
}

export function formatDate(date: Date | string): string {
  const d = typeof date === "string" ? new Date(date) : date;
  return d.toLocaleDateString("en-US", {
    year: "numeric",
    month: "short",
    day: "numeric",
  });
}

/** Date and time in the shop's timezone (Asia/Dhaka), e.g. "19 Nov 2026, 02:30 am". */
export function formatDhakaTime(date: Date | string): string {
  const d = typeof date === "string" ? new Date(date) : date;
  return d.toLocaleString("en-GB", {
    timeZone: "Asia/Dhaka",
    day: "2-digit",
    month: "short",
    year: "numeric",
    hour: "2-digit",
    minute: "2-digit",
  });
}

export function formatDateTime(date: Date | string): string {
  const d = typeof date === "string" ? new Date(date) : date;
  return d.toLocaleDateString("en-US", {
    year: "numeric",
    month: "short",
    day: "numeric",
    hour: "2-digit",
    minute: "2-digit",
  });
}

export function generateId(): string {
  return Math.random().toString(36).substring(2, 15);
}

export function generateInvoiceNumber(): string {
  const prefix = "PH";
  const date = new Date();
  const year = date.getFullYear().toString().slice(-2);
  const month = (date.getMonth() + 1).toString().padStart(2, "0");
  const random = Math.floor(Math.random() * 10000).toString().padStart(4, "0");
  return `${prefix}${year}${month}-${random}`;
}

export function getStockStatus(
  quantity: number,
  reorderLevel: number
): "in-stock" | "low-stock" | "out-of-stock" {
  if (quantity <= 0) return "out-of-stock";
  if (quantity <= reorderLevel) return "low-stock";
  return "in-stock";
}

export function getStockStatusColor(status: "in-stock" | "low-stock" | "out-of-stock"): string {
  switch (status) {
    case "in-stock":
      return "bg-success/10 text-success border-success/20";
    case "low-stock":
      return "bg-warning/10 text-warning border-warning/20";
    case "out-of-stock":
      return "bg-destructive/10 text-destructive border-destructive/20";
  }
}

export function getExpiryStatus(expiryDate: string): {
  label: string;
  color: string;
  daysUntil: number;
} {
  const now = new Date();
  const expiry = new Date(expiryDate);
  const diffTime = expiry.getTime() - now.getTime();
  const daysUntil = Math.ceil(diffTime / (1000 * 60 * 60 * 24));

  if (daysUntil < 0) {
    return { label: "Expired", color: "bg-destructive/10 text-destructive", daysUntil };
  }
  if (daysUntil <= 7) {
    return { label: "Expiring in 7 days", color: "bg-destructive/10 text-destructive", daysUntil };
  }
  if (daysUntil <= 30) {
    return { label: "Expiring in 30 days", color: "bg-warning/10 text-warning", daysUntil };
  }
  if (daysUntil <= 60) {
    return { label: "Expiring in 60 days", color: "bg-warning/10 text-warning", daysUntil };
  }
  if (daysUntil <= 90) {
    return { label: "Expiring in 90 days", color: "bg-info/10 text-info", daysUntil };
  }
  return { label: "Valid", color: "bg-success/10 text-success", daysUntil };
}
