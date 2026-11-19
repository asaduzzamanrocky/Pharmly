"use client";

import { useState } from "react";
import { TriangleAlert } from "lucide-react";
import { Button } from "@/components/ui/button";
import { Dialog, DialogContent, DialogDescription, DialogHeader, DialogTitle } from "@/components/ui/dialog";
import { selectClass } from "@/components/ui/data-table-parts";
import { summarize, type PackUnit } from "@/lib/packSummary";
import { stockDisplay } from "@/lib/purchasing";
import { cn } from "@/lib/utils";

import { useLang } from "@/lib/i18n";
export interface PackQuestion {
  medicine_id: number;
  name: string;
  dosage_form: string;
  review: string | null;
  review_label: string | null;
  units_per_strip: number;
  strips_per_box: number;
  has_stock_movements: boolean;
  stock_in_smallest_unit: number;
  stock_display_now: string;
  question: string;
}

export interface PackAnswer {
  units_per_strip: number;
  strips_per_box: number;
  confirm_stock_change: boolean;
}

/** The lines (unit and count) the receiver already entered for each medicine, so the dialog can show what the correction means. */
export type PackLines = Record<number, { unit: PackUnit; quantity: number }[]>;

/**
 * Goods receipt / Receive Stock / stock adjustment (increase), first time a medicine marked "may be a box of strips" / "pack sizes not worked out"
 * gets stock: the receiver confirms or corrects its strip and box size BEFORE the batch is saved. Prefilled with the current values.
 *
 * When a size is CORRECTED, a second step shows what the line now means ("You are receiving 3 strips = 30 tablets (10 per strip)"). If the total
 * is more than 5 times, or less than a fifth, of the old reading it is shown in a warning colour ("This is very different from before. Check the
 * count.") and the receiver presses Confirm once more. The quantity is never cleared or retyped.
 */
