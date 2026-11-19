"use client";

import { useCallback, useEffect, useRef, useState } from "react";
import { Download } from "lucide-react";
import { toast } from "sonner";
import { Button } from "@/components/ui/button";
import CatalogueReviewBanner, { type ReviewStatus } from "@/components/inventory/CatalogueReviewBanner";
import ControlledListWarning, { type ControlledStatus } from "@/components/inventory/ControlledListWarning";
import { selectClass } from "@/components/ui/data-table-parts";
import { useAuth } from "@/components/providers/AuthProvider";
import { api } from "@/lib/api";
import { describeError } from "@/lib/useResource";
import { cn, formatDhakaTime } from "@/lib/utils";

interface Report {
  rows_read: number;
  rows_ok: number;
  would_create: number;
  would_update: number;
  unchanged: number;
  skipped: number;
  errors: Record<string, { count: number; lines: number[] }>;
  new_generics: number;
  new_manufacturers: number;
  new_categories: number;
  new_units: number;
  dosage_forms: number;
  review: { maybe_box: number; pack_gap: number; price_warning: number; controlled_review: number; no_strength: number; split_row: number; high_price: number };
  price_changes_with_stock: number;
  would_flag_not_in_latest_list: number;
  applied: boolean;
  created?: number;
  updated?: number;
  flagged_not_in_latest_list?: number;
}
interface ImportRow {
  id: number;
  file_name: string;
  file_type: string;
  sheet: string | null;
  status: "uploaded" | "dry_run" | "applied" | "failed";
  by: string | null;
  created_at: string;
  dry_run_at: string | null;
  applied_at: string | null;
  has_errors_file: boolean;
  summary: Record<string, number> | null;
  columns?: string[];
  mapping?: Record<string, string> | null;
  report?: Report | null;
  suggested_mapping?: Record<string, string>;
  rows?: number;
  sheets?: string[];
  sample?: Record<string, string>[];
}
interface Index {
  fields: Record<string, string>;
  imports: ImportRow[];
  controlled_list: ControlledStatus;
  review: ReviewStatus;
}
interface ReviewItem {
  id: number;
  name: string;
  strength: string;
  dosage_form: string;
  generic_name: string | null;
  controlled_review_reason: string | null;
}

const REASON_TEXT: Record<string, string> = {
  price_unclear: "Several prices that cannot be told apart (not split)",
  no_price: "No price in the file",
  zero_price: "Price is zero",
  very_high_price: "Price is 1,000,000 BDT or more",
  duplicate_in_file: "Duplicate of an earlier row",
  same_pack_other_price: "Same medicine and pack with another price",
  missing_name: "Brand name is empty",
  missing_form: "Dosage form is empty",
  too_long: "A value is too long",
  strange_value: "Strength or form looks wrong",
  price_invalid: "Price is not a valid amount",
  pack_invalid: "Pack size is not a whole number",
};

