"use client";

import Link from "next/link";
import { useParams } from "next/navigation";
import { useEffect, useState } from "react";
import { CheckCircle2, Loader2, Save } from "lucide-react";
import { toast } from "sonner";
import { Button } from "@/components/ui/button";
import { Label } from "@/components/ui/label";
import { Textarea } from "@/components/ui/textarea";
import RichTextEditor from "@/components/ui/RichTextEditor";
import { useAuth } from "@/components/providers/AuthProvider";
import { api } from "@/lib/api";
import { useLang } from "@/lib/i18n";
import { describeError } from "@/lib/useResource";

interface View {
  generic: { id: number; name: string };
  components: { id: number; name: string; status: string }[];
  status: "none" | "draft" | "reviewed";
  sections: Record<string, { en: string; bn: string }>;
  section_titles: Record<string, string>;
  source: string | null;
  source_url: string | null;
  retrieved_at: string | null;
  licence_note: string | null;
  notice: string | null;
  edited_by: string | null;
  edited_at: string | null;
  reviewed_by: string | null;
  reviewed_at: string | null;
  brands: { id: number; name: string; strength: string; dosage_form: string }[];
}

const when = (iso: string | null) => (iso ? new Date(iso).toLocaleString("en-GB", { timeZone: "Asia/Dhaka" }) : "-");

