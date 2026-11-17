"use client";

import { useState } from "react";
import { Loader2 } from "lucide-react";
import { toast } from "sonner";
import { Button } from "@/components/ui/button";
import { Dialog, DialogContent, DialogDescription, DialogFooter, DialogHeader, DialogTitle } from "@/components/ui/dialog";
import { Input } from "@/components/ui/input";
import { Label } from "@/components/ui/label";
import { api } from "@/lib/api";
import { breakdown, medicineLabel, type BatchRow } from "@/lib/stock";
import { describeError } from "@/lib/useResource";

/** Confirm writing off the stock left in an expired batch (an expiry_write_off movement). */
export default function WriteOffDialog({
  batch,
  onClose,
  onDone,
}: {
  batch: BatchRow | null;
  onClose: () => void;
  onDone: () => void;
}) {
  const [reason, setReason] = useState("");
  const [saving, setSaving] = useState(false);

  const submit = async () => {
    if (!batch) return;
    setSaving(true);
    try {
      await api.post(`/api/batches/${batch.id}/write-off`, { reason: reason.trim() || undefined });
      toast.success(`Written off batch ${batch.batch_no}`);
      setReason("");
      onDone();
      onClose();
    } catch (e) {
      toast.error(describeError(e).message);
    } finally {
      setSaving(false);
    }
  };

  return (
    <Dialog open={!!batch} onOpenChange={(open) => !open && !saving && onClose()}>
      <DialogContent>
        <DialogHeader>
          <DialogTitle>Write off expired stock</DialogTitle>
          <DialogDescription>
            This removes the remaining stock of the batch and records it as an expiry write-off. It cannot be undone.
          </DialogDescription>
        </DialogHeader>
        {batch && (
          <div className="rounded-lg bg-muted/40 p-3 text-sm space-y-0.5">
            <p className="font-semibold">{medicineLabel(batch.medicine)}</p>
            <p className="text-muted-foreground">
              Batch {batch.batch_no} &middot; expired {batch.expiry_date}
            </p>
            <p>
              Writing off <b>{breakdown(batch.qty_available, batch.medicine)}</b> ({batch.qty_available} in the smallest unit)
            </p>
          </div>
        )}
        <div>
          <Label htmlFor="writeoff-reason">Reason (optional)</Label>
          <Input id="writeoff-reason" value={reason} onChange={(e) => setReason(e.target.value)} placeholder="e.g. Disposed with pharmacy waste" maxLength={255} />
        </div>
        <DialogFooter>
          <Button variant="outline" onClick={onClose} disabled={saving}>
            Cancel
          </Button>
          <Button variant="destructive" onClick={submit} disabled={saving}>
            {saving && <Loader2 className="h-4 w-4 mr-2 animate-spin" />}
            Write off
          </Button>
        </DialogFooter>
      </DialogContent>
    </Dialog>
  );
}
