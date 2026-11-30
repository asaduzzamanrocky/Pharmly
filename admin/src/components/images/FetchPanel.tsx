"use client";

import { useEffect, useState } from "react";
import { Loader2 } from "lucide-react";
import { toast } from "sonner";
import { Button } from "@/components/ui/button";
import { Input } from "@/components/ui/input";
import { api } from "@/lib/api";
import type { ImageBatch, ImageSettingsData } from "@/lib/images";
import { useLang } from "@/lib/i18n";
import { describeError } from "@/lib/useResource";

/** Admin: the licence allowlist, the contact for the fetch, and the "look for openly licensed pictures" buttons (dry run first). */
export default function FetchPanel({ onFetched }: { onFetched: () => void }) {
  const { t } = useLang();
  const [s, setS] = useState<ImageSettingsData | null>(null);
  const [contact, setContact] = useState("");
  const [note, setNote] = useState("");
  const [busy, setBusy] = useState<string | null>(null);
  const [last, setLast] = useState<ImageBatch | null>(null);

  useEffect(() => {
    api.get<{ settings: ImageSettingsData }>("/api/medicine-images/settings").then((r) => {
      setS(r.settings);
      setContact(r.settings.fetch_contact);
      setNote(r.settings.dailymed_note);
    }).catch((e) => toast.error(describeError(e).message));
  }, []);

  async function save(patch: Record<string, unknown>) {
    try {
      const r = await api.put<{ settings: ImageSettingsData }>("/api/medicine-images/settings", patch);
      setS(r.settings);
      toast.success(t("Saved"));
    } catch (e) {
      toast.error(describeError(e).message);
    }
  }

  async function fetchNow(apply: boolean) {
    setBusy(apply ? "apply" : "dry");
    try {
      const r = await api.post<{ batch: ImageBatch }>("/api/medicine-images/fetch", { apply });
      setLast(r.batch);
      if (apply) onFetched();
    } catch (e) {
      toast.error(describeError(e).message);
    } finally {
      setBusy(null);
    }
  }

  if (!s) return null;
  const c = (last?.counts ?? {}) as Record<string, number | string[]>;

  return (
    <section className="bg-card rounded-xl border border-border p-5 space-y-3" data-testid="fetch-panel">
      <h2 className="font-semibold">{t("Open-licence pictures")}</h2>
      <p className="text-sm text-muted-foreground">
        {t("Only the official Wikimedia Commons API is asked (DailyMed only with a legal clearance). Nothing is scraped. Public domain and CC0 are always allowed; what is kept waits here for approval.")}
      </p>
      <div className="flex flex-wrap gap-4 text-sm">
        <label className="flex items-center gap-2"><input type="checkbox" checked={s.allow_cc_by} onChange={(e) => save({ allow_cc_by: e.target.checked })} data-testid="allow-cc-by" />{t("Also allow CC BY (credit is shown)")}</label>
        <label className="flex items-center gap-2"><input type="checkbox" checked={s.allow_cc_by_sa} onChange={(e) => save({ allow_cc_by_sa: e.target.checked })} />{t("Also allow CC BY-SA (credit is shown)")}</label>
      </div>
      <details className="text-sm">
        <summary className="cursor-pointer">{t("DailyMed (US) pictures")}: {s.dailymed_cleared ? t("on (clearance recorded)") : t("off")}</summary>
        <div className="mt-2 space-y-2">
          <p className="text-xs text-muted-foreground">{t("DailyMed does not say its pictures are free to use: drug companies send them in. Leave this off unless a lawyer cleared it. They can only be illustrations of US products.")}</p>
          <Input value={note} onChange={(e) => setNote(e.target.value)} placeholder={t("Who cleared it, and when")} aria-label={t("Who cleared it, and when")} />
          <Button type="button" size="sm" variant="outline" onClick={() => save({ dailymed_cleared: !s.dailymed_cleared, dailymed_note: note })}>
            {s.dailymed_cleared ? t("Switch DailyMed off") : t("Record the clearance and switch on")}
          </Button>
        </div>
      </details>
      <div className="flex flex-wrap items-end gap-2">
        <label className="text-sm grow">
          <span className="font-medium">{t("Contact sent to Wikimedia (website or e-mail)")}</span>
          <Input value={contact} onChange={(e) => setContact(e.target.value)} placeholder="https://your-pharmacy.example/contact" data-testid="fetch-contact" />
        </label>
        <Button type="button" variant="outline" onClick={() => save({ fetch_contact: contact })}>{t("Save contact")}</Button>
      </div>
      {s.demo ? (
        <p className="text-sm text-muted-foreground">{t("Fetching is switched off in the demo.")}</p>
      ) : (
        <div className="flex flex-wrap gap-2">
          <Button type="button" variant="outline" disabled={busy !== null || !s.contact_set} onClick={() => fetchNow(false)} data-testid="fetch-dry">
            {busy === "dry" && <Loader2 className="h-4 w-4 mr-1 animate-spin" />}{t("Check what is available (dry run)")}
          </Button>
          <Button type="button" disabled={busy !== null || !s.contact_set} onClick={() => fetchNow(true)} data-testid="fetch-apply">
            {busy === "apply" && <Loader2 className="h-4 w-4 mr-1 animate-spin" />}{t("Fetch into the review queue")}
          </Button>
          <span className="text-xs text-muted-foreground self-center">{t("A few generics at a time; large runs: php artisan images:fetch-open.")}</span>
        </div>
      )}
      {last && (
        <p className="text-sm" data-testid="fetch-result">
          {t("Looked at")}: {Number(c.fetched ?? 0)} · {t("kept")}: {Number(c.kept ?? 0)} · {t("would keep")}: {Number(c.would_keep ?? 0)} · {t("refused")}: {Number(c.rejected ?? 0)} · {t("skipped")}: {Number(c.skipped ?? 0)}
          {" · "}<a className="underline text-accent" href={`/api/medicine-images/batches/${last.id}/report.csv`}>{t("Report (CSV)")}</a>
          {Array.isArray(c.notes) && c.notes.map((n) => <span key={n} className="block text-xs text-muted-foreground">{n}</span>)}
        </p>
      )}
    </section>
  );
}
