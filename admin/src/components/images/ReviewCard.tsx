"use client";

import { useState } from "react";
import { Check, ExternalLink, Trash2, X } from "lucide-react";
import { toast } from "sonner";
import { Button } from "@/components/ui/button";
import { Input } from "@/components/ui/input";
import MedicineSearchBox from "@/components/images/MedicineSearchBox";
import { useAuth } from "@/components/providers/AuthProvider";
import { api } from "@/lib/api";
import { withBase } from "@/lib/basePath";
import { FORM_KINDS, SOURCE_LABEL, type ReviewImage } from "@/lib/images";
import { useLang } from "@/lib/i18n";
import { describeError } from "@/lib/useResource";

/** One picture next to the catalogue entry it would belong to, with its licence and source, and the decisions an Admin or Pharmacist can make. */
export default function ReviewCard({ img, selected, onSelect, onChanged }: { img: ReviewImage; selected: boolean; onSelect: (on: boolean) => void; onChanged: () => void }) {
  const { t } = useLang();
  const { hasRole } = useAuth();
  const decide = hasRole("Admin", "Pharmacist");
  const [form, setForm] = useState<string>(img.match_form ?? "");
  const [note, setNote] = useState("");
  const [rematching, setRematching] = useState(false);
  const [busy, setBusy] = useState(false);

  async function run(fn: () => Promise<unknown>, done: string) {
    setBusy(true);
    try {
      await fn();
      toast.success(done);
      onChanged();
    } catch (e) {
      toast.error(describeError(e).message);
    } finally {
      setBusy(false);
    }
  }

  const confidence = img.confidence === "high" ? "bg-success/15 text-success" : img.confidence === "medium" ? "bg-warning/15 text-warning" : "bg-muted text-muted-foreground";

  return (
    <article className="bg-card rounded-xl border border-border p-4 grid gap-4 md:grid-cols-[11rem_1fr_1fr]" data-testid="review-card">
      <div className="space-y-2">
        {/* eslint-disable-next-line @next/next/no-img-element */}
        <img src={withBase(img.file)} alt={img.medicine?.name ?? img.generic?.name ?? ""} className="aspect-[4/3] w-full rounded-md border border-border bg-white object-contain" />
        {img.status === "pending" && img.confidence === "high" && decide && (
          <label className="flex items-center gap-2 text-sm">
            <input type="checkbox" checked={selected} onChange={(e) => onSelect(e.target.checked)} data-testid="review-select" />
            {t("Select for bulk approval")}
          </label>
        )}
      </div>

      <div className="space-y-1 text-sm">
        <p className="text-[11px] font-semibold uppercase tracking-wide text-muted-foreground">{t("Catalogue entry")}</p>
        {img.medicine ? (
          <>
            <p className="font-semibold" data-testid="review-medicine">
              {img.medicine.name} {img.medicine.strength}
            </p>
            <p>
              {img.medicine.dosage_form} · {img.medicine.generic ?? "-"} · {img.medicine.brand ?? "-"}
            </p>
            {img.medicine.barcode && <p className="text-muted-foreground">{img.medicine.barcode}</p>}
            {img.medicine.has_approved_photo && <p className="text-warning text-xs">{t("This medicine already has a photo: approving replaces it.")}</p>}
          </>
        ) : (
          <>
            <p className="font-semibold" data-testid="review-generic">
              {t("Illustration for the generic")} {img.generic?.name}
            </p>
            <p className="text-xs text-muted-foreground">{t("Shown only on product pages of this generic with the chosen dosage form, labelled as an illustration.")}</p>
            {img.status === "pending" && decide && (
              <label className="flex items-center gap-2">
                <span>{t("Dosage form shown")}</span>
                <select className="rounded-md border border-border bg-background px-2 py-1" value={form} onChange={(e) => setForm(e.target.value)} data-testid="review-form">
                  <option value="">{t("Choose...")}</option>
                  {FORM_KINDS.filter((k) => k !== "other").map((k) => (
                    <option key={k} value={k}>
                      {k}
                    </option>
                  ))}
                </select>
              </label>
            )}
            {img.match_strength && <p className="text-xs">{t("Strength")}: {img.match_strength}</p>}
          </>
        )}
        {img.confidence && <span className={`inline-block rounded-full px-2 py-0.5 text-[11px] font-semibold ${confidence}`}>{t("Match")}: {img.confidence}</span>}
        {img.match_note && <p className="text-xs text-muted-foreground break-words">{img.match_note}</p>}
      </div>

      <div className="space-y-1 text-sm">
        <p className="text-[11px] font-semibold uppercase tracking-wide text-muted-foreground">{t("Source and licence")}</p>
        <p>{t(SOURCE_LABEL[img.source] ?? img.source)} · {img.width}×{img.height}</p>
        <p data-testid="review-licence">
          {img.licence_url ? (
            <a href={img.licence_url} target="_blank" rel="noreferrer noopener" className="underline text-accent">{img.licence_name}</a>
          ) : (
            img.licence_name ?? t("Permission on file")
          )}
        </p>
        {!img.licence_allowed && <p className="text-xs text-destructive">{t("This licence is switched off now: it cannot be approved.")}</p>}
        {img.attribution_text && <p className="text-xs">{img.attribution_text}</p>}
        {img.review_note && <p className="text-xs text-muted-foreground break-words">{img.review_note}</p>}
        {img.source_url && (
          <a href={img.source_url} target="_blank" rel="noreferrer noopener" className="inline-flex items-center gap-1 text-xs underline text-accent">
            {t("Open the source page")} <ExternalLink className="h-3 w-3" />
          </a>
        )}
        {img.approved_by && <p className="text-xs text-muted-foreground">{t("Approved by")} {img.approved_by}</p>}

        {decide && (
          <div className="flex flex-wrap gap-2 pt-2">
            {img.status !== "approved" && (
              <Button type="button" size="sm" disabled={busy || (img.level === "generic" && !form)} data-testid="review-approve"
                onClick={() => run(() => api.post(`/api/medicine-images/${img.id}/approve`, img.level === "generic" ? { form } : {}), t("Approved: now public"))}>
                <Check className="h-4 w-4 mr-1" />{t("Approve")}
              </Button>
            )}
            {img.status !== "rejected" && (
              <>
                <Input value={note} onChange={(e) => setNote(e.target.value)} placeholder={t("Reason (optional)")} aria-label={t("Reason (optional)")} className="h-8 w-40" />
                <Button type="button" size="sm" variant="outline" disabled={busy} data-testid="review-reject" onClick={() => run(() => api.post(`/api/medicine-images/${img.id}/reject`, { note: note || null }), t("Rejected"))}>
                  <X className="h-4 w-4 mr-1" />{t("Reject")}
                </Button>
              </>
            )}
            <Button type="button" size="sm" variant="ghost" onClick={() => setRematching((v) => !v)} data-testid="review-rematch">{t("Re-match")}</Button>
            {hasRole("Admin") && (
              <Button type="button" size="sm" variant="ghost" aria-label={t("Delete picture")} disabled={busy}
                onClick={() => window.confirm(t("Delete this picture and its files?")) && run(() => api.delete(`/api/medicine-images/${img.id}`), t("Deleted"))}>
                <Trash2 className="h-4 w-4" />
              </Button>
            )}
          </div>
        )}
        {rematching && (
          <div className="space-y-2 rounded-md bg-muted/50 p-2">
            <p className="text-xs text-muted-foreground">{t("A new match waits for approval again.")}</p>
            {img.source !== "dailymed" && (
              <MedicineSearchBox label={t("Photo of this medicine...")} testId="rematch-medicine" onPick={(m) => run(() => api.post(`/api/medicine-images/${img.id}/rematch`, { medicine_id: m.id }), t("Re-matched"))} />
            )}
            <MedicineSearchBox label={t("Illustration for the generic of...")} testId="rematch-generic"
              onPick={(m) => (m.generic_id ? run(() => api.post(`/api/medicine-images/${img.id}/rematch`, { generic_id: m.generic_id }), t("Re-matched")) : toast.error(t("That medicine has no generic.")))} />
          </div>
        )}
      </div>
    </article>
  );
}
