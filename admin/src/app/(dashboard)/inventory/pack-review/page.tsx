"use client";

import { useCallback, useEffect, useRef, useState } from "react";
import { Download } from "lucide-react";
import { toast } from "sonner";
import { Button } from "@/components/ui/button";
import { useAuth } from "@/components/providers/AuthProvider";
import { api } from "@/lib/api";
import { describeError } from "@/lib/useResource";

interface Status {
  counts: Record<string, number>;
  kinds: Record<string, string>;
}
interface Preview {
  rows_read: number;
  will_change: number;
  confirmed_unchanged: number;
  with_stock_movements: number;
  error_count: number;
  errors: { line: number; reason: string }[];
  examples: { name: string; from: string; to: string }[];
  stock_warnings: { line: number; id: number; name: string; stock_in_smallest_unit: number; stock_before: string; stock_after: string; warning: string }[];
  applied: boolean;
}

/** Admin only: correct the strip / box sizes of imported medicines that may be wrong, through a CSV with a preview. */
export default function PackReviewPage() {
  const { hasRole } = useAuth();
  const isAdmin = hasRole("Admin");
  const ref = useRef<HTMLInputElement>(null);
  const [status, setStatus] = useState<Status | null>(null);
  const [file, setFile] = useState<File | null>(null);
  const [preview, setPreview] = useState<Preview | null>(null);
  const [done, setDone] = useState<Preview | null>(null);
  const [confirm, setConfirm] = useState(false);
  const [busy, setBusy] = useState(false);

  const load = useCallback(() => api.get<Status>("/api/pack-review").then(setStatus).catch(() => {}), []);
  useEffect(() => {
    if (!isAdmin) return;
    const t = setTimeout(load, 0);
    return () => clearTimeout(t);
  }, [isAdmin, load]);

  if (!isAdmin) return <p className="text-muted-foreground">Only an Admin corrects pack sizes.</p>;

  const run = async (previewOnly: boolean) => {
    if (!file) return;
    setBusy(true);
    try {
      const fd = new FormData();
      fd.append("file", file);
      fd.append("preview", previewOnly ? "1" : "0");
      fd.append("confirm_stock_changes", confirm ? "1" : "0");
      const r = await api.post<Preview>("/api/pack-review/import", fd);
      if (previewOnly) {
        setPreview(r);
        setDone(null);
        setConfirm(false);
      } else {
        setDone(r);
        setPreview(null);
        setFile(null);
        if (ref.current) ref.current.value = "";
        toast.success("Pack sizes saved (one audit entry per changed medicine)");
        await load();
      }
    } catch (e) {
      toast.error(describeError(e).message);
    } finally {
      setBusy(false);
    }
  };

  const needsConfirm = (preview?.with_stock_movements ?? 0) > 0;

  return (
    <div className="space-y-6">
      <div>
        <h1 className="text-2xl font-bold text-foreground">Pack Sizes to Review</h1>
        <p className="text-muted-foreground mt-1">
          Imported medicines whose strip or box size may be wrong. Download the list, correct <b>units_per_strip</b> and <b>strips_per_box</b>, upload it, check the preview, then apply. Stock is always kept in the smallest unit: a change never alters a quantity, only how it is written.
        </p>
      </div>

      <section className="bg-card rounded-xl border border-border p-4 space-y-2 text-sm" data-testid="pack-counts">
        <h2 className="font-semibold">1. Download the list</h2>
        {status && (
          <ul className="list-disc pl-5 text-muted-foreground">
            {Object.entries(status.kinds).map(([k, label]) => (
              <li key={k}>
                {label}: <b>{(status.counts[k] ?? 0).toLocaleString("en-US")}</b>{" "}
                <a className="inline-flex items-center gap-1 text-accent underline" href={`/api/pack-review/export?kind=${k}`}>
                  <Download className="h-3.5 w-3.5" />CSV
                </a>
              </li>
            ))}
          </ul>
        )}
        <a className="inline-flex items-center gap-1 text-accent underline" href="/api/pack-review/export">
          <Download className="h-4 w-4" />All of them (CSV)
        </a>
        <p className="text-xs text-muted-foreground">A medicine leaves the list once it appears in an applied file, whether you changed it or confirmed it as right.</p>
      </section>

      <section className="bg-card rounded-xl border border-border p-4 space-y-3 text-sm">
        <h2 className="font-semibold">2. Upload the corrected file</h2>
        <input ref={ref} type="file" accept=".csv,text/csv" aria-label="Corrected pack size file" onChange={(e) => { setFile(e.target.files?.[0] ?? null); setPreview(null); setDone(null); }} />
        <div className="flex gap-2">
          <Button variant="outline" size="sm" disabled={busy || !file} onClick={() => run(true)}>Preview</Button>
          <Button size="sm" disabled={busy || !preview || preview.error_count > 0 || preview.will_change + preview.confirmed_unchanged === 0 || (needsConfirm && !confirm)} onClick={() => run(false)}>Apply</Button>
        </div>

        {preview && (
          <div className="rounded-lg border border-border bg-muted/40 p-3 space-y-2" data-testid="pack-preview">
            <p>
              {preview.rows_read} rows: <b>{preview.will_change}</b> will change, {preview.confirmed_unchanged} confirmed as they are, {preview.error_count} bad rows.
            </p>
            {preview.examples.length > 0 && <p className="text-muted-foreground">e.g. {preview.examples.slice(0, 5).map((x) => `${x.name} ${x.from} → ${x.to}`).join("; ")}</p>}
            {preview.errors.map((er) => <p key={er.line} className="text-xs text-destructive">Line {er.line}: {er.reason}</p>)}
            {needsConfirm && (
              <div className="rounded-lg border border-warning/40 bg-warning/10 p-3 space-y-2" role="alert" data-testid="pack-stock-warning">
                <p className="font-semibold">{preview.with_stock_movements} of these medicines already have stock movements.</p>
                <p className="text-xs">The stock quantity does not change. Only how it is written changes:</p>
                <table className="w-full text-xs">
                  <thead><tr className="text-left text-muted-foreground"><th>Medicine</th><th>Stock (smallest unit)</th><th>Now reads</th><th>Will read</th></tr></thead>
                  <tbody>{preview.stock_warnings.map((w) => <tr key={w.id}><td>{w.name}</td><td>{w.stock_in_smallest_unit}</td><td>{w.stock_before}</td><td>{w.stock_after}</td></tr>)}</tbody>
                </table>
                <label className="flex items-center gap-2"><input type="checkbox" checked={confirm} onChange={(e) => setConfirm(e.target.checked)} />I understand the stock display of these medicines will change</label>
              </div>
            )}
            <p className="text-xs text-muted-foreground">{preview.error_count > 0 ? "A file with bad rows is not applied. Fix them and upload again." : "Nothing is saved until you press Apply."}</p>
          </div>
        )}
        {done && <p className="rounded-lg border border-success/30 bg-success/5 p-3" data-testid="pack-done">Saved: {done.will_change} changed, {done.confirmed_unchanged} confirmed.</p>}
      </section>
    </div>
  );
}