export default function PackConfirmDialog({
  questions,
  lines = {},
  verb = "receiving",
  onConfirm,
  onCancel,
}: {
  questions: PackQuestion[];
  lines?: PackLines;
  verb?: "receiving" | "adding";
  onConfirm: (answers: Record<number, PackAnswer>) => void;
  onCancel: () => void;
}) {
  const { t } = useLang();
  const [values, setValues] = useState<Record<number, { u: string; s: string; ok: boolean }>>(() =>
    Object.fromEntries(questions.map((q) => [q.medicine_id, { u: String(q.units_per_strip), s: String(q.strips_per_box), ok: false }])),
  );
  const [stage, setStage] = useState<"answer" | "check">("answer");

  const parsed = (q: PackQuestion) => {
    const v = values[q.medicine_id];
    const u = Number(v.u);
    const s = Number(v.s);
    const valid = Number.isInteger(u) && Number.isInteger(s) && u >= 1 && s >= 1 && u <= 100000 && s <= 100000;
    return { u, s, valid, changed: valid && (u !== q.units_per_strip || s !== q.strips_per_box) };
  };
  const set = (id: number, patch: Partial<{ u: string; s: string; ok: boolean }>) => setValues((x) => ({ ...x, [id]: { ...x[id], ...patch } }));

  const ready = questions.every((q) => {
    const p = parsed(q);
    return p.valid && (!p.changed || !q.has_stock_movements || values[q.medicine_id].ok);
  });

  const answers = (): Record<number, PackAnswer> => {
    const out: Record<number, PackAnswer> = {};
    for (const q of questions) {
      const p = parsed(q);
      out[q.medicine_id] = { units_per_strip: p.u, strips_per_box: p.s, confirm_stock_change: p.changed && q.has_stock_movements };
    }
    return out;
  };

  /** What each line means with the corrected sizes (only for medicines whose sizes were CHANGED and that have a line with a count). */
  const checks = questions
    .filter((q) => parsed(q).changed)
    .map((q) => {
      const p = parsed(q);
      const entered = (lines[q.medicine_id] ?? []).filter((l) => l.quantity > 0);
      return {
        q,
        items: entered.map((l) =>
          summarize({ quantity: l.quantity, unit: l.unit, old: { units_per_strip: q.units_per_strip, strips_per_box: q.strips_per_box }, next: { units_per_strip: p.u, strips_per_box: p.s }, dosageForm: q.dosage_form, verb }),
        ),
      };
    })
    .filter((c) => c.items.length > 0);

  const next = () => (checks.length > 0 ? setStage("check") : onConfirm(answers()));

  return (
    <Dialog open onOpenChange={(o) => !o && onCancel()}>
      <DialogContent className="max-w-xl max-h-[90vh] overflow-y-auto" data-testid="pack-confirm">
        {stage === "answer" ? (
          <>
            <DialogHeader>
              <DialogTitle>{t("Confirm the pack size before saving")}</DialogTitle>
              <DialogDescription>
                This medicine&apos;s pack size came from an import and was never checked. Look at the box and answer once; you will not be asked again.
              </DialogDescription>
            </DialogHeader>
            <div className="space-y-4 text-sm">
              {questions.map((q) => {
                const p = parsed(q);
                const v = values[q.medicine_id];
                return (
                  <div key={q.medicine_id} className="rounded-lg border border-border p-3 space-y-2" data-testid={`pack-q-${q.medicine_id}`}>
                    <p className="font-medium">{q.name} <span className="text-xs text-muted-foreground">({q.dosage_form}) &middot; {q.review_label}</span></p>
                    <p>{t("How many tablets (units) in a strip? How many strips in a box?")}</p>
                    <div className="grid grid-cols-2 gap-2">
                      <label className="block">{t("Units in a strip")}
                        <input type="number" min={1} className={cn(selectClass, "mt-1 w-full")} aria-label={`Units in a strip, ${q.name}`} value={v.u} onChange={(e) => set(q.medicine_id, { u: e.target.value, ok: false })} />
                      </label>
                      <label className="block">{t("Strips in a box")}
                        <input type="number" min={1} className={cn(selectClass, "mt-1 w-full")} aria-label={`Strips in a box, ${q.name}`} value={v.s} onChange={(e) => set(q.medicine_id, { s: e.target.value, ok: false })} />
                      </label>
                    </div>
                    {!p.valid && <p className="text-xs text-destructive">{t("Enter whole numbers from 1 to 100000.")}</p>}
                    {q.has_stock_movements && (
                      <div className="rounded-lg border border-warning/40 bg-warning/10 p-2 space-y-1" role="alert" data-testid={`pack-warning-${q.medicine_id}`}>
                        <p className="flex items-start gap-2 font-medium"><TriangleAlert className="h-4 w-4 mt-0.5 shrink-0 text-warning" />{t("This medicine already has stock.")}</p>
                        <p className="text-xs">
                          {t("Stock:")} <b>{q.stock_in_smallest_unit}</b> in the smallest unit. It reads &quot;{q.stock_display_now}&quot; now
                          {p.valid ? <> and would read &quot;<b data-testid={`pack-after-${q.medicine_id}`}>{stockDisplay(q.stock_in_smallest_unit, p.u, p.s)}</b>&quot; with your answer</> : null}. The quantity itself never changes.
                        </p>
                        {p.changed && (
                          <label className="flex items-center gap-2 text-xs">
                            <input type="checkbox" checked={v.ok} onChange={(e) => set(q.medicine_id, { ok: e.target.checked })} />{t("I understand the stock display will change")}
                          </label>
                        )}
                      </div>
                    )}
                  </div>
                );
              })}
            </div>
            <div className="flex justify-end gap-2">
              <Button variant="outline" onClick={onCancel}>{t("Cancel (nothing is saved)")}</Button>
              <Button disabled={!ready} onClick={next}>{checks.length > 0 ? "Continue" : "Confirm and save"}</Button>
            </div>
          </>
        ) : (
          <>
            <DialogHeader>
              <DialogTitle>{t("Check the count before saving")}</DialogTitle>
              <DialogDescription>{t("With the corrected pack size the line means this. Press Confirm if it is right, or go back to change the pack size.")}</DialogDescription>
            </DialogHeader>
            <div className="space-y-3 text-sm" data-testid="pack-check">
              {checks.map(({ q, items }) => (
                <div key={q.medicine_id} className="space-y-2">
                  <p className="font-medium">{q.name}</p>
                  {items.map((s, i) => (
                    <div
                      key={i}
                      role={s.veryDifferent ? "alert" : undefined}
                      data-testid={s.veryDifferent ? `pack-very-different-${q.medicine_id}` : `pack-summary-${q.medicine_id}`}
                      className={cn("rounded-lg border p-3 space-y-1", s.veryDifferent ? "border-warning bg-warning/15" : "border-border bg-muted/40")}
                    >
                      <p className="font-semibold" data-testid={`pack-summary-text-${q.medicine_id}`}>{s.text}</p>
                      <p className="text-xs text-muted-foreground">{s.before}</p>
                      {s.note && <p className="text-xs">{s.note}</p>}
                      {s.veryDifferent && (
                        <p className="flex items-start gap-2 font-semibold text-warning-foreground">
                          <TriangleAlert className="h-4 w-4 mt-0.5 shrink-0 text-warning" />{t("This is very different from before. Check the count.")}
                        </p>
                      )}
                    </div>
                  ))}
                </div>
              ))}
            </div>
            <div className="flex justify-end gap-2">
              <Button variant="outline" onClick={() => setStage("answer")}>{t("Back")}</Button>
              <Button onClick={() => onConfirm(answers())} data-testid="pack-final-confirm">{t("Confirm")}</Button>
            </div>
          </>
        )}
      </DialogContent>
    </Dialog>
  );
}
