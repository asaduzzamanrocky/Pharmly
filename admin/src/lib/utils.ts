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
