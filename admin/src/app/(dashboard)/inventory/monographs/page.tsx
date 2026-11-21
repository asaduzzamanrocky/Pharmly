"use client";

import Link from "next/link";
import { useCallback, useEffect, useState } from "react";
import { CheckCheck, Download, Loader2 } from "lucide-react";
import { toast } from "sonner";
import { Button } from "@/components/ui/button";
import { Input } from "@/components/ui/input";
import { useAuth } from "@/components/providers/AuthProvider";
import CatalogueReviewBanner from "@/components/inventory/CatalogueReviewBanner";
import { api } from "@/lib/api";
import { useLang } from "@/lib/i18n";
import { describeError } from "@/lib/useResource";

interface Row {
  id: number;
  name: string;
  status: "draft" | "reviewed" | null;
  source: string | null;
  edited_by: string | null;
  edited_at: string | null;
  reviewed_by: string | null;
  reviewed_at: string | null;
  sold: number;
  stock_qty: number;
  brands: number;
}
interface Queue {
  coverage: { stocked: number; reviewed: number; percent: number };
  page: { data: Row[]; current_page: number; last_page: number; total: number };
}
interface ImportRow {
  generic_id: number;
  generic: string;
  found: boolean;
  sections: string[];
  saved: boolean;
  note: string | null;
}

const when = (iso: string | null) => (iso ? new Date(iso).toLocaleDateString("en-GB", { timeZone: "Asia/Dhaka" }) : "-");

