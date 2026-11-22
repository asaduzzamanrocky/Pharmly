"use client";

import { appPath } from "@/lib/basePath";
import { createContext, Fragment, useCallback, useContext, useEffect, useState, type ReactNode } from "react";
import { api } from "@/lib/api";
import { banglaDigits, setBanglaDigits } from "@/lib/utils";

export type Lang = "en" | "bn";

/**
 * Bangla for the admin. English text is the key, so a screen that is not translated yet simply stays in
 * English. Covered: the menus, breadcrumbs and the Point of Sale. Add more lines here to translate more.
 */
const bn: Record<string, string> = {
  // header
  Home: "হোম",
  "Sign Out": "সাইন আউট",
  "Switch language": "ভাষা পরিবর্তন",
  // menu groups
  Dashboard: "ড্যাশবোর্ড",
  Inventory: "ইনভেন্টরি",
  Sales: "বিক্রয়",
  Purchases: "ক্রয়",
  Customers: "গ্রাহক",
  Prescriptions: "প্রেসক্রিপশন",
  Finance: "হিসাব",
  Reports: "রিপোর্ট",
  "AI Agents": "এআই এজেন্ট",
  "Staff & Access": "কর্মী ও অনুমতি",
  Notifications: "নোটিফিকেশন",
  Settings: "সেটিংস",
  "Help & Support": "সাহায্য",
  Authentication: "লগইন",
  // inventory
  Medicines: "ওষুধ",
  Categories: "ক্যাটেগরি",
  Generics: "জেনেরিক",
  "Drug Classes": "ওষুধের শ্রেণি",
  Brands: "ব্র্যান্ড",
  Units: "একক",
  "Receive Stock": "স্টক গ্রহণ",
  Batches: "ব্যাচ",
  "Controlled Drugs": "নিয়ন্ত্রিত ওষুধ",
  "Stock Levels": "স্টকের পরিমাণ",
  "Expiry Management": "মেয়াদ ব্যবস্থাপনা",
  "Stock Adjustments": "স্টক সমন্বয়",
  "Stock Transfers": "স্টক স্থানান্তর",
  "Barcode Management": "বারকোড",
  // sales
  "Point of Sale": "পয়েন্ট অব সেল",
  "All Sales": "সব বিক্রয়",
  "Online Orders": "অনলাইন অর্ডার",
  "Sales Returns": "বিক্রয় ফেরত",
  Invoices: "ইনভয়েস",
  Quotations: "কোটেশন",
  // purchases
  "Purchase Orders": "ক্রয় আদেশ",
  "All Purchases": "সব ক্রয়",
  "Purchase Returns": "ক্রয় ফেরত",
  Suppliers: "সরবরাহকারী",
  "Supplier Dues": "সরবরাহকারীর পাওনা",
  "Goods Received": "পণ্য গ্রহণ",
  // customers
  "All Customers": "সব গ্রাহক",
  Doctors: "ডাক্তার",
  "Customer Dues": "গ্রাহকের বাকি",
  "Customer Groups": "গ্রাহক গ্রুপ",
  Transactions: "লেনদেন",
  "Prescription Queue": "প্রেসক্রিপশন তালিকা",
  // finance
  Payments: "পেমেন্ট",
  Expenses: "খরচ",
  Income: "আয়",
  "Cash Register": "ক্যাশ রেজিস্টার",
  "Shift History": "শিফট ইতিহাস",
  // reports
  "Sales Reports": "বিক্রয় রিপোর্ট",
  "Purchase Reports": "ক্রয় রিপোর্ট",
  "Inventory Reports": "ইনভেন্টরি রিপোর্ট",
  "Expiry Reports": "মেয়াদ রিপোর্ট",
  "Profit & Loss": "লাভ-ক্ষতি",
  "Tax Reports": "ভ্যাট রিপোর্ট",
  "Customer Dues Report": "গ্রাহকের বাকি রিপোর্ট",
  "Supplier Dues Report": "সরবরাহকারীর পাওনা রিপোর্ট",
  "Controlled Drug Report": "নিয়ন্ত্রিত ওষুধ রিপোর্ট",
  "Agent Inbox": "এজেন্ট ইনবক্স",
  "Staff Members": "কর্মী",
  Roles: "ভূমিকা",
  Permissions: "অনুমতি",
  // settings
  General: "সাধারণ",
  "Pharmacy Profile": "ফার্মেসির তথ্য",
  Business: "ব্যবসা",
  Branches: "শাখা",
  "Audit Log": "অডিট লগ",
  Tax: "ভ্যাট",
  Payment: "পেমেন্ট",
  Invoice: "ইনভয়েস",
  Security: "নিরাপত্তা",
  Appearance: "চেহারা",
  Profile: "প্রোফাইল",
  // POS
  Controlled: "নিয়ন্ত্রিত",
  "Out of stock": "স্টকে নেই",
  "Shift opened. You can sell now.": "শিফট চালু হয়েছে। এখন বিক্রি করতে পারেন।",
  "No open cash register shift": "কোনো ক্যাশ শিফট খোলা নেই",
  "Open a shift with the cash in the drawer to start selling.": "বিক্রি শুরু করতে ড্রয়ারে থাকা নগদ টাকা দিয়ে শিফট খুলুন।",
  "Opening cash": "শুরুর নগদ",
  "Search brand, generic name, strength or scan a barcode...": "ব্র্যান্ড, জেনেরিক নাম, শক্তি লিখুন বা বারকোড স্ক্যান করুন...",
  "Current Order": "বর্তমান অর্ডার",
  "Cart is empty": "কার্ট খালি",
  "Patient name": "রোগীর নাম",
  "Patient phone": "রোগীর ফোন",
  "Enter the patient name, phone and choose the doctor.": "রোগীর নাম, ফোন দিন এবং ডাক্তার বাছাই করুন।",
  Discount: "ছাড়",
  "Discount type": "ছাড়ের ধরন",
  "Discount given": "দেওয়া ছাড়",
  Total: "মোট",
  Paid: "পরিশোধ",
  Change: "ফেরত",
  "Remove payment": "পেমেন্ট সরান",
  "Payment amount": "পেমেন্টের পরিমাণ",
  "Payment reference": "ট্রানজেকশন আইডি",
  "No similar product is in stock.": "অনুরূপ কোনো পণ্য স্টকে নেই।",
  "Information only. Ask the pharmacist before offering this.": "শুধু তথ্যের জন্য। দেওয়ার আগে ফার্মাসিস্টকে জিজ্ঞাসা করুন।",
};

