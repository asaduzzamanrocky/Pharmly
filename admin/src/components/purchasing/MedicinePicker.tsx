"use client";

import { Loader2, Search } from "lucide-react";
import { useEffect, useState } from "react";
import { api, type Paginated } from "@/lib/api";
import { medicineLabel, type StockMedicine } from "@/lib/stock";

import { useLang } from "@/lib/i18n";
/** Type to search the medicine catalogue and pick one. */
export default function MedicinePicker({
  onPick,
  placeholder = "Search medicine by name, generic or barcode...",
}: {
  onPick: (m: StockMedicine) => void;
  placeholder?: string;
}) {
  const { t } = useLang();
  const [term, setTerm] = useState("");
  const [matches, setMatches] = useState<StockMedicine[]>([]);
  const [searching, setSearching] = useState(false);

  useEffect(() => {
    const q = term.trim();
    if (q.length < 2) {
      const t0 = setTimeout(() => setMatches([]), 0);
      return () => clearTimeout(t0);
    }
    let current = true;
    const t = setTimeout(async () => {
      setSearching(true);
      try {
        const res = await api.get<Paginated<StockMedicine>>("/api/medicines", { search: q, per_page: 8, is_active: true });
        if (current) setMatches(res.data);
      } catch {
        if (current) setMatches([]);
      } finally {
        if (current) setSearching(false);
      }
    }, 300);
    return () => {
      current = false;
      clearTimeout(t);
    };
  }, [term]);

  return (
    <div className="relative">
      <Search className="absolute left-3 top-1/2 -translate-y-1/2 h-4 w-4 text-muted-foreground" />
      <input
        value={term}
        onChange={(e) => setTerm(e.target.value)}
        placeholder={placeholder}
        aria-label={t("Search medicine")}
        className="w-full pl-9 pr-9 py-2.5 rounded-lg border border-border bg-background text-sm"
      />
      {searching && <Loader2 className="absolute right-3 top-1/2 -translate-y-1/2 h-4 w-4 animate-spin text-muted-foreground" />}
      {matches.length > 0 && (
        <ul className="absolute z-20 mt-1 w-full max-h-64 overflow-auto rounded-lg border border-border bg-card shadow-lg">
          {matches.map((m) => (
            <li key={m.id}>
              <button
                type="button"
                className="w-full text-left px-3 py-2 text-sm hover:bg-muted"
                onClick={() => {
                  onPick(m);
                  setTerm("");
                  setMatches([]);
                }}
              >
                {medicineLabel(m)}
                {m.generic_name && <span className="text-xs text-muted-foreground"> · {m.generic_name}</span>}
              </button>
            </li>
          ))}
        </ul>
      )}
    </div>
  );
}
