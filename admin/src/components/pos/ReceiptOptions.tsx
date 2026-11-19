"use client";

import { useEffect, useState } from "react";
import { cn } from "@/lib/utils";
import { DEFAULT_RECEIPT_OPTIONS, type ReceiptLang, type ReceiptOptions, type ReceiptWidth } from "@/lib/receipt";

import { useLang } from "@/lib/i18n";
const STORAGE_KEY = "pharmaflow-receipt-options";

/** The chosen paper width and language, remembered in this browser (this printer / this counter). */
export function useReceiptOptions() {
  const [options, setOptions] = useState<ReceiptOptions>(DEFAULT_RECEIPT_OPTIONS);

  useEffect(() => {
    const t = setTimeout(() => {
      try {
        const saved = JSON.parse(localStorage.getItem(STORAGE_KEY) ?? "null") as Partial<ReceiptOptions> | null;
        if (saved && (saved.width === "58" || saved.width === "80") && (saved.lang === "en" || saved.lang === "bn")) {
          setOptions({ width: saved.width, lang: saved.lang });
        }
      } catch {
        /* no saved choice, or storage is blocked: keep the defaults */
      }
    }, 0);
    return () => clearTimeout(t);
  }, []);

  const update = (next: ReceiptOptions) => {
    setOptions(next);
    try {
      localStorage.setItem(STORAGE_KEY, JSON.stringify(next));
    } catch {
      /* not saved, still used for this print */
    }
  };

  return [options, update] as const;
}

function Segment<T extends string>({
  value,
  choices,
  onChange,
  label,
}: {
  value: T;
  choices: { key: T; label: string }[];
  onChange: (v: T) => void;
  label: string;
}) {
  return (
    <div role="group" aria-label={label} className="flex gap-0.5 p-0.5 rounded-lg bg-muted">
      {choices.map((c) => (
        <button
          key={c.key}
          type="button"
          onClick={() => onChange(c.key)}
          aria-pressed={value === c.key}
          className={cn(
            "px-2.5 py-1 rounded-md text-[11px] font-semibold transition-colors",
            value === c.key ? "bg-card text-accent shadow-sm" : "text-muted-foreground hover:text-foreground",
          )}
        >
          {c.label}
        </button>
      ))}
    </div>
  );
}

/** Paper width (58 / 80 mm) and receipt language (English / Bangla). */
export default function ReceiptOptionsControl({ options, onChange }: { options: ReceiptOptions; onChange: (o: ReceiptOptions) => void }) {
  const { t } = useLang();
  return (
    <div className="flex flex-wrap items-center gap-2">
      <Segment<ReceiptWidth>
        label={t("Paper width")}
        value={options.width}
        onChange={(width) => onChange({ ...options, width })}
        choices={[{ key: "58", label: "58 mm" }, { key: "80", label: "80 mm" }]}
      />
      <Segment<ReceiptLang>
        label={t("Receipt language")}
        value={options.lang}
        onChange={(lang) => onChange({ ...options, lang })}
        choices={[{ key: "en", label: "English" }, { key: "bn", label: "বাংলা" }]}
      />
    </div>
  );
}
