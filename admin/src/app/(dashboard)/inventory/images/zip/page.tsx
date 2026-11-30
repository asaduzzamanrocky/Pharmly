"use client";

import Link from "next/link";
import { useRef, useState } from "react";
import { FileArchive, Loader2, Upload } from "lucide-react";
import { toast } from "sonner";
import { Button } from "@/components/ui/button";
import { Input } from "@/components/ui/input";
import BatchList from "@/components/images/BatchList";
import MedicineSearchBox from "@/components/images/MedicineSearchBox";
import { useAuth } from "@/components/providers/AuthProvider";
import { api } from "@/lib/api";
import { withBase } from "@/lib/basePath";
import { useLang } from "@/lib/i18n";
import { describeError } from "@/lib/useResource";

type RowStatus = "matched" | "ambiguous" | "unmatched" | "duplicate" | "too_small" | "too_large" | "wrong_type" | "refused";

interface Row {
  key: string | null;
  name: string;
  status: RowStatus;
  message: string | null;
  by: string | null;
  preview: string | null;
  medicines: { id: number; name: string; strength: string | null; barcode: string | null; has_image: boolean }[];
}

interface Batch {
  id: number;
  status: string;
  counts: Record<string, number>;
  report: Row[];
  source_name: string;
}

const LABEL: Record<RowStatus, string> = {
  matched: "Matched",
  ambiguous: "Several medicines match: choose",
  unmatched: "No medicine found: pair by hand",
  duplicate: "Duplicate",
  too_small: "Too small",
  too_large: "Too large",
  wrong_type: "Wrong type",
  refused: "Licence not allowed",
};