interface LangContext {
  lang: Lang;
  setLang: (l: Lang) => void;
  /**
   * Translates an English text; unknown texts stay in English. `{name}` placeholders are filled from `vars` (numbers, medicine names and
   * strengths are passed in as vars and are never translated). Digits become ০-৯ only when the shop turned that on.
   */
  t: (text: string, vars?: Record<string, string | number | null | undefined>) => string;
  /** A number (or any text with digits) as it should be shown: 0-9 by default, ০-৯ when the language is Bangla and the setting is on. */
  n: (value: string | number) => string;
}

const Ctx = createContext<LangContext>({ lang: "en", setLang: () => {}, t: (s, v) => fill(s, v), n: (v) => String(v) });

/** Fills {name} placeholders. A placeholder with no value stays as written. */
export function fill(text: string, vars?: Record<string, string | number | null | undefined>): string {
  return vars ? text.replace(/\{([A-Za-z_]\w*)\}/g, (m, k) => (k in vars ? String(vars[k] ?? "") : m)) : text;
}

const KEY = "pharmaflow.admin.lang";

export function LangProvider({ children }: { children: ReactNode }) {
  const [lang, setLangState] = useState<Lang>("en");
  const [digits, setDigits] = useState(false);

  // The choice is remembered per browser (this counter's PC). Read after mount to avoid a hydration mismatch.
  useEffect(() => {
    const id = setTimeout(() => {
      try {
        if (window.localStorage.getItem(KEY) === "bn") setLangState("bn");
      } catch {
        /* storage blocked: stay English */
      }
    }, 0);
    return () => clearTimeout(id);
  }, []);

  const setLang = useCallback((l: Lang) => {
    setLangState(l);
    try {
      window.localStorage.setItem(KEY, l);
    } catch {
      /* ignore */
    }
    // Remember it on the server too, so the SMS, messages and error texts the API sends this user follow it. Best effort; not on the login page.
    if (typeof window !== "undefined" && !appPath(window.location.pathname).startsWith("/login")) api.put("/api/user/language", { language: l }).catch(() => {});
  }, []);

  // "Bangla numerals" is a shop setting (Settings > Business). Only looked up when the language is Bangla.
  useEffect(() => {
    if (lang !== "bn" || appPath(window.location.pathname).startsWith("/login")) return;
    let alive = true;
    import("@/lib/settings").then(({ getBusinessSettings }) =>
      getBusinessSettings()
        .then((s) => alive && setDigits(s.bangla_digits === "1"))
        .catch(() => {}),
    );
    return () => {
      alive = false;
    };
  }, [lang]);

  const on = lang === "bn" && digits;
  setBanglaDigits(on);

  const n = useCallback((v: string | number) => (on ? banglaDigits(String(v)) : String(v)), [on]);
  const t = useCallback(
    (text: string, vars?: Record<string, string | number | null | undefined>) => {
      const template = lang === "bn" ? (bn[text] ?? text) : text;
      if (!on) return fill(template, vars);
      // Digits become ০-৯ in the fixed words and in numbers; names, strengths and other text passed in `vars` are never changed.
      const shown = vars ? Object.fromEntries(Object.entries(vars).map(([k, v]) => [k, typeof v === "number" ? banglaDigits(String(v)) : v])) : vars;
      return fill(banglaDigits(template), shown);
    },
    [lang, on],
  );

  // Switching the language remounts the screen, so every number and text is drawn again in the new language.
  return (
    <Ctx.Provider value={{ lang, setLang, t, n }}>
      <Fragment key={`${lang}-${on}`}>{children}</Fragment>
    </Ctx.Provider>
  );
}

export function useLang() {
  return useContext(Ctx);
}
