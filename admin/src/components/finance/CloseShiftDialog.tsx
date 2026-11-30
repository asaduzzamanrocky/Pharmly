"use client";

import { useState } from "react";
import { Loader2 } from "lucide-react";
import { toast } from "sonner";
import { Button } from "@/components/ui/button";
import { Dialog, DialogContent, DialogDescription, DialogFooter, DialogHeader, DialogTitle } from "@/components/ui/dialog";
import { Input } from "@/components/ui/input";
import { Label } from "@/components/ui/label";
import { FieldError } from "@/components/ui/data-table-parts";
import { METHOD_LABEL } from "@/lib/pos";
import { closeShift, differenceTone, type Shift } from "@/lib/shifts";
import { describeError } from "@/lib/useResource";
import { formatCurrency } from "@/lib/utils";
import { useLang } from "@/lib/i18n";

/** Count the drawer and close the shift. Shows the difference before you confirm. */
export default function CloseShiftDialog({
  shift,
  onClose,
  onClosed,
}: {
  shift: Shift | null;
  onClose: () => void;
  onClosed: (closed: Shift) => void;
}) {
  const { t } = useLang();
  const [counted, setCounted] = useState("");
  const [notes, setNotes] = useState("");
  const [saving, setSaving] = useState(false);
  const [error, setError] = useState<string | undefined>();

  const expected = shift ? Number(shift.expected_cash) : 0;
  const hasCount = counted.trim() !== "" && Number(counted) >= 0;
  const diff = hasCount ? Math.round((Number(counted) - expected) * 100) / 100 : null;
  const tone = differenceTone(diff === null ? null : String(diff));

  const submit = async (e: React.FormEvent) => {
    e.preventDefault();
    if (!shift || !hasCount) return;
    setSaving(true);
    setError(undefined);
    try {
      const closed = await closeShift(shift.id, Number(counted), notes.trim());
      toast.success("Shift closed");
      setCounted("");
      setNotes("");
      onClosed(closed);
    } catch (err) {
      const { message, fields } = describeError(err);
      setError(fields.counted_cash ?? fields.shift ?? message);
    } finally {
      setSaving(false);
    }
  };

  return (
    <Dialog open={!!shift} onOpenChange={(open) => !open && !saving && onClose()}>
      <DialogContent className="max-w-md">
        <DialogHeader>
          <DialogTitle>Close shift</DialogTitle>
          <DialogDescription>Count the cash in the drawer and enter it below. Selling stops until a new shift is opened.</DialogDescription>
        </DialogHeader>
        {shift && (
          <form onSubmit={submit} className="space-y-4">
            <div className="rounded-xl bg-muted/40 p-3 text-sm space-y-1">
              <div className="flex justify-between"><span className="text-muted-foreground">{t("Opening cash")}</span><span>{formatCurrency(shift.opening_cash)}</span></div>
              <div className="flex justify-between"><span className="text-muted-foreground">+ Cash sales</span><span>{formatCurrency(shift.methods.cash.sales)}</span></div>
              <div className="flex justify-between"><span className="text-muted-foreground">- Cash refunds</span><span>{formatCurrency(shift.methods.cash.refunds)}</span></div>
              <div className="flex justify-between font-bold pt-1 border-t border-border"><span>Expected cash</span><span>{formatCurrency(shift.expected_cash)}</span></div>
            </div>

            <div className="grid grid-cols-3 gap-2 text-center text-xs">
              {(["card", "bkash", "nagad"] as const).map((m) => (
                <div key={m} className="rounded-lg border border-border p-2">
                  <p className="text-muted-foreground">{METHOD_LABEL[m]}</p>
                  <p className="font-semibold text-sm">{formatCurrency(shift.methods[m].net)}</p>
                </div>
              ))}
            </div>

            <div>
              <Label htmlFor="counted">Counted cash (৳) <span className="text-destructive">*</span></Label>
              <Input id="counted" type="number" step="0.01" min="0" value={counted} onChange={(e) => setCounted(e.target.value)} autoFocus required />
              <FieldError message={error} />
              {diff !== null && (
                <p className={`text-sm mt-1.5 font-medium ${tone.color}`}>
                  {tone.label}
                  {diff !== 0 && <>: {formatCurrency(Math.abs(diff))}</>}
                </p>
              )}
            </div>
            <div>
              <Label htmlFor="shift-notes">Notes (optional)</Label>
              <Input id="shift-notes" value={notes} onChange={(e) => setNotes(e.target.value)} maxLength={255} placeholder="e.g. Reason for a difference" />
            </div>

            <DialogFooter>
              <Button type="button" variant="outline" onClick={onClose} disabled={saving}>Cancel</Button>
              <Button type="submit" disabled={saving || !hasCount}>
                {saving && <Loader2 className="h-4 w-4 mr-2 animate-spin" />}
                Close shift
              </Button>
            </DialogFooter>
          </form>
        )}
      </DialogContent>
    </Dialog>
  );
}
