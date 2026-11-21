"use client";

import { useEffect, useRef, useState } from "react";
import { Loader2, Plus, Search } from "lucide-react";
import NewMedicineDialog from "@/components/stock/NewMedicineDialog";
import { useLang } from "@/lib/i18n";
import { searchCatalogue, type CatalogueItem } from "@/lib/catalogue";

/**
 * Search-as-you-type over the whole medicine catalogue (brand, generic, strength, manufacturer, barcode; typing mistakes are forgiven). Used where
 * stock is added. Clicking a result hands the full item (pack sizes, suggested price, last purchase price) to the screen. If the medicine is not
 * there, "Add a new medicine" opens a quick form that checks for look-alikes first.
 */
export default function CatalogueSearch({ onPick, supplierId, placeholder, testId = "catalogue-search" }: { onPick: (m: CatalogueItem) => void; supplierId?: number | null; placeholder?: string; testId?: string }) {
  const { t } = useLang();
  const [term, setTerm] = useState("");
  const [rows, setRows] = useState<CatalogueItem[]>([]);
  const [busy, setBusy] = useState(false);
  const [searched, setSearched] = useState(false);
  const [adding, setAdding] = useState(false);
  const seq = useRef(0);

  useEffect(() => {
    const q = term.trim();
    const id = ++seq.current;
    const timer = setTimeout(async () => {
      if (!q) {
        setRows([]);
        setSearched(false);
        return;
      }
      setBusy(true);
      try {
        const res = await searchCatalogue(q, supplierId);
        if (id === seq.current) {
          setRows(res);
          setSearched(true);
        }
      } catch {
        if (id === seq.current) setRows([]);
      } finally {
        if (id === seq.current) setBusy(false);
      }
    }, 250);
    return () => clearTimeout(timer);
  }, [term, supplierId]);

  const pick = (m: CatalogueItem) => {
    setTerm("");
    setRows([]);
    setSearched(false);
    onPick(m);
  };

  return (
    <div className="relative" data-testid={testId}>
      <Search className="absolute left-3 top-1/2 -translate-y-1/2 h-4 w-4 text-muted-foreground" />
      <input
        type="text"
        value={term}
        onChange={(e) => setTerm(e.target.value)}
        placeholder={placeholder ?? t("Search the catalogue: brand, generic, strength, manufacturer or barcode...")}
        aria-label={t("Search the catalogue")}
        autoComplete="off"
        className="w-full pl-9 pr-9 py-2.5 rounded-lg border border-border bg-background text-sm focus:outline-none focus:ring-2 focus:ring-accent/30 focus:border-accent"
        data-testid="catalogue-input"
      />
      {busy && <Loader2 className="absolute right-3 top-1/2 -translate-y-1/2 h-4 w-4 animate-spin text-muted-foreground" />}

      {term.trim() !== "" && searched && (
        <ul className="absolute z-30 mt-1 w-full rounded-lg border border-border bg-card shadow-lg overflow-hidden max-h-96 overflow-y-auto" data-testid="catalogue-results">
          {rows.map((m) => (
            <li key={m.id}>
              <button type="button" onClick={() => pick(m)} className="w-full text-left px-3 py-2 hover:bg-muted transition-colors" data-testid="catalogue-result">
                <span className="text-sm font-medium">{m.name}</span> <span className="text-sm text-muted-foreground">{m.strength}</span>
                <span className="float-right text-[11px] text-muted-foreground">
                  {m.stock_qty > 0 ? `${m.stock_qty} ${t("in stock")}` : t("no stock")} · ৳{m.suggested.unit}
                </span>
                <span className="block text-[11px] text-muted-foreground">{[m.dosage_form, m.generic_name, m.manufacturer].filter(Boolean).join(" · ")}</span>
              </button>
            </li>
          ))}
          {rows.length === 0 && <li className="px-3 py-2 text-xs text-muted-foreground">{t("Nothing in the catalogue matches.")}</li>}
          <li className="border-t border-border">
            <button type="button" onClick={() => setAdding(true)} className="w-full text-left px-3 py-2 text-sm font-semibold text-accent hover:bg-muted flex items-center gap-1.5" data-testid="add-new-medicine">
              <Plus className="h-4 w-4" />
              {t("Can't find it? Add a new medicine")}
            </button>
          </li>
        </ul>
      )}

      {adding && (
        <NewMedicineDialog
          initialName={term.trim()}
          onClose={() => setAdding(false)}
          onSaved={(m) => {
            setAdding(false);
            pick(m);
          }}
          onUseExisting={(m) => {
            setAdding(false);
            pick(m);
          }}
        />
      )}
    </div>
  );
}