/** Admin: check a ZIP of pictures the shop may use, see exactly what would happen, pair the rest by hand, then store (and undo if needed). */
export default function ZipImport() {
  const { t } = useLang();
  const { hasRole } = useAuth();
  const zipInput = useRef<HTMLInputElement>(null);
  const [zip, setZip] = useState<File | null>(null);
  const [csv, setCsv] = useState<File | null>(null);
  const [meta, setMeta] = useState({ source_name: "", permission_note: "", licence_note: "" });
  const [batch, setBatch] = useState<Batch | null>(null);
  const [choice, setChoice] = useState<Record<string, { id: number; label: string } | null>>({});
  const [approveAll, setApproveAll] = useState(false);
  const [busy, setBusy] = useState<"preview" | "apply" | null>(null);
  const [done, setDone] = useState<Record<string, number> | null>(null);
  const [batchKey, setBatchKey] = useState(0);

  if (!hasRole("Admin")) return <p className="text-muted-foreground">{t("Only an Admin can import images.")}</p>;

  const ready = zip && meta.source_name.trim().length >= 2 && meta.permission_note.trim().length >= 10 && meta.licence_note.trim().length >= 2;

  async function check() {
    if (!zip) return;
    setBusy("preview");
    setDone(null);
    try {
      const fd = new FormData();
      fd.append("zip", zip);
      if (csv) fd.append("csv", csv);
      Object.entries(meta).forEach(([k, v]) => fd.append(k, v.trim()));
      const r = await api.post<{ batch: Batch }>("/api/medicine-images/zip/preview", fd);
      setBatch(r.batch);
      const c: Record<string, { id: number; label: string } | null> = {};
      for (const row of r.batch.report) if (row.key && row.status === "matched") c[row.key] = { id: row.medicines[0].id, label: `${row.medicines[0].name} ${row.medicines[0].strength ?? ""}` };
      setChoice(c);
    } catch (e) {
      toast.error(describeError(e).message);
    } finally {
      setBusy(null);
    }
  }

  async function apply() {
    if (!batch) return;
    const items = Object.entries(choice).filter(([, v]) => v).map(([key, v]) => ({ key, medicine_id: (v as { id: number }).id }));
    if (!items.length) {
      toast.error(t("Choose at least one picture."));
      return;
    }
    setBusy("apply");
    try {
      const r = await api.post<{ batch: Batch }>(`/api/medicine-images/zip/${batch.id}/apply`, { items, approve_all: approveAll });
      setDone(r.batch.counts);
      setBatch(null);
      setZip(null);
      setCsv(null);
      if (zipInput.current) zipInput.current.value = "";
      setBatchKey((k) => k + 1);
    } catch (e) {
      toast.error(describeError(e).message);
    } finally {
      setBusy(null);
    }
  }

  const field = (k: keyof typeof meta, label: string, placeholder: string) => (
    <label className="block text-sm">
      <span className="font-medium">{t(label)}</span>
      <Input value={meta[k]} onChange={(e) => setMeta((m) => ({ ...m, [k]: e.target.value }))} placeholder={t(placeholder)} data-testid={`zip-${k}`} />
    </label>
  );

  return (
    <div className="max-w-5xl space-y-5">
      <div>
        <h1 className="text-2xl font-bold text-foreground">{t("Import images (ZIP)")}</h1>
        <p className="text-sm text-muted-foreground">
          {t("Only pictures you are allowed to use. Name each file by barcode, as brand_strength_form (napa_500mg_tablet.jpg) or by the exact brand name, or include manifest.csv. Nothing is stored until you check the preview.")}
        </p>
        <p className="text-sm mt-1"><Link href="/inventory/images/review" className="underline text-accent">{t("Picture review")}</Link></p>
      </div>

      <div className="bg-card rounded-xl border border-border p-5 space-y-3">
        {field("source_name", "Source (who gave you the pictures)", "e.g. Acme Distributors")}
        {field("permission_note", "Written permission (kept in the audit log)", "e.g. E-mail from Acme on 20 November 2026, saved in the shop file")}
        {field("licence_note", "Licence note", "e.g. Written permission / CC0")}
        <div className="flex flex-wrap items-center gap-3">
          <input ref={zipInput} type="file" accept=".zip,application/zip" className="hidden" data-testid="zip-file" aria-label={t("ZIP file")} onChange={(e) => setZip(e.target.files?.[0] ?? null)} />
          <Button type="button" variant="outline" onClick={() => zipInput.current?.click()}><FileArchive className="h-4 w-4 mr-1" />{zip ? zip.name : t("Choose a ZIP file")}</Button>
          <label className="text-sm">
            <span className="mr-2">{t("CSV (optional)")}</span>
            <input type="file" accept=".csv,text/csv" data-testid="zip-csv" onChange={(e) => setCsv(e.target.files?.[0] ?? null)} />
          </label>
          <Button type="button" disabled={!ready || busy !== null} onClick={check} data-testid="zip-check">
            {busy === "preview" ? <Loader2 className="h-4 w-4 mr-1 animate-spin" /> : <Upload className="h-4 w-4 mr-1" />}{t("Check the pictures")}
          </Button>
        </div>
      </div>

      {done && (
        <div className="rounded-lg border border-success/30 bg-success/10 px-4 py-3 text-sm" data-testid="zip-result">
          {t("Stored")}: <b>{done.stored ?? 0}</b> · {t("approved")}: <b>{done.approved ?? 0}</b> · {t("not stored")}: <b>{done.not_stored ?? 0}</b>. {t("The rest wait in Picture review.")}
        </div>
      )}

      {batch && (
        <div className="bg-card rounded-xl border border-border overflow-x-auto" data-testid="zip-preview">
          <p className="px-5 py-3 border-b border-border text-sm">
            {t("Preview")}: {Object.entries(batch.counts).map(([k, n]) => `${t(LABEL[k as RowStatus] ?? k)}: ${n}`).join(" · ")}
          </p>
          <table className="w-full text-sm">
            <tbody className="divide-y divide-border">
              {batch.report.map((r, i) => (
                <tr key={`${r.name}-${i}`} data-testid={`zip-row-${r.name}`}>
                  <td className="px-4 py-2 w-20">
                    {r.preview && (
                      // eslint-disable-next-line @next/next/no-img-element
                      <img src={withBase(r.preview)} alt={r.name} className="h-14 w-14 rounded border border-border bg-white object-contain" />
                    )}
                  </td>
                  <td className="px-2 py-2">
                    <p className="font-medium break-all">{r.name}</p>
                    <p className="text-xs">{t(LABEL[r.status])}{r.by ? ` (${r.by})` : ""}</p>
                    {r.message && <p className="text-xs text-muted-foreground">{r.message}</p>}
                  </td>
                  <td className="px-2 py-2 min-w-64">
                    {r.key && (
                      <div className="space-y-1">
                        {choice[r.key] ? (
                          <p data-testid="zip-chosen">
                            → <b>{choice[r.key]?.label}</b>{" "}
                            <button type="button" className="underline text-xs" onClick={() => setChoice((c) => ({ ...c, [r.key as string]: null }))}>{t("Leave out")}</button>
                          </p>
                        ) : (
                          <>
                            {r.medicines.map((m) => (
                              <button key={m.id} type="button" className="block underline text-accent text-left" onClick={() => setChoice((c) => ({ ...c, [r.key as string]: { id: m.id, label: `${m.name} ${m.strength ?? ""}` } }))}>
                                {m.name} {m.strength} {m.barcode ? `(${m.barcode})` : ""} {m.has_image ? `- ${t("has a photo")}` : ""}
                              </button>
                            ))}
                            <MedicineSearchBox label={t("Pair by hand: search a medicine")} testId="zip-pair" onPick={(m) => setChoice((c) => ({ ...c, [r.key as string]: { id: m.id, label: `${m.name} ${m.strength}` } }))} />
                          </>
                        )}
                      </div>
                    )}
                  </td>
                </tr>
              ))}
            </tbody>
          </table>
          <div className="px-5 py-3 border-t border-border space-y-3">
            <label className="flex items-start gap-2 text-sm">
              <input type="checkbox" checked={approveAll} onChange={(e) => setApproveAll(e.target.checked)} data-testid="zip-approve-all" className="mt-1" />
              <span>{t("Approve all matched pictures now (I have checked them above). Pictures paired by hand always wait for review.")}</span>
            </label>
            <div className="flex gap-3">
              <Button type="button" onClick={apply} disabled={busy !== null} data-testid="zip-apply">
                {busy === "apply" && <Loader2 className="h-4 w-4 mr-1 animate-spin" />}{t("Import the chosen pictures")}
              </Button>
              <Button type="button" variant="ghost" onClick={() => setBatch(null)}>{t("Cancel")}</Button>
            </div>
          </div>
        </div>
      )}

      <BatchList refreshKey={batchKey} onChanged={() => setBatchKey((k) => k + 1)} />
    </div>
  );
}
