"use client";

import Link from "next/link";
import { useParams } from "next/navigation";
import { useEffect, useState } from "react";
import { CheckCircle2, Loader2, Save } from "lucide-react";
import { toast } from "sonner";
import { Button } from "@/components/ui/button";
import { Input } from "@/components/ui/input";
import { Label } from "@/components/ui/label";
import { FieldError } from "@/components/ui/data-table-parts";
import RichTextEditor from "@/components/ui/RichTextEditor";
import { useAuth } from "@/components/providers/AuthProvider";
import { api } from "@/lib/api";
import { useLang } from "@/lib/i18n";
import { describeError } from "@/lib/useResource";

interface PageData {
  slug: string;
  title_en: string;
  title_bn: string;
  description_en: string;
  description_bn: string;
  body_en: string;
  body_bn: string;
  status: "template" | "edited" | "reviewed";
  edited_by: string | null;
  reviewed_at: string | null;
  reviewed_by: string | null;
  review_blocker: string | null;
  tokens: string[];
}

export default function ContentPageEditor() {
  const { t } = useLang();
  const { hasRole } = useAuth();
  const { slug } = useParams<{ slug: string }>();
  const [page, setPage] = useState<PageData | null>(null);
  const [form, setForm] = useState({ title_en: "", title_bn: "", description_en: "", description_bn: "", body_en: "", body_bn: "" });
  const [busy, setBusy] = useState<"save" | "review" | null>(null);
  const [errors, setErrors] = useState<Record<string, string>>({});

  const load = (d: PageData) => {
    setPage(d);
    setForm({ title_en: d.title_en, title_bn: d.title_bn, description_en: d.description_en, description_bn: d.description_bn, body_en: d.body_en, body_bn: d.body_bn });
  };

  useEffect(() => {
    let alive = true;
    const id = setTimeout(() => {
      api.get<PageData>(`/api/content-pages/${slug}`).then((d) => alive && load(d)).catch((e) => toast.error(describeError(e).message));
    }, 0);
    return () => {
      alive = false;
      clearTimeout(id);
    };
  }, [slug]);

  if (!hasRole("Admin", "Manager")) return <p className="text-muted-foreground">{t("Only an Admin or a Manager can edit the content pages.")}</p>;
  if (!page) return <p className="text-muted-foreground">{t("Loading...")}</p>;

  const set = (k: keyof typeof form, v: string) => setForm((f) => ({ ...f, [k]: v }));

  async function save(e: React.FormEvent) {
    e.preventDefault();
    setBusy("save");
    setErrors({});
    try {
      load(await api.put<PageData>(`/api/content-pages/${slug}`, form));
      toast.success(t("Page saved"));
    } catch (err) {
      const d = describeError(err);
      setErrors(d.fields);
      toast.error(d.message);
    } finally {
      setBusy(null);
    }
  }

  async function review() {
    if (!window.confirm(t("Mark this page as reviewed? Do this only after the shop (and a lawyer, where it matters) has read the text."))) return;
    setBusy("review");
    try {
      load(await api.post<PageData>(`/api/content-pages/${slug}/review`, {}));
      toast.success(t("Marked as reviewed"));
    } catch (err) {
      toast.error(describeError(err).message);
    } finally {
      setBusy(null);
    }
  }

  const field = (k: keyof typeof form, label: string, testId?: string) => (
    <div className="space-y-1">
      <Label htmlFor={`pg-${k}`}>{t(label)}</Label>
      <Input id={`pg-${k}`} value={form[k]} data-testid={testId} onChange={(e) => set(k, e.target.value)} />
      <FieldError message={errors[k]} />
    </div>
  );

  return (
    <form onSubmit={save} className="max-w-4xl space-y-5">
      <div>
        <Link href="/settings/pages" className="text-xs underline text-accent">{t("All content pages")}</Link>
        <h1 className="text-2xl font-bold text-foreground">{page.title_en}</h1>
        <p className="text-sm text-muted-foreground" data-testid="page-status">
          {page.status === "template" && t("Template: not edited yet.")}
          {page.status === "edited" && `${t("Edited")}${page.edited_by ? ` ${t("by")} ${page.edited_by}` : ""}: ${t("waiting for an Admin's review.")}`}
          {page.status === "reviewed" && `${t("Reviewed")} ${t("by")} ${page.reviewed_by ?? "-"}.`}
        </p>
      </div>

      {page.review_blocker && page.status !== "reviewed" && <div className="rounded-lg border border-warning/40 bg-warning/10 px-4 py-3 text-sm">{t(page.review_blocker)}</div>}

      <section className="bg-card rounded-xl border border-border p-5 space-y-4">
        <h2 className="font-semibold text-lg">English</h2>
        {field("title_en", "Title (English)", "title-en")}
        {field("description_en", "Short description for search engines (English)")}
        <div className="space-y-1">
          <Label>{t("Text (English)")}</Label>
          <RichTextEditor label="Text (English)" value={form.body_en} onChange={(h) => set("body_en", h)} testId="body-en" />
          <FieldError message={errors.body_en} />
        </div>
      </section>

      <section className="bg-card rounded-xl border border-border p-5 space-y-4">
        <h2 className="font-semibold text-lg">বাংলা (Bangla)</h2>
        <p className="text-[11px] text-muted-foreground">{t("Leave the Bangla text empty to show the English text to visitors in Bangla.")}</p>
        {field("title_bn", "Title (Bangla)", "title-bn")}
        {field("description_bn", "Short description for search engines (Bangla)")}
        <div className="space-y-1">
          <Label>{t("Text (Bangla)")}</Label>
          <RichTextEditor label="Text (Bangla)" value={form.body_bn} onChange={(h) => set("body_bn", h)} testId="body-bn" />
          <FieldError message={errors.body_bn} />
        </div>
      </section>

      <p className="text-[11px] text-muted-foreground">
        {t("In the text you can use these, filled in automatically from Shop identity and the privacy settings:")} {page.tokens.map((x) => `{{${x}}}`).join("  ")}
      </p>

      <div className="flex flex-wrap gap-3">
        <Button type="submit" disabled={busy !== null}>
          {busy === "save" ? <Loader2 className="h-4 w-4 mr-2 animate-spin" /> : <Save className="h-4 w-4 mr-2" />}
          {t("Save")}
        </Button>
        {hasRole("Admin") && page.status !== "reviewed" && (
          <Button type="button" variant="outline" disabled={busy !== null || !!page.review_blocker} onClick={review} data-testid="review-button">
            {busy === "review" ? <Loader2 className="h-4 w-4 mr-2 animate-spin" /> : <CheckCircle2 className="h-4 w-4 mr-2" />}
            {t("Mark as reviewed (Admin)")}
          </Button>
        )}
      </div>
    </form>
  );
}
