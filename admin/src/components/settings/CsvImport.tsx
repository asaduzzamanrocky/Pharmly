"use client";

import { useRef, useState } from "react";
import { toast } from "sonner";
import { Button } from "@/components/ui/button";
import { api } from "@/lib/api";
import { describeError } from "@/lib/useResource";

interface Result {
  rows_read: number;
  error_count: number;
  errors: { line: number; reason: string }[];
  applied: boolean;
  [key: string]: unknown;
}

/** Upload a CSV, preview what would change (and every bad row), then apply. Nothing is saved by the preview. */
export default function CsvImport({ url, title, help, summaryOf, onDone }: { url: string; title: string; help: string; summaryOf: (r: Result) => string; onDone?: () => void }) {
  const ref = useRef<HTMLInputElement>(null);
  const [file, setFile] = useState<File | null>(null);
  const [preview, setPreview] = useState<Result | null>(null);
  const [done, setDone] = useState<Result | null>(null);
  const [busy, setBusy] = useState(false);

  const run = async (previewOnly: boolean) => {
    if (!file) return;
    setBusy(true);
    try {
      const fd = new FormData();
      fd.append("file", file);
      fd.append("preview", previewOnly ? "1" : "0");
      const r = await api.post<Result>(url, fd);
      if (previewOnly) {
        setPreview(r);
        setDone(null);
      } else {
        setDone(r);
        setPreview(null);
        setFile(null);
        if (ref.current) ref.current.value = "";
        toast.success("Import applied");
        onDone?.();
      }
    } catch (e) {
      toast.error(describeError(e).message);
      if (!previewOnly) run(true);   // show the bad rows again
    } finally {
      setBusy(false);
    }
  };

  return (
    <div className="space-y-2 text-sm">
      <h3 className="font-semibold">{title}</h3>
      <p className="text-xs text-muted-foreground">{help}</p>
      <input ref={ref} type="file" accept=".csv,text/csv,text/plain" aria-label={`${title} file`} className="text-sm" onChange={(e) => { setFile(e.target.files?.[0] ?? null); setPreview(null); setDone(null); }} />
      <div className="flex gap-2">
        <Button variant="outline" size="sm" disabled={busy || !file} onClick={() => run(true)}>Preview</Button>
        <Button size="sm" disabled={busy || !preview || preview.error_count > 0} onClick={() => run(false)}>Apply</Button>
      </div>
      {preview && (
        <div className="rounded-lg border border-border bg-muted/40 p-3 space-y-1" data-testid="csv-preview">
          <p>{summaryOf(preview)}</p>
          {preview.errors.map((er) => (
            <p key={er.line} className="text-xs text-destructive">Line {er.line}: {er.reason}</p>
          ))}
          <p className="text-xs text-muted-foreground">{preview.error_count > 0 ? "Fix the rows above and choose the file again. A file with bad rows is not applied." : "Nothing is saved until you press Apply."}</p>
        </div>
      )}
      {done && <p className="rounded-lg border border-success/30 bg-success/5 p-3" data-testid="csv-done">{summaryOf(done)}. One audit entry was written.</p>}
    </div>
  );
}