export default function MonographEditor() {
  const { t } = useLang();
  const { hasRole } = useAuth();
  const { genericId } = useParams<{ genericId: string }>();
  const canWrite = hasRole("Admin", "Pharmacist");
  const [v, setV] = useState<View | null>(null);
  const [form, setForm] = useState<Record<string, { en: string; bn: string }>>({});
  const [notice, setNotice] = useState("");
  const [busy, setBusy] = useState<"save" | "review" | null>(null);

  const apply = (d: View) => {
    setV(d);
    setForm(JSON.parse(JSON.stringify(d.sections)));
    setNotice(d.notice ?? "");
  };

  useEffect(() => {
    let alive = true;
    const id = setTimeout(() => {
      api.get<View>(`/api/monographs/generic/${genericId}`).then((d) => alive && apply(d)).catch((e) => toast.error(describeError(e).message));
    }, 0);
    return () => {
      alive = false;
      clearTimeout(id);
    };
  }, [genericId]);

  if (!hasRole("Admin", "Manager", "Pharmacist")) return <p className="text-muted-foreground">{t("You do not have access to this page.")}</p>;
  if (!v) return <p className="text-muted-foreground">{t("Loading...")}</p>;

  const dirty = JSON.stringify(form) !== JSON.stringify(v.sections) || notice !== (v.notice ?? "");

  async function save() {
    setBusy("save");
    try {
      apply(await api.put<View>(`/api/monographs/generic/${genericId}`, { sections: form, notice }));
      toast.success(t("Saved"));
    } catch (e) {
      toast.error(describeError(e).message);
    } finally {
      setBusy(null);
    }
  }

  async function review() {
    if (!window.confirm(t("Mark this text as reviewed? Customers will see it on the medicine pages of this generic. Do this only after a pharmacist has read it."))) return;
    setBusy("review");
    try {
      apply(await api.post<View>(`/api/monographs/generic/${genericId}/review`, {}));
      toast.success(t("Marked as reviewed"));
    } catch (e) {
      toast.error(describeError(e).message);
    } finally {
      setBusy(null);
    }
  }

  const set = (key: string, lang: "en" | "bn", html: string) => setForm((f) => ({ ...f, [key]: { ...f[key], [lang]: html } }));
  const label = v.status === "reviewed" ? t("Reviewed") : v.status === "draft" ? t("Draft") : t("No text yet");

  return (
    <div className="max-w-4xl space-y-5">
      <div>
        <Link href="/inventory/monographs" className="text-xs underline text-accent">{t("All medicine descriptions")}</Link>
        <h1 className="text-2xl font-bold text-foreground">{v.generic.name}</h1>
        <p className="text-sm text-muted-foreground" data-testid="mono-status">
          {label}
          {v.status === "reviewed" && ` · ${v.reviewed_by ?? "-"} · ${when(v.reviewed_at)}`}
          {v.status === "draft" && v.edited_at && ` · ${v.edited_by ?? t("imported")} · ${when(v.edited_at)}`}
        </p>
      </div>

      {v.source && (
        <div className="rounded-lg border border-border bg-muted/40 p-3 text-xs space-y-1" data-testid="mono-source">
          <p><b>{t("Source")}:</b> {v.source}{v.retrieved_at ? ` · ${when(v.retrieved_at)}` : ""} {v.source_url && <a href={v.source_url} target="_blank" rel="noopener noreferrer" className="underline text-accent">{t("open the source")}</a>}</p>
          {v.licence_note && <p>{v.licence_note}</p>}
        </div>
      )}
      {v.notice && <p className="rounded-lg border border-warning/40 bg-warning/10 p-3 text-sm" data-testid="mono-notice">{v.notice}</p>}

      {v.components.length > 0 && (
        <div className="rounded-lg border border-border p-3 text-sm space-y-1" data-testid="mono-components">
          <p className="font-semibold">{t("This is a combination. Its parts:")}</p>
          <ul className="list-disc pl-5">
            {v.components.map((c) => (
              <li key={c.id}><Link href={`/inventory/monographs/${c.id}`} className="underline">{c.name}</Link> ({c.status === "reviewed" ? t("Reviewed") : c.status === "draft" ? t("Draft") : t("No text")})</li>
            ))}
          </ul>
          <p className="text-xs text-muted-foreground">{t("If the combination has no reviewed text of its own, customers see the reviewed texts of the parts. Write a combined text below to replace them.")}</p>
        </div>
      )}

      {Object.entries(v.section_titles).map(([key, title]) => (
        <section key={key} className="bg-card rounded-xl border border-border p-4 space-y-3" data-testid={`section-${key}`}>
          <h2 className="font-semibold">{t(title)}</h2>
          <div className="grid lg:grid-cols-2 gap-4">
            <div className="space-y-1">
              <Label>{t(title)} (English)</Label>
              {canWrite ? <RichTextEditor label={`${title} (English)`} value={form[key]?.en ?? ""} onChange={(h) => set(key, "en", h)} testId={`${key}-en`} /> : <div className="content-page text-sm" dangerouslySetInnerHTML={{ __html: form[key]?.en ?? "" }} />}
            </div>
            <div className="space-y-1">
              <Label>{t(title)} (বাংলা)</Label>
              {canWrite ? <RichTextEditor label={`${title} (Bangla)`} value={form[key]?.bn ?? ""} onChange={(h) => set(key, "bn", h)} testId={`${key}-bn`} /> : <div className="content-page text-sm" dangerouslySetInnerHTML={{ __html: form[key]?.bn ?? "" }} />}
              {(form[key]?.en ?? "").replace(/<[^>]*>/g, "").trim() !== "" && (form[key]?.bn ?? "").replace(/<[^>]*>/g, "").trim() === "" && (
                <span className="text-[11px] text-warning">{t("Bangla missing: customers see the English text")}</span>
              )}
            </div>
          </div>
        </section>
      ))}

      {canWrite && (
        <div className="space-y-1">
          <Label htmlFor="mono-notice-field">{t("Notice shown with the text (optional)")}</Label>
          <Textarea id="mono-notice-field" rows={2} value={notice} onChange={(e) => setNotice(e.target.value)} />
        </div>
      )}

      <div className="rounded-lg border border-border p-3 text-xs text-muted-foreground">
        {t("Brands that use this text")}: {v.brands.length ? v.brands.map((b) => `${b.name} ${b.strength}`).join(", ") : "-"}
      </div>

      {canWrite ? (
        <div className="flex flex-wrap gap-3">
          <Button type="button" onClick={save} disabled={busy !== null || !dirty} data-testid="mono-save">
            {busy === "save" ? <Loader2 className="h-4 w-4 mr-2 animate-spin" /> : <Save className="h-4 w-4 mr-2" />}
            {t("Save")}
          </Button>
          {v.status !== "reviewed" && v.status !== "none" && (
            <Button type="button" variant="outline" onClick={review} disabled={busy !== null || dirty} data-testid="mono-review">
              {busy === "review" ? <Loader2 className="h-4 w-4 mr-2 animate-spin" /> : <CheckCircle2 className="h-4 w-4 mr-2" />}
              {t("Mark as reviewed")}
            </Button>
          )}
          <p className="text-xs text-muted-foreground self-center">{t("Any later edit sets the text back to draft.")}</p>
        </div>
      ) : (
        <p className="text-sm text-muted-foreground">{t("Only an Admin or a Pharmacist can edit or review these texts.")}</p>
      )}
    </div>
  );
}