export default function ImportCataloguePage() {
  const { hasRole } = useAuth();
  const isAdmin = hasRole("Admin");
  const fileRef = useRef<HTMLInputElement>(null);
  const [index, setIndex] = useState<Index | null>(null);
  const [current, setCurrent] = useState<ImportRow | null>(null);
  const [map, setMap] = useState<Record<string, string>>({});
  const [dryMap, setDryMap] = useState<string | null>(null);   // the mapping that was dry-run
  const [busy, setBusy] = useState(false);
  const [reviewList, setReviewList] = useState<{ count: number; data: ReviewItem[] } | null>(null);

  const load = useCallback(async () => {
    try {
      setIndex(await api.get<Index>("/api/medicine-imports"));
      setReviewList(await api.get<{ count: number; data: ReviewItem[] }>("/api/medicines/controlled-review"));
    } catch (e) {
      toast.error(describeError(e).message);
    }
  }, []);
  useEffect(() => {
    if (!isAdmin) return;
    const t = setTimeout(load, 0);
    return () => clearTimeout(t);
  }, [isAdmin, load]);

  if (!isAdmin) return <p className="text-muted-foreground">Only an Admin imports the catalogue.</p>;

  const mapKey = JSON.stringify(Object.fromEntries(Object.entries(map).filter(([, v]) => v).sort()));

  const upload = async (file: File) => {
    setBusy(true);
    try {
      const fd = new FormData();
      fd.append("file", file);
      const r = await api.post<ImportRow>("/api/medicine-imports", fd);
      setCurrent(r);
      setMap(r.suggested_mapping ?? {});
      setDryMap(null);
    } catch (e) {
      toast.error(describeError(e).message);
    } finally {
      setBusy(false);
    }
  };

  const body = () => ({ mapping: Object.fromEntries(Object.entries(map).filter(([, v]) => v)) });

  const dryRun = async () => {
    if (!current) return;
    setBusy(true);
    try {
      const r = await api.post<ImportRow>(`/api/medicine-imports/${current.id}/dry-run`, body());
      setCurrent((c) => (c ? { ...c, ...r, sample: c.sample, sheets: c.sheets, rows: c.rows } : r));
      setDryMap(mapKey);
      toast.success("Dry run done. Nothing was changed.");
      await load();
    } catch (e) {
      toast.error(describeError(e).message);
    } finally {
      setBusy(false);
    }
  };

  const apply = async () => {
    if (!current || !current.report) return;
    const r = current.report;
    if (!window.confirm(`Import ${r.would_create.toLocaleString("en-US")} new and update ${r.would_update.toLocaleString("en-US")} medicines? This changes the catalogue. It creates no stock. Medicines are hidden from the online store until an official controlled list is loaded.`)) return;
    setBusy(true);
    try {
      const done = await api.post<ImportRow>(`/api/medicine-imports/${current.id}/apply`, body());
      setCurrent((c) => (c ? { ...c, ...done, sample: c.sample, sheets: c.sheets, rows: c.rows } : done));
      toast.success("Catalogue imported (one audit entry written)");
      await load();
    } catch (e) {
      toast.error(describeError(e).message);
    } finally {
      setBusy(false);
    }
  };

  const resolve = async (decision: "controlled" | "dismiss") => {
    if (!reviewList || reviewList.data.length === 0) return;
    try {
      await api.post("/api/medicines/controlled-review", { ids: reviewList.data.map((m) => m.id), decision });
      toast.success("Review saved (audit entry written)");
      await load();
    } catch (e) {
      toast.error(describeError(e).message);
    }
  };

  const report = current?.report ?? null;
  const dryOk = current?.status === "dry_run" && dryMap === mapKey;
  const applied = current?.status === "applied";

  return (
    <div className="space-y-6">
      <div>
        <h1 className="text-2xl font-bold text-foreground">Import Catalogue</h1>
        <p className="text-muted-foreground mt-1">
          Load the master medicine list from a CSV or XLSX file: upload, confirm the column mapping, run a dry run (nothing is saved), then apply. The import creates the catalogue only: <b>no stock, no batches, no movements</b>, nothing is deleted, nothing is switched on for online sale.
        </p>
      </div>

      {index && <ControlledListWarning status={index.controlled_list} />}
      {index && <CatalogueReviewBanner status={index.review} />}

      <section className="bg-card rounded-xl border border-border p-4 space-y-3">
        <h2 className="font-semibold">1. Upload the file</h2>
        <input ref={fileRef} type="file" accept=".csv,.xlsx,text/csv,application/vnd.openxmlformats-officedocument.spreadsheetml.sheet" aria-label="Catalogue file" className="text-sm" disabled={busy}
          onChange={(e) => { const f = e.target.files?.[0]; if (f) upload(f); }} />
        {current && (
          <div className="text-sm space-y-2" data-testid="file-info">
            <p>
              <b>{current.file_name}</b> &middot; {current.file_type.toUpperCase()}
              {current.sheets && current.sheets.length > 0 ? ` · sheets: ${current.sheets.join(", ")} (reading "${current.sheet}")` : ""} &middot; {current.rows?.toLocaleString("en-US")} data rows &middot; {current.columns?.length} columns
            </p>
            {current.sample && current.sample.length > 0 && (
              <div className="overflow-x-auto">
                <table className="text-xs border border-border">
                  <thead><tr>{current.columns?.map((c) => <th key={c} className="border border-border px-2 py-1 text-left bg-muted/40">{c}</th>)}</tr></thead>
                  <tbody>{current.sample.map((r, i) => <tr key={i}>{current.columns?.map((c) => <td key={c} className="border border-border px-2 py-1 whitespace-nowrap">{r[c]}</td>)}</tr>)}</tbody>
                </table>
              </div>
            )}
          </div>
        )}
      </section>

      {current && index && (
        <section className="bg-card rounded-xl border border-border p-4 space-y-3">
          <h2 className="font-semibold">2. Confirm the column mapping</h2>
          <p className="text-xs text-muted-foreground">The columns were recognised by name. Check every line. Use only what is in your file: leave a field empty if the file does not have it. Brand name, dosage form and a price are needed.</p>
          <div className="grid sm:grid-cols-2 gap-x-6 gap-y-2 text-sm">
            {Object.entries(index.fields).map(([field, label]) => (
              <label key={field} className="flex flex-col gap-1">
                <span>{label}</span>
                <select className={cn(selectClass, "w-full")} aria-label={label} value={map[field] ?? ""} onChange={(e) => setMap((m) => ({ ...m, [field]: e.target.value }))} disabled={applied}>
                  <option value="">(not in the file)</option>
                  {current.columns?.map((c) => <option key={c} value={c}>{c}</option>)}
                </select>
              </label>
            ))}
          </div>
          <div className="flex flex-wrap gap-2 items-center">
            <Button variant="outline" disabled={busy || applied || !map.name || !map.dosage_form} onClick={dryRun}>Dry run (changes nothing)</Button>
            <Button disabled={busy || !dryOk || applied || !report} onClick={apply}>Apply the import</Button>
            {!dryOk && !applied && report && <span className="text-xs text-warning">The mapping changed after the dry run: run it again.</span>}
          </div>
        </section>
      )}

      {report && (
        <section className="bg-card rounded-xl border border-border p-4 space-y-3 text-sm" data-testid="import-report">
          <h2 className="font-semibold">{applied ? "3. Result (imported)" : "3. Dry run result (nothing was saved)"}</h2>
          <div className="grid sm:grid-cols-3 gap-2">
            {[
              ["Rows read", report.rows_read],
              [applied ? "Created" : "Would create", applied ? report.created : report.would_create],
              [applied ? "Updated" : "Would update", applied ? report.updated : report.would_update],
              ["Unchanged", report.unchanged],
              ["Skipped (bad rows)", report.skipped],
              ["New generics", report.new_generics],
              ["New manufacturers", report.new_manufacturers],
              ["New categories", report.new_categories],
              ["New units", report.new_units],
              ["Distinct dosage forms", report.dosage_forms],
              ["Price changes of medicines with stock", report.price_changes_with_stock],
              [applied ? 'Flagged "not in latest list"' : 'Would be flagged "not in latest list"', applied ? report.flagged_not_in_latest_list : report.would_flag_not_in_latest_list],
            ].map(([l, v]) => (
              <p key={String(l)} className="rounded-lg bg-muted/40 p-2 flex justify-between gap-2"><span>{l}</span><b>{Number(v ?? 0).toLocaleString("en-US")}</b></p>
            ))}
          </div>
          {Object.keys(report.errors).length > 0 && (
            <div>
              <p className="font-medium">Not imported ({report.skipped}):</p>
              <ul className="list-disc pl-5 text-muted-foreground">
                {Object.entries(report.errors).map(([k, v]) => <li key={k}><b>{v.count}</b> {REASON_TEXT[k] ?? k} (e.g. lines {v.lines.slice(0, 5).join(", ")})</li>)}
              </ul>
            </div>
          )}
          <div>
            <p className="font-medium">Imported, but please check:</p>
            <ul className="list-disc pl-5 text-muted-foreground">
              <li><b>{report.review.split_row}</b> rows split into one medicine per container or pack</li>
              <li><b>{report.review.high_price}</b> prices of 50,000 BDT or more</li>
              <li><b>{report.review.maybe_box}</b> single packs of 50 or more that may be a box of strips (read as one strip; see Pack Sizes to Review)</li>
              <li><b>{report.review.pack_gap}</b> rows where the strip and box size could not be worked out (set to 1 and 1)</li>
              <li><b>{report.review.price_warning}</b> pack prices that do not match the unit price</li>
              <li><b>{report.review.no_strength}</b> rows without a strength</li>
              <li><b>{report.review.controlled_review}</b> whose generic is on the controlled list (see below)</li>
            </ul>
          </div>
          {current && (
            <div className="flex flex-wrap gap-4">
              <a className="inline-flex items-center gap-1 text-accent underline" href={`/api/medicine-imports/${current.id}/file/errors`}><Download className="h-4 w-4" />Errors file (rows not imported)</a>
              <a className="inline-flex items-center gap-1 text-accent underline" href={`/api/medicine-imports/${current.id}/file/review`}><Download className="h-4 w-4" />Review file (rows to check)</a>
            </div>
          )}
        </section>
      )}

      {reviewList && reviewList.count > 0 && (
        <section className="bg-card rounded-xl border border-border p-4 space-y-2 text-sm" data-testid="controlled-review">
          <h2 className="font-semibold">Needs your review: generic is on the controlled list ({reviewList.count})</h2>
          <p className="text-xs text-muted-foreground">They are treated as controlled and are hidden online either way. &quot;Mark controlled&quot; also sets the controlled and prescription flags on these medicines; &quot;Reviewed&quot; only clears this list.</p>
          <ul className="max-h-48 overflow-y-auto divide-y divide-border">
            {reviewList.data.slice(0, 100).map((m) => <li key={m.id} className="py-1">{m.name} {m.strength} <span className="text-muted-foreground">({m.dosage_form}; {m.controlled_review_reason})</span></li>)}
          </ul>
          <div className="flex gap-2">
            <Button size="sm" onClick={() => resolve("controlled")}>Mark all listed as controlled</Button>
            <Button size="sm" variant="outline" onClick={() => resolve("dismiss")}>Reviewed, clear the list</Button>
          </div>
        </section>
      )}

      <section className="bg-card rounded-xl border border-border p-4 space-y-2 text-sm">
        <h2 className="font-semibold">Import log</h2>
        <table className="w-full">
          <thead><tr className="text-left text-muted-foreground text-xs"><th className="py-1">File</th><th>Status</th><th>By</th><th>When</th><th>Result</th></tr></thead>
          <tbody className="divide-y divide-border">
            {index?.imports.map((i) => (
              <tr key={i.id}>
                <td className="py-1.5">{i.file_name}</td>
                <td className="capitalize">{i.status.replace("_", " ")}</td>
                <td>{i.by ?? "-"}</td>
                <td className="text-xs">{formatDhakaTime(i.applied_at ?? i.dry_run_at ?? i.created_at)}</td>
                <td className="text-xs">{i.summary ? (i.status === "applied" ? `${i.summary.created ?? 0} created, ${i.summary.updated ?? 0} updated` : `${i.summary.would_create ?? 0} to create, ${i.summary.skipped ?? 0} skipped`) : "-"}</td>
              </tr>
            ))}
            {index && index.imports.length === 0 && <tr><td colSpan={5} className="py-2 text-muted-foreground">No imports yet.</td></tr>}
          </tbody>
        </table>
      </section>
    </div>
  );
}
