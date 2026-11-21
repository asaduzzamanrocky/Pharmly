"use client";

import Link from "next/link";
import { useState } from "react";
import { AlertTriangle, Eye, Loader2, Rocket, Undo2 } from "lucide-react";
import { toast } from "sonner";
import { Button } from "@/components/ui/button";
import { Dialog, DialogContent, DialogDescription, DialogFooter, DialogHeader, DialogTitle } from "@/components/ui/dialog";
import { useAuth } from "@/components/providers/AuthProvider";
import { api, ApiError } from "@/lib/api";
import { useLang } from "@/lib/i18n";
import type { Draft, Warning } from "@/lib/storefront";
import { describeError } from "@/lib/useResource";

const LINKS: [string, string][] = [
  ["/storefront", "Overview"],
  ["/storefront/home", "Home page"],
  ["/storefront/menus", "Header and footer"],
  ["/settings/pages", "Content pages"],
  ["/storefront/theme", "Theme and sharing"],
];

/**
 * On top of every storefront editor screen: where you are, whether the draft differs from what is live, and Preview / Publish / Discard.
 * Warnings (Bangla missing, alt text missing) are listed before publishing; only an Admin can publish anyway.
 */
export default function DraftBar({ draft, reload, dirty }: { draft: Draft | null; reload: () => Promise<void>; dirty?: boolean }) {
  const { t } = useLang();
  const { hasRole } = useAuth();
  const [busy, setBusy] = useState<"preview" | "publish" | "discard" | null>(null);
  const [warnings, setWarnings] = useState<Warning[] | null>(null);
  const [removed, setRemoved] = useState<number | null>(null);
  const [popup, setPopup] = useState<string | null>(null);   // address of the draft preview shown before every publish

  async function preview() {
    setBusy("preview");
    try {
      const r = await api.post<{ url: string }>("/api/storefront/preview", {});
      window.open(r.url, "_blank", "noopener");
    } catch (e) {
      toast.error(describeError(e).message);
    } finally {
      setBusy(null);
    }
  }

  /** Every publish starts with a preview popup of the draft; "Publish now" in it continues. */
  async function startPublish() {
    setBusy("preview");
    try {
      const r = await api.post<{ url: string }>("/api/storefront/preview", {});
      setPopup(r.url);
    } catch (e) {
      toast.error(describeError(e).message);
    } finally {
      setBusy(null);
    }
  }

  async function publish(confirm: boolean) {
    setBusy("publish");
    try {
      const r = await api.post<{ removed_medicines: number }>("/api/storefront/publish", { confirm_warnings: confirm });
      setWarnings(null);
      setRemoved(r.removed_medicines);
      toast.success(t("Published. The storefront shows it now."));
      await reload();
    } catch (e) {
      if (e instanceof ApiError && e.status === 422) {
        // the draft endpoint lists the same warnings the publish refused for
        const fresh = await api.get<Draft>("/api/storefront/draft").catch(() => null);
        if (fresh && fresh.warnings.length > 0) setWarnings(fresh.warnings);
        else toast.error(describeError(e).message);
      } else {
        toast.error(describeError(e).message);
      }
    } finally {
      setBusy(null);
    }
  }

  async function discard() {
    if (!window.confirm(t("Throw away the draft and start again from what is live?"))) return;
    setBusy("discard");
    try {
      await api.post("/api/storefront/draft/discard", {});
      toast.success(t("Draft discarded"));
      await reload();
      window.location.reload();
    } catch (e) {
      toast.error(describeError(e).message);
    } finally {
      setBusy(null);
    }
  }

  const isAdmin = hasRole("Admin");
  const status = !draft ? "" : draft.live_is_sample ? t("The live storefront still shows the sample starter content. Edit it and publish.") : draft.has_changes ? t("The draft has changes that are not live yet.") : t("The draft is the same as what is live.");

  return (
    <div className="space-y-3" data-testid="draft-bar">
      <nav className="flex flex-wrap gap-2 text-sm">
        {LINKS.filter(([href]) => href !== "/storefront/theme" || hasRole("Admin")).map(([href, label]) => (
          <Link key={href} href={href} className="rounded-full border border-border px-3 py-1 hover:bg-muted">{t(label)}</Link>
        ))}
      </nav>
      <div className="flex flex-wrap items-center justify-between gap-3 rounded-lg border border-border bg-card px-4 py-3">
        <p className="text-sm" data-testid="draft-status">
          {status} {dirty && <b className="text-warning">{t("You have unsaved edits on this screen.")}</b>}
        </p>
        <div className="flex flex-wrap gap-2">
          <Button type="button" variant="outline" size="sm" disabled={busy !== null || !draft} onClick={preview} data-testid="preview-button">
            {busy === "preview" ? <Loader2 className="h-4 w-4 mr-1 animate-spin" /> : <Eye className="h-4 w-4 mr-1" />}
            {t("Preview")}
          </Button>
          <Button type="button" variant="outline" size="sm" disabled={busy !== null || !draft} onClick={discard}>
            <Undo2 className="h-4 w-4 mr-1" />
            {t("Discard draft")}
          </Button>
          <Button type="button" size="sm" disabled={busy !== null || !draft || !!dirty} onClick={startPublish} data-testid="publish-button">
            {busy === "publish" ? <Loader2 className="h-4 w-4 mr-1 animate-spin" /> : <Rocket className="h-4 w-4 mr-1" />}
            {t("Publish")}
          </Button>
        </div>
      </div>
      {removed !== null && removed > 0 && <p className="text-sm rounded-lg border border-warning/40 bg-warning/10 px-4 py-2" data-testid="removed-medicines">{t("{n} medicines were taken out of the rows because they are not allowed on the storefront.", { n: removed })}</p>}

      <Dialog open={popup !== null} onOpenChange={(o) => !o && setPopup(null)}>
        <DialogContent className="max-w-5xl w-[95vw]" data-testid="publish-preview">
          <DialogHeader>
            <DialogTitle>{t("Preview before publishing")}</DialogTitle>
            <DialogDescription>{t("This is the draft as customers will see it. Nothing is public until you press Publish now.")}</DialogDescription>
          </DialogHeader>
          {popup && <iframe src={popup} title={t("Preview before publishing")} className="w-full h-[60vh] border border-border" data-testid="publish-preview-frame" />}
          <DialogFooter>
            <Button type="button" variant="outline" onClick={() => setPopup(null)}>{t("Cancel")}</Button>
            <Button type="button" disabled={busy !== null} onClick={() => { setPopup(null); publish(false); }} data-testid="publish-now">{t("Publish now")}</Button>
          </DialogFooter>
        </DialogContent>
      </Dialog>

      <Dialog open={warnings !== null} onOpenChange={(o) => !o && setWarnings(null)}>
        <DialogContent className="max-w-lg" data-testid="warnings-dialog">
          <DialogHeader>
            <DialogTitle className="flex items-center gap-2"><AlertTriangle className="h-5 w-5 text-warning" />{t("Look at these before publishing")}</DialogTitle>
            <DialogDescription>{isAdmin ? t("As an Admin you can publish anyway. The storefront shows English where Bangla is missing.") : t("Ask an Admin to publish, or fix these first.")}</DialogDescription>
          </DialogHeader>
          <ul className="max-h-64 overflow-auto space-y-2 text-sm">
            {(warnings ?? []).map((w, i) => (
              <li key={i} className="rounded-md bg-muted/60 px-3 py-2"><b>{w.where}</b>: {w.message}</li>
            ))}
          </ul>
          <DialogFooter>
            <Button type="button" variant="outline" onClick={() => setWarnings(null)}>{t("Go back and fix")}</Button>
            {isAdmin && <Button type="button" disabled={busy !== null} onClick={() => publish(true)} data-testid="publish-anyway">{t("Publish anyway")}</Button>}
          </DialogFooter>
        </DialogContent>
      </Dialog>
    </div>
  );
}
