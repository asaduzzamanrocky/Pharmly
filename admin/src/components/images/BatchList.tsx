"use client";

import { useCallback, useEffect, useState } from "react";
import { Undo2 } from "lucide-react";
import { toast } from "sonner";
import { Button } from "@/components/ui/button";
import { useAuth } from "@/components/providers/AuthProvider";
import { api, type Paginated } from "@/lib/api";
import type { ImageBatch } from "@/lib/images";
import { useLang } from "@/lib/i18n";
import { describeError } from "@/lib/useResource";

/** Imports and fetches, with one-click undo (Admin) and the CSV report of a fetch. */
export default function BatchList({ refreshKey, onChanged }: { refreshKey: number; onChanged: () => void }) {
  const { t } = useLang();
  const { hasRole } = useAuth();
  const [rows, setRows] = useState<ImageBatch[]>([]);

  const load = useCallback(() => {
    api.get<Paginated<ImageBatch>>("/api/medicine-images/batches").then((r) => setRows(r.data)).catch(() => setRows([]));
  }, []);

  useEffect(() => {
    const id = setTimeout(load, 0);
    return () => clearTimeout(id);
  }, [load, refreshKey]);

  async function undo(b: ImageBatch) {
    if (!window.confirm(t("Undo this whole batch? Its pictures are deleted and any photo it replaced comes back."))) return;
    try {
      const r = await api.post<{ removed: number }>(`/api/medicine-images/batches/${b.id}/undo`);
      toast.success(`${t("Removed")}: ${r.removed}`);
      load();
      onChanged();
    } catch (e) {
      toast.error(describeError(e).message);
    }
  }

  const shown = rows.filter((b) => !(b.kind === "zip" && b.status === "preview"));
  if (shown.length === 0) return null;

  return (
    <section className="bg-card rounded-xl border border-border overflow-x-auto" data-testid="batch-list">
      <h2 className="font-semibold px-5 pt-4">{t("Imports and fetches")}</h2>
      <table className="w-full text-sm">
        <tbody className="divide-y divide-border">
          {shown.map((b) => {
            const c = (b.counts ?? {}) as Record<string, number>;
            return (
              <tr key={b.id} data-testid="batch-row">
                <td className="px-5 py-2">
                  <p className="font-medium">#{b.id} {b.kind === "zip" ? t("ZIP import") : t("Open-licence fetch")} · {b.source_name}</p>
                  <p className="text-xs text-muted-foreground">
                    {new Date(b.created_at).toLocaleString("en-GB", { timeZone: "Asia/Dhaka" })} · {b.created_by ?? "-"} · {t("pictures kept")}: {b.pictures}
                    {b.kind === "zip" && ` · ${t("stored")}: ${c.stored ?? 0} · ${t("approved")}: ${c.approved ?? 0}`}
                    {b.kind === "fetch" && ` · ${t("refused")}: ${c.rejected ?? 0} · ${b.status === "preview" ? t("dry run") : t("applied")}`}
                  </p>
                </td>
                <td className="px-3 py-2 text-right whitespace-nowrap">
                  {b.has_csv && <a className="underline text-accent mr-3" href={`/api/medicine-images/batches/${b.id}/report.csv`}>{t("Report (CSV)")}</a>}
                  {b.status === "undone" ? (
                    <span className="text-muted-foreground" data-testid="batch-undone">{t("Undone")}</span>
                  ) : (
                    hasRole("Admin") && b.pictures > 0 && (
                      <Button type="button" variant="outline" size="sm" onClick={() => undo(b)} data-testid="batch-undo">
                        <Undo2 className="h-4 w-4 mr-1" />{t("Undo")}
                      </Button>
                    )
                  )}
                </td>
              </tr>
            );
          })}
        </tbody>
      </table>
    </section>
  );
}
