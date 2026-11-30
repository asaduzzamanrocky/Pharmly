"use client";

import { useState } from "react";
import { Loader2 } from "lucide-react";
import { toast } from "sonner";
import { Button } from "@/components/ui/button";
import { Dialog, DialogContent, DialogDescription, DialogHeader, DialogTitle } from "@/components/ui/dialog";
import { Pagination, TableState, selectClass, thClass } from "@/components/ui/data-table-parts";
import { useAuth } from "@/components/providers/AuthProvider";
import { api } from "@/lib/api";
import type { PrescriptionRow } from "@/lib/online";
import { describeError, usePaginated } from "@/lib/useResource";
import { cn, formatDhakaTime } from "@/lib/utils";
import { useLang } from "@/lib/i18n";

const COLORS = {
  pending: "bg-warning/10 text-warning border-warning/20",
  verified: "bg-success/10 text-success border-success/20",
  rejected: "bg-destructive/10 text-destructive border-destructive/20",
};

function ReviewDialog({
  rx,
  canVerify,
  onClose,
  onDone,
}: {
  rx: PrescriptionRow | null;
  canVerify: boolean;
  onClose: () => void;
  onDone: () => void;
}) {
  const [busy, setBusy] = useState(false);
  const [reason, setReason] = useState("");
  const [rejecting, setRejecting] = useState(false);

  const act = async (action: "verify" | "reject") => {
    if (!rx) return;
    setBusy(true);
    try {
      await api.post(`/api/prescriptions/${rx.id}/${action}`, action === "reject" ? { reason: reason.trim() } : undefined);
      toast.success(action === "verify" ? "Prescription verified" : "Prescription rejected");
      setReason("");
      setRejecting(false);
      onDone();
      onClose();
    } catch (e) {
      toast.error(describeError(e).message);
    } finally {
      setBusy(false);
    }
  };

  return (
    <Dialog open={!!rx} onOpenChange={(open) => !open && !busy && onClose()}>
      <DialogContent className="max-w-2xl max-h-[90vh] overflow-y-auto">
        <DialogHeader>
          <DialogTitle>Prescription #{rx?.id}</DialogTitle>
          <DialogDescription>Private health record. Every time you open the file it is logged.</DialogDescription>
        </DialogHeader>
        {rx && (
          <div className="space-y-3 text-sm">
            <p>
              <b>{rx.customer.name}</b> ({rx.customer.phone}) &middot; order {rx.order?.order_no ?? "-"}
              {rx.doctor_name ? ` · Dr. ${rx.doctor_name}` : ""}
              {rx.issued_date ? ` · issued ${rx.issued_date}` : ""}
            </p>
            {!canVerify ? (
              <p className="rounded-lg bg-muted/40 p-3 text-muted-foreground">Only a pharmacist or an Admin can open the prescription image: it is a private health record.</p>
            ) : rx.mime === "application/pdf" ? (
              <iframe title="Prescription" src={`/api/prescriptions/${rx.id}/file`} className="w-full h-[480px] rounded-lg border border-border" />
            ) : (
              // eslint-disable-next-line @next/next/no-img-element
              <img src={`/api/prescriptions/${rx.id}/file`} alt="Prescription" className="max-h-[480px] mx-auto rounded-lg border border-border" />
            )}
            {rx.agent_reading && (
              <div className="rounded-lg border border-border bg-muted/40 p-3 space-y-1">
                <p className="text-xs font-semibold text-muted-foreground">Suggested reading (a machine&apos;s guess: check the original yourself)</p>
                {rx.agent_reading.doctor && <p>Doctor: {rx.agent_reading.doctor}</p>}
                <ul className="list-disc list-inside">
                  {rx.agent_reading.medicines.map((m, i) => (
                    <li key={i}>{[m.written.text, m.written.strength].filter(Boolean).join(" ")}{m.written.instructions ? ` (${m.written.instructions})` : ""} &rarr; {m.matches.length ? m.matches.map((x) => x.name + (x.is_controlled ? " [controlled]" : "") + (x.in_stock ? "" : " [out of stock]")).join(" / ") : "no match"}</li>
                  ))}
                  {rx.agent_reading.unclear.map((u, i) => <li key={`u${i}`} className="text-destructive">Unclear: {u}</li>)}
                </ul>
              </div>
            )}
            {rx.status !== "pending" && (
              <p className="text-muted-foreground">
                {rx.status} by {rx.verified_by ?? "-"}
                {rx.reject_reason ? `: ${rx.reject_reason}` : ""}
              </p>
            )}
            {rx.status === "pending" && canVerify && (
              <div className="space-y-2">
                {rejecting && (
                  <input
                    className={cn(selectClass, "w-full")}
                    placeholder="Reason (the customer will see it)"
                    value={reason}
                    onChange={(e) => setReason(e.target.value)}
                  />
                )}
                <div className="flex gap-2 justify-end">
                  {rejecting ? (
                    <Button variant="destructive" disabled={busy || !reason.trim()} onClick={() => act("reject")}>
                      Reject
                    </Button>
                  ) : (
                    <Button variant="outline" disabled={busy} onClick={() => setRejecting(true)}>
                      Reject&hellip;
                    </Button>
                  )}
                  <Button disabled={busy} onClick={() => act("verify")}>
                    {busy && <Loader2 className="h-4 w-4 mr-2 animate-spin" />}Verify
                  </Button>
                </div>
              </div>
            )}
            {rx.status === "pending" && !canVerify && <p className="text-muted-foreground">Only a pharmacist (or Admin) can verify.</p>}
          </div>
        )}
      </DialogContent>
    </Dialog>
  );
}

