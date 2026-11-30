"use client";

import { useEffect, useState } from "react";
import { toast } from "sonner";
import { useBrandLibrary } from "@/components/storefront/fields";
import { api } from "@/lib/api";
import { FORM_KINDS } from "@/lib/images";
import { useLang } from "@/lib/i18n";
import { describeError } from "@/lib/useResource";

/** Admin: a medicine without a photo shows the project's own drawing for its dosage form, unless a picture from the brand library is chosen here. */
export default function PlaceholderPanel() {
  const { t } = useLang();
  const lib = useBrandLibrary();
  const [chosen, setChosen] = useState<Record<string, string>>({});

  useEffect(() => {
    api.get<{ chosen: Record<string, string> }>("/api/medicine-images/placeholders").then((r) => setChosen(r.chosen)).catch(() => setChosen({}));
  }, []);

  async function choose(kind: string, ref: string) {
    try {
      const r = await api.put<{ chosen: Record<string, string> }>("/api/medicine-images/placeholders", { placeholders: { [kind]: ref || null } });
      setChosen(r.chosen);
      toast.success(t("Saved"));
    } catch (e) {
      toast.error(describeError(e).message);
    }
  }

  return (
    <details className="bg-card rounded-xl border border-border p-5" data-testid="placeholder-panel">
      <summary className="cursor-pointer font-semibold">{t("Pictures for medicines without a photo")}</summary>
      <p className="mt-2 text-sm text-muted-foreground">{t("By default each dosage form has its own drawing. You can replace one with a picture from the brand library.")}</p>
      <div className="mt-3 grid gap-3 sm:grid-cols-2 lg:grid-cols-3">
        {FORM_KINDS.map((k) => (
          <label key={k} className="text-sm space-y-1">
            <span className="capitalize font-medium">{k}</span>
            <select className="w-full rounded-md border border-border bg-background px-2 py-1.5" value={chosen[k] ?? ""} onChange={(e) => choose(k, e.target.value)} data-testid={`placeholder-${k}`}>
              <option value="">{t("Our own drawing")}</option>
              {chosen[k] && !chosen[k].startsWith("brand:") && <option value={chosen[k]}>{t("An uploaded picture")}</option>}
              {lib?.images.map((i) => (
                <option key={i.ref} value={i.ref}>{i.alt_en}</option>
              ))}
            </select>
          </label>
        ))}
      </div>
    </details>
  );
}
