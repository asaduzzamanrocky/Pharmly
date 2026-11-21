"use client";

import Link from "next/link";
import { useCallback, useEffect, useState } from "react";
import { toast } from "sonner";
import { Button } from "@/components/ui/button";
import { Input } from "@/components/ui/input";
import { useAuth } from "@/components/providers/AuthProvider";
import MedicinePhotoDialog from "@/components/inventory/MedicinePhotoDialog";
import { api, type Medicine } from "@/lib/api";
import { useLang } from "@/lib/i18n";
import { describeError } from "@/lib/useResource";

interface Row {
  id: number;
  name: string;
  strength: string | null;
  dosage_form: string;
  barcode: string | null;
  manufacturer: string | null;
  stock_qty: number;
  sold: number;
}
interface Page {
  data: Row[];
  current_page: number;
  last_page: number;
  total: number;
}

/** Medicines without a photo: the ones in stock first, then by sales. The bulk attach tool is one click away. */
export default function PhotosMissing() {
  const { t } = useLang();
  const { hasRole } = useAuth();
  const [stocked, setStocked] = useState(true);
  const [q, setQ] = useState("");
  const [page, setPage] = useState(1);
  const [data, setData] = useState<Page | null>(null);
  const [photoFor, setPhotoFor] = useState<Medicine | null>(null);

  const load = useCallback(async () => {
    try {
      setData(await api.get<Page>("/api/medicine-images/missing", { stocked, q: q || undefined, page, per_page: 25 }));
    } catch (e) {
      toast.error(describeError(e).message);
    }
  }, [stocked, q, page]);

  useEffect(() => {
    const id = setTimeout(load, 250);
    return () => clearTimeout(id);
  }, [load]);

  if (!hasRole("Admin", "Manager")) return <p className="text-muted-foreground">{t("Only an Admin or a Manager can add medicine photos.")}</p>;

  return (
    <div className="max-w-5xl space-y-5">
      <div>
        <h1 className="text-2xl font-bold text-foreground">{t("Photos missing")}</h1>
        <p className="text-sm text-muted-foreground">
          {t("Medicines without a photo, those in stock first, then by sales. Photos must be taken by the shop or supplied with permission.")}{" "}
          <Link href="/inventory/images" className="underline text-accent" data-testid="to-bulk">{t("Attach many photos at once")}</Link>
        </p>
      </div>

      <div className="flex flex-wrap items-center gap-3">
        <Input className="max-w-xs" placeholder={t("Search a medicine")} value={q} onChange={(e) => { setQ(e.target.value); setPage(1); }} aria-label={t("Search a medicine")} />
        <label className="text-sm flex items-center gap-2">
          <input type="checkbox" checked={stocked} onChange={(e) => { setStocked(e.target.checked); setPage(1); }} data-testid="only-stocked" /> {t("Only medicines in stock")}
        </label>
        {data && <span className="text-sm text-muted-foreground" data-testid="missing-count">{data.total} {t("without a photo")}</span>}
      </div>

      <div className="bg-card rounded-xl border border-border overflow-x-auto">
        <table className="w-full text-sm" data-testid="missing-table">
          <thead>
            <tr className="text-left text-xs text-muted-foreground border-b border-border">
              <th className="px-3 py-2">{t("Medicine")}</th>
              <th className="px-3 py-2">{t("Manufacturer")}</th>
              <th className="px-3 py-2 text-right">{t("In stock")}</th>
              <th className="px-3 py-2 text-right">{t("Sold (90 days)")}</th>
              <th className="px-3 py-2" />
            </tr>
          </thead>
          <tbody className="divide-y divide-border">
            {data?.data.map((r) => (
              <tr key={r.id}>
                <td className="px-3 py-2">{r.name} <span className="text-muted-foreground">{r.strength} {r.dosage_form}</span></td>
                <td className="px-3 py-2">{r.manufacturer ?? "-"}</td>
                <td className="px-3 py-2 text-right">{r.stock_qty}</td>
                <td className="px-3 py-2 text-right">{r.sold}</td>
                <td className="px-3 py-2 text-right">
                  <Button type="button" size="sm" variant="outline" onClick={() => setPhotoFor({ id: r.id, name: r.name, strength: r.strength ?? "" } as unknown as Medicine)} data-testid="add-photo">{t("Add a photo")}</Button>
                </td>
              </tr>
            ))}
            {data && data.data.length === 0 && <tr><td colSpan={5} className="px-3 py-6 text-center text-muted-foreground">{t("Every medicine here has a photo.")}</td></tr>}
          </tbody>
        </table>
      </div>

      {data && data.last_page > 1 && (
        <div className="flex items-center gap-3">
          <Button type="button" variant="outline" size="sm" disabled={page <= 1} onClick={() => setPage(page - 1)}>{t("Previous")}</Button>
          <span className="text-sm text-muted-foreground">{data.current_page} / {data.last_page}</span>
          <Button type="button" variant="outline" size="sm" disabled={page >= data.last_page} onClick={() => setPage(page + 1)}>{t("Next")}</Button>
        </div>
      )}

      <MedicinePhotoDialog medicine={photoFor} onClose={() => { setPhotoFor(null); void load(); }} />
    </div>
  );
}