export default function PrescriptionsPage() {
  const { t } = useLang();
  const { hasRole } = useAuth();
  const allowed = hasRole("Admin", "Pharmacist");
  const [status, setStatus] = useState("pending");
  const [open, setOpen] = useState<PrescriptionRow | null>(null);
  const list = usePaginated<PrescriptionRow>("/api/prescriptions", 10, { status });

  if (!allowed) return <p className="text-muted-foreground">Only an Admin or a Pharmacist can see prescriptions: they are private health records.</p>;

  return (
    <div className="space-y-6">
      <div>
        <h1 className="text-2xl font-bold text-foreground">{t("Prescriptions")}</h1>
        <p className="text-muted-foreground mt-1">Uploaded with online orders. A prescription order stays on hold until a pharmacist verifies it.</p>
      </div>
      <div className="flex gap-1.5">
        {["pending", "verified", "rejected", ""].map((s) => (
          <button
            key={s}
            onClick={() => {
              setStatus(s);
              list.setPage(1);
            }}
            className={cn(
              "px-3 py-1.5 rounded-lg text-xs font-medium border capitalize",
              status === s ? "bg-accent text-accent-foreground border-accent" : "border-border text-muted-foreground hover:bg-muted",
            )}
          >
            {s || "All"}
          </button>
        ))}
      </div>
      <div className="bg-card rounded-xl border border-border overflow-hidden">
        <div className="overflow-x-auto">
          <table className="w-full">
            <thead>
              <tr className="border-b border-border">
                <th className={cn(thClass, "text-left")}>Uploaded</th>
                <th className={cn(thClass, "text-left")}>Customer</th>
                <th className={cn(thClass, "text-left hidden md:table-cell")}>Order</th>
                <th className={cn(thClass, "text-left")}>Status</th>
              </tr>
            </thead>
            <tbody className="divide-y divide-border">
              <TableState
                colSpan={4}
                loading={list.loading}
                error={list.error}
                empty={list.items.length === 0}
                emptyText="No prescriptions here."
                onRetry={list.reload}
              />
              {!list.error &&
                list.items.map((p) => (
                  <tr key={p.id} className="hover:bg-muted/30 cursor-pointer" onClick={() => setOpen(p)}>
                    <td className="px-5 py-3.5 text-sm">{formatDhakaTime(p.uploaded_at)}</td>
                    <td className="px-5 py-3.5 text-sm">
                      {p.customer.name}
                      <p className="text-[11px] text-muted-foreground">{p.customer.phone}</p>
                    </td>
                    <td className="px-5 py-3.5 text-sm hidden md:table-cell font-mono">{p.order?.order_no ?? "-"}</td>
                    <td className="px-5 py-3.5 text-sm">
                      <span className={cn("inline-flex px-2 py-0.5 rounded-full text-xs font-medium border capitalize", COLORS[p.status])}>
                        {p.status}
                      </span>
                    </td>
                  </tr>
                ))}
            </tbody>
          </table>
        </div>
        <Pagination meta={list.meta} label="prescriptions" onPage={list.setPage} />
      </div>
      <ReviewDialog rx={open} canVerify={hasRole("Admin", "Pharmacist")} onClose={() => setOpen(null)} onDone={list.reload} />
    </div>
  );
}