export default function MonographQueue() {
  const { t } = useLang();
  const { hasRole } = useAuth();
  const canWrite = hasRole("Admin", "Pharmacist");
  const [status, setStatus] = useState("");
  const [q, setQ] = useState("");
  const [priority, setPriority] = useState(true);
  const [page, setPage] = useState(1);
  const [data, setData] = useState<Queue | null>(null);
  const [picked, setPicked] = useState<number[]>([]);
  const [busy, setBusy] = useState<string | null>(null);
  const [imp, setImp] = useState<{ applied: boolean; rows: ImportRow[] } | null>(null);

  const load = useCallback(async () => {
    try {
      setData(await api.get<Queue>("/api/monographs", { status: status || undefined, q: q || undefined, priority, page, per_page: 20 }));
    } catch (e) {
      toast.error(describeError(e).message);
    }
  }, [status, q, priority, page]);

  useEffect(() => {
    const id = setTimeout(load, 250);
    return () => clearTimeout(id);
  }, [load]);

  async function bulkReview() {
    if (!window.confirm(t("Mark the selected texts as reviewed? Do this only after a pharmacist has read them."))) return;
    setBusy("review");
    try {
      const r = await api.post<{ reviewed: number; skipped: number }>("/api/monographs/bulk-review", { generic_ids: picked });
      toast.success(t("{n} marked as reviewed, {m} skipped", { n: r.reviewed, m: r.skipped }));
      setPicked([]);
      await load();
    } catch (e) {
      toast.error(describeError(e).message);
    } finally {
      setBusy(null);
    }
  }

  async function importFda(apply: boolean) {
    setBusy(apply ? "apply" : "dry");
    try {
      setImp(await api.post("/api/monographs/import-openfda", { limit: 10, apply, generic_ids: picked.length ? picked : undefined }));
      if (apply) await load();
    } catch (e) {
      toast.error(describeError(e).message);
    } finally {
      setBusy(null);
    }
  }

  if (!hasRole("Admin", "Manager", "Pharmacist")) return <p className="text-muted-foreground">{t("You do not have access to this page.")}</p>;

  const toggle = (id: number) => setPicked((p) => (p.includes(id) ? p.filter((x) => x !== id) : [...p, id]));
  const badge = (s: Row["status"]) =>
    s === "reviewed" ? "bg-success/15 text-success" : s === "draft" ? "bg-info/15 text-info" : "bg-muted text-muted-foreground";
  const label = (s: Row["status"]) => (s === "reviewed" ? t("Reviewed") : s === "draft" ? t("Draft") : t("No text"));

  return (
    <div className="space-y-5 max-w-6xl">
      <div>
        <h1 className="text-2xl font-bold text-foreground">{t("Medicine descriptions")}</h1>
        <p className="text-sm text-muted-foreground">
          {t("Drug-reference texts per generic, shared by every brand. Customers see the description sections only when a pharmacist has marked the text as reviewed; otherwise they see the catalogue facts and Ask the pharmacist.")}
        </p>
      </div>

      <CatalogueReviewBanner />
      {hasRole("Admin") && (
        <p className="text-xs text-muted-foreground" data-testid="gate-explain">
          {t("Why some medicines are not visible online yet: imported medicines stay hidden from the online store until the official controlled list is loaded, whatever their description says.")}
        </p>
      )}

      {data && (
        <div className="rounded-lg border border-border bg-card px-4 py-3 text-sm" data-testid="coverage">
          <b>{data.coverage.percent}%</b> {t("of stocked medicines have a reviewed description")} ({data.coverage.reviewed} / {data.coverage.stocked})
        </div>
      )}

      <div className="flex flex-wrap items-end gap-3">
        <Input className="max-w-xs" placeholder={t("Search a generic")} value={q} onChange={(e) => { setQ(e.target.value); setPage(1); }} aria-label={t("Search a generic")} />
        <select className="rounded-md border border-border bg-background px-3 py-2 text-sm" value={status} onChange={(e) => { setStatus(e.target.value); setPage(1); }} aria-label={t("Status")} data-testid="status-filter">
          <option value="">{t("Any status")}</option>
          <option value="none">{t("No text")}</option>
          <option value="draft">{t("Draft")}</option>
          <option value="reviewed">{t("Reviewed")}</option>
        </select>
        <label className="flex items-center gap-2 text-sm">
          <input type="checkbox" checked={priority} onChange={(e) => { setPriority(e.target.checked); setPage(1); }} />
          {t("Best-selling and stocked first, without a reviewed text")}
        </label>
        {canWrite && (
          <>
            <Button type="button" variant="outline" size="sm" disabled={picked.length === 0 || busy !== null} onClick={bulkReview} data-testid="bulk-review">
              {busy === "review" ? <Loader2 className="h-4 w-4 mr-1 animate-spin" /> : <CheckCheck className="h-4 w-4 mr-1" />}
              {t("Mark selected as reviewed")}
            </Button>
            <Button type="button" variant="outline" size="sm" disabled={busy !== null} onClick={() => importFda(false)} data-testid="openfda-dry">
              {busy === "dry" ? <Loader2 className="h-4 w-4 mr-1 animate-spin" /> : <Download className="h-4 w-4 mr-1" />}
              {t("Draft from openFDA (dry run)")}
            </Button>
          </>
        )}
      </div>

      {imp && (
        <div className="rounded-lg border border-border bg-card p-4 space-y-2" data-testid="openfda-result">
          <p className="text-sm font-semibold">{imp.applied ? t("Drafts saved") : t("Dry run: nothing was saved")}</p>
          <p className="text-xs text-muted-foreground">{t("Texts come from US FDA labels (public domain, openFDA). They can differ from Bangladesh practice. Every result is a draft: nothing is shown to customers until a pharmacist reviews it. Nothing is translated.")}</p>
          <ul className="text-sm divide-y divide-border">
            {imp.rows.map((r) => (
              <li key={r.generic_id} className="py-1.5">
                <b>{r.generic}</b>: {r.found ? `${r.sections.length} ${t("sections found")}${r.saved ? ` · ${t("draft saved")}` : ""}` : r.note}
              </li>
            ))}
            {imp.rows.length === 0 && <li className="py-1.5 text-muted-foreground">{t("Nothing to draft: every candidate already has a text.")}</li>}
          </ul>
          {!imp.applied && imp.rows.some((r) => r.found) && canWrite && (
            <Button type="button" size="sm" disabled={busy !== null} onClick={() => importFda(true)} data-testid="openfda-apply">
              {busy === "apply" && <Loader2 className="h-4 w-4 mr-1 animate-spin" />}
              {t("Save these as drafts")}
            </Button>
          )}
        </div>
      )}

      <div className="bg-card rounded-xl border border-border overflow-x-auto">
        <table className="w-full text-sm" data-testid="monograph-table">
          <thead>
            <tr className="text-left text-xs text-muted-foreground border-b border-border">
              {canWrite && <th className="px-3 py-2 w-8" />}
              <th className="px-3 py-2">{t("Generic")}</th>
              <th className="px-3 py-2">{t("Status")}</th>
              <th className="px-3 py-2">{t("Source")}</th>
              <th className="px-3 py-2">{t("Who and when")}</th>
              <th className="px-3 py-2 text-right">{t("Brands")}</th>
              <th className="px-3 py-2 text-right">{t("Sold (90 days)")}</th>
              <th className="px-3 py-2 text-right">{t("In stock")}</th>
            </tr>
          </thead>
          <tbody className="divide-y divide-border">
            {data?.page.data.map((r) => (
              <tr key={r.id} data-testid={`mono-row-${r.name}`}>
                {canWrite && <td className="px-3 py-2"><input type="checkbox" checked={picked.includes(r.id)} onChange={() => toggle(r.id)} aria-label={`${t("Select")} ${r.name}`} /></td>}
                <td className="px-3 py-2"><Link href={`/inventory/monographs/${r.id}`} className="font-medium underline">{r.name}</Link></td>
                <td className="px-3 py-2"><span className={`rounded-full px-2.5 py-0.5 text-xs font-semibold ${badge(r.status)}`}>{label(r.status)}</span></td>
                <td className="px-3 py-2">{r.source ?? "-"}</td>
                <td className="px-3 py-2 text-xs text-muted-foreground">
                  {r.status === "reviewed" ? `${r.reviewed_by ?? "-"} · ${when(r.reviewed_at)}` : r.status === "draft" ? `${r.edited_by ?? t("imported")} · ${when(r.edited_at)}` : "-"}
                </td>
                <td className="px-3 py-2 text-right">{r.brands}</td>
                <td className="px-3 py-2 text-right">{r.sold}</td>
                <td className="px-3 py-2 text-right">{r.stock_qty}</td>
              </tr>
            ))}
            {data && data.page.data.length === 0 && (
              <tr><td colSpan={8} className="px-3 py-6 text-center text-muted-foreground">{t("Nothing matches.")}</td></tr>
            )}
          </tbody>
        </table>
      </div>

      {data && data.page.last_page > 1 && (
        <div className="flex items-center gap-3">
          <Button type="button" variant="outline" size="sm" disabled={page <= 1} onClick={() => setPage(page - 1)}>{t("Previous")}</Button>
          <span className="text-sm text-muted-foreground">{data.page.current_page} / {data.page.last_page}</span>
          <Button type="button" variant="outline" size="sm" disabled={page >= data.page.last_page} onClick={() => setPage(page + 1)}>{t("Next")}</Button>
        </div>
      )}
    </div>
  );
}
