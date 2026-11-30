"use client";

import Link from "next/link";
import { useRef, useState } from "react";
import { Loader2, Upload } from "lucide-react";
import { toast } from "sonner";
import { Button } from "@/components/ui/button";
import { useAuth } from "@/components/providers/AuthProvider";
import { api } from "@/lib/api";
import { useLang } from "@/lib/i18n";
import { describeError } from "@/lib/useResource";

interface Candidate {
  id: number;
  name: string;
  strength: string | null;
  barcode: string | null;
  has_image: boolean;
}
interface FileRow {
  key: string | null;
  name: string;
  status: "matched" | "ambiguous" | "not_found" | "invalid";
  message: string | null;
  medicines: Candidate[];
  by: "barcode" | "name" | null;
  preview: string | null;
}
interface Preview {
  batch: string;
  files: FileRow[];
  counts: Record<string, number>;
}

/** Bulk: pick many pictures named after the medicine's barcode (or its name), check the matches in a preview, then attach. */
export default function MedicinePhotosBulk() {
  const { t } = useLang();
  const { hasRole } = useAuth();
  const input = useRef<HTMLInputElement>(null);
  const [preview, setPreview] = useState<Preview | null>(null);
  const [choice, setChoice] = useState<Record<string, number | null>>({});      // file key -> medicine id (null = leave out)
  const [sourceNote, setSourceNote] = useState("");
  const [source, setSource] = useState<"own_photo" | "manufacturer_permission">("own_photo");
  const [replace, setReplace] = useState(false);
  const [busy, setBusy] = useState<"preview" | "apply" | null>(null);
  const [result, setResult] = useState<{ attached: number; skipped: number; failed: number } | null>(null);

  if (!hasRole("Admin", "Manager")) return <p className="text-muted-foreground">{t("Only an Admin or a Manager can manage medicine photos.")}</p>;

  async function check(files: FileList | null) {
    if (!files || files.length === 0) return;
    setBusy("preview");
    setResult(null);
    try {
      const fd = new FormData();
      Array.from(files).forEach((f) => fd.append("files[]", f));
      const p = await api.post<Preview>("/api/medicine-images/bulk/preview", fd);
      setPreview(p);
      // matched pictures are ticked, except where the medicine already has a photo (the person decides)
      const c: Record<string, number | null> = {};
      for (const f of p.files) if (f.key && f.status === "matched") c[f.key] = f.medicines[0].has_image ? null : f.medicines[0].id;
      setChoice(c);
    } catch (e) {
      toast.error(describeError(e).message);
    } finally {
      setBusy(null);
      if (input.current) input.current.value = "";
    }
  }

  async function apply() {
    if (!preview) return;
    const items = Object.entries(choice).filter(([, id]) => id).map(([key, id]) => ({ key, medicine_id: id as number }));
    if (!items.length) {
      toast.error(t("Tick at least one picture."));
      return;
    }
    setBusy("apply");
    try {
      setResult(await api.post("/api/medicine-images/bulk/apply", { batch: preview.batch, items, replace, source_note: sourceNote.trim(), source }));
      setPreview(null);
    } catch (e) {
      toast.error(describeError(e).message);
    } finally {
      setBusy(null);
    }
  }

  const badge = (s: FileRow["status"]) =>
    ({ matched: "bg-success/15 text-success", ambiguous: "bg-warning/15 text-warning", not_found: "bg-muted text-muted-foreground", invalid: "bg-destructive/10 text-destructive" })[s];
  const label = (s: FileRow["status"]) => ({ matched: t("Matched"), ambiguous: t("Several medicines match: choose"), not_found: t("No medicine found"), invalid: t("Not usable") })[s];

  return (
    <div className="max-w-5xl space-y-5">
      <div>
        <h1 className="text-2xl font-bold text-foreground">{t("Medicine photos")}</h1>
        <p className="text-sm text-muted-foreground">
          {t("Attach many photos at once. Name each file after the medicine's barcode (for example 8901234567890.jpg) or after the medicine (napa-500mg.png). Nothing is saved until you check the preview and press Attach.")}
        </p>
      </div>

      <div className="bg-card rounded-xl border border-border p-5 space-y-3">
        <input ref={input} type="file" multiple accept="image/png,image/jpeg,image/webp" className="hidden" aria-label={t("Photo files")} data-testid="bulk-files" onChange={(e) => check(e.target.files)} />
        <Button type="button" variant="outline" disabled={busy !== null} onClick={() => input.current?.click()}>
          {busy === "preview" ? <Loader2 className="h-4 w-4 mr-2 animate-spin" /> : <Upload className="h-4 w-4 mr-2" />}
          {t("Choose photos (up to 50)")}
        </Button>
        <Link href="/inventory/images/missing" className="ml-3 text-sm underline text-accent" data-testid="to-missing">{t("Photos missing report")}</Link>
        <Link href="/inventory/images/review" className="ml-3 text-sm underline text-accent">{t("Picture review")}</Link>
        <p className="text-[11px] text-muted-foreground">{t("PNG, JPEG or WebP, each up to 5 MB. Each picture is checked by its content.")}</p>
      </div>

      {result && (
        <div className="rounded-lg border border-success/30 bg-success/10 px-4 py-3 text-sm" data-testid="bulk-result">
          {t("Attached")}: <b>{result.attached}</b> · {t("skipped (already had a photo)")}: <b>{result.skipped}</b> · {t("failed")}: <b>{result.failed}</b>
        </div>
      )}

      {preview && (
        <div className="bg-card rounded-xl border border-border overflow-hidden" data-testid="bulk-preview">
          <div className="px-5 py-3 border-b border-border flex flex-wrap items-center justify-between gap-3">
            <p className="text-sm">
              {t("Preview")}: {preview.files.length} {t("files")} · {Object.entries(preview.counts).map(([k, n]) => `${label(k as FileRow["status"])}: ${n}`).join(" · ")}
            </p>
            <label className="text-sm flex items-center gap-2">
              <input type="checkbox" checked={replace} onChange={(e) => setReplace(e.target.checked)} /> {t("Replace photos that already exist")}
            </label>
          </div>
          <table className="w-full text-sm">
            <tbody className="divide-y divide-border">
              {preview.files.map((f) => (
                <tr key={f.name + f.key} data-testid={`bulk-row-${f.name}`}>
                  <td className="px-4 py-2 w-20">
                    {f.preview ? (
                      // eslint-disable-next-line @next/next/no-img-element
                      <img src={f.preview} alt={f.name} className="h-14 w-14 object-contain rounded border border-border bg-white" />
                    ) : null}
                  </td>
                  <td className="px-2 py-2">
                    <p className="font-medium break-all">{f.name}</p>
                    <span className={`inline-block rounded-full px-2 py-0.5 text-[11px] font-semibold ${badge(f.status)}`}>{label(f.status)}</span>
                    {f.message && <p className="text-xs text-destructive mt-1">{f.message}</p>}
                  </td>
                  <td className="px-2 py-2">
                    {f.key && f.medicines.length > 0 && (
                      <select
                        className="rounded-md border border-border bg-background px-2 py-1.5 text-sm max-w-xs"
                        aria-label={`${t("Medicine for")} ${f.name}`}
                        value={choice[f.key] ?? ""}
                        onChange={(e) => setChoice((c) => ({ ...c, [f.key as string]: e.target.value ? Number(e.target.value) : null }))}
                      >
                        <option value="">{t("Leave this picture out")}</option>
                        {f.medicines.map((m) => (
                          <option key={m.id} value={m.id}>
                            {m.name} {m.strength ?? ""} {m.barcode ? `(${m.barcode})` : ""} {m.has_image ? `- ${t("has a photo")}` : ""}
                          </option>
                        ))}
                      </select>
                    )}
                  </td>
                </tr>
              ))}
            </tbody>
          </table>
          <div className="px-5 py-3 border-t border-border space-y-2">
            <label className="block text-sm">
              <span className="font-medium mr-2">{t("Who made these photos?")}</span>
              <select className="rounded-md border border-border bg-background px-2 py-1.5" value={source} onChange={(e) => setSource(e.target.value as typeof source)}>
                <option value="own_photo">{t("The shop (own photos)")}</option>
                <option value="manufacturer_permission">{t("A manufacturer or distributor who gave permission")}</option>
              </select>
            </label>
            <label className="block text-sm">
              <span className="font-medium">{t("Source and permission (required)")}</span>
              <input className="mt-1 w-full rounded-md border border-border bg-background px-3 py-2 text-sm" value={sourceNote} onChange={(e) => setSourceNote(e.target.value)} placeholder={t("e.g. Photos taken in our shop / supplied by Acme Distributors with their written permission")} data-testid="source-note" />
              <span className="text-[11px] text-muted-foreground">{t("Photos must be taken by the shop or supplied with permission. This note is kept in the audit log.")}</span>
            </label>
          </div>
          <div className="px-5 py-3 border-t border-border flex gap-3">
            <Button type="button" onClick={apply} disabled={busy !== null || sourceNote.trim().length < 5} data-testid="bulk-apply">
              {busy === "apply" && <Loader2 className="h-4 w-4 mr-2 animate-spin" />}
              {t("Attach the ticked photos")}
            </Button>
            <Button type="button" variant="ghost" onClick={() => setPreview(null)}>{t("Cancel")}</Button>
          </div>
        </div>
      )}
    </div>
  );
}
