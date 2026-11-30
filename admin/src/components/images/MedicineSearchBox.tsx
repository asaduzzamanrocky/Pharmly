"use client";

import { useEffect, useState } from "react";
import { Loader2 } from "lucide-react";
import { Input } from "@/components/ui/input";
import { api } from "@/lib/api";
import type { CatalogueItem } from "@/lib/catalogue";
import { useLang } from "@/lib/i18n";

/** Search the whole catalogue (brand, generic, strength, barcode) and pick one medicine. */
export default function MedicineSearchBox({ label, onPick, testId }: { label: string; onPick: (m: CatalogueItem) => void; testId?: string }) {
  const { t } = useLang();
  const [q, setQ] = useState("");
  const [found, setFound] = useState<CatalogueItem[]>([]);
  const [busy, setBusy] = useState(false);

  useEffect(() => {
    let alive = true;
    const id = setTimeout(async () => {
      if (q.trim().length < 2) {
        setFound([]);
        return;
      }
      setBusy(true);
      try {
        const r = await api.get<{ data: CatalogueItem[] }>("/api/catalogue/search", { q: q.trim(), limit: 8 });
        if (alive) setFound(r.data);
      } catch {
        if (alive) setFound([]);
      } finally {
        if (alive) setBusy(false);
      }
    }, 300);
    return () => {
      alive = false;
      clearTimeout(id);
    };
  }, [q]);

  return (
    <div className="relative min-w-56">
      <Input value={q} onChange={(e) => setQ(e.target.value)} placeholder={label} aria-label={label} data-testid={testId} />
      {busy && <Loader2 className="absolute right-3 top-2.5 h-4 w-4 animate-spin text-muted-foreground" />}
      {found.length > 0 && (
        <ul className="absolute z-20 mt-1 max-h-64 w-full overflow-auto rounded-md border border-border bg-card shadow-lg text-sm">
          {found.map((m) => (
            <li key={m.id}>
              <button
                type="button"
                className="w-full text-left px-3 py-2 hover:bg-muted"
                data-testid={testId ? `${testId}-option` : undefined}
                onClick={() => {
                  onPick(m);
                  setQ("");
                  setFound([]);
                }}
              >
                <span className="font-medium">{m.name}</span> {m.strength} · {m.dosage_form}
                <span className="block text-[11px] text-muted-foreground">
                  {m.generic_name ?? "-"} · {m.manufacturer ?? t("No manufacturer")}
                </span>
              </button>
            </li>
          ))}
        </ul>
      )}
    </div>
  );
}
