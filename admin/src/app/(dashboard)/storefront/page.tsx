"use client";

import Link from "next/link";
import { useCallback, useEffect, useState } from "react";
import { BookOpen, History, LayoutTemplate, Menu, Palette, ScrollText } from "lucide-react";
import { toast } from "sonner";
import { Button } from "@/components/ui/button";
import { useAuth } from "@/components/providers/AuthProvider";
import DraftBar from "@/components/storefront/DraftBar";
import { api } from "@/lib/api";
import { useLang } from "@/lib/i18n";
import { useStorefrontDraft, type VersionRow } from "@/lib/storefront";
import { describeError } from "@/lib/useResource";

export default function StorefrontOverview() {
  const { t } = useLang();
  const { hasRole } = useAuth();
  const { draft, reload } = useStorefrontDraft();
  const [versions, setVersions] = useState<VersionRow[]>([]);

  const loadVersions = useCallback(async () => {
    try {
      setVersions(await api.get<VersionRow[]>("/api/storefront/versions"));
    } catch (e) {
      toast.error(describeError(e).message);
    }
  }, []);
  useEffect(() => {
    const id = setTimeout(loadVersions, 0);
    return () => clearTimeout(id);
  }, [loadVersions]);

  if (!hasRole("Admin", "Manager")) return <p className="text-muted-foreground">{t("Only an Admin or a Manager can edit the storefront.")}</p>;

  async function restore(v: VersionRow) {
    if (!window.confirm(t("Copy this version into the draft? The live storefront does not change until you Publish."))) return;
    try {
      await api.post(`/api/storefront/versions/${v.id}/restore`, {});
      toast.success(t("Copied into the draft. Check it with Preview, then Publish."));
      await reload();
    } catch (e) {
      toast.error(describeError(e).message);
    }
  }

  const card = "bg-card rounded-xl border border-border p-5 hover:border-accent space-y-1 block";
  const when = (iso: string | null) => (iso ? new Date(iso).toLocaleString("en-GB", { timeZone: "Asia/Dhaka" }) : "-");

  return (
    <div className="max-w-4xl space-y-5">
      <div>
        <h1 className="text-2xl font-bold text-foreground">{t("Storefront")}</h1>
        <p className="text-sm text-muted-foreground">{t("Change what customers see on the online store. You edit a draft; customers see only what you Publish.")}</p>
      </div>
      <DraftBar draft={draft} reload={reload} />

      {draft?.live_is_sample && (
        <div className="rounded-lg border border-warning/40 bg-warning/10 px-4 py-3 text-sm" data-testid="sample-warning">
          {t("The live storefront still shows the sample starter content. Replace it with your own text and Publish before going live.")}
        </div>
      )}

      <div className="grid sm:grid-cols-2 gap-4">
        <Link href="/storefront/home" className={card} data-testid="card-home"><LayoutTemplate className="h-5 w-5 text-accent" /><p className="font-semibold">{t("Home page")}</p><p className="text-sm text-muted-foreground">{t("Banner, trust strip, medicine rows, request banner and more.")}</p></Link>
        <Link href="/storefront/menus" className={card} data-testid="card-menus"><Menu className="h-5 w-5 text-accent" /><p className="font-semibold">{t("Header and footer")}</p><p className="text-sm text-muted-foreground">{t("The links at the top and bottom of every page.")}</p></Link>
        <Link href="/settings/pages" className={card} data-testid="card-pages"><ScrollText className="h-5 w-5 text-accent" /><p className="font-semibold">{t("Content pages")}</p><p className="text-sm text-muted-foreground">{t("About, contact, delivery, returns, privacy, terms, prescription policy and FAQ.")}</p></Link>
        {hasRole("Admin") ? (
          <Link href="/storefront/theme" className={card} data-testid="card-theme"><Palette className="h-5 w-5 text-accent" /><p className="font-semibold">{t("Theme and sharing")}</p><p className="text-sm text-muted-foreground">{t("Colours, buttons, text size, search and sharing defaults. Admin only.")}</p></Link>
        ) : (
          <div className={`${card} opacity-60`}><Palette className="h-5 w-5" /><p className="font-semibold">{t("Theme and sharing")}</p><p className="text-sm text-muted-foreground">{t("Only an Admin can change this.")}</p></div>
        )}
        {hasRole("Admin") ? (
          <Link href="/storefront/directory" className={card} data-testid="card-directory"><BookOpen className="h-5 w-5 text-accent" /><p className="font-semibold">{t("Medicine directory")}</p><p className="text-sm text-muted-foreground">{t("A public, information-only A to Z list of the catalogue. Off until you turn it on. Admin only.")}</p></Link>
        ) : (
          <div className={`${card} opacity-60`}><BookOpen className="h-5 w-5" /><p className="font-semibold">{t("Medicine directory")}</p><p className="text-sm text-muted-foreground">{t("Only an Admin can change this.")}</p></div>
        )}
      </div>

      <section className="bg-card rounded-xl border border-border p-5 space-y-3">
        <h2 className="font-semibold text-lg flex items-center gap-2"><History className="h-5 w-5" />{t("Versions")}</h2>
        <ul className="divide-y divide-border" data-testid="versions">
          {versions.map((v) => (
            <li key={v.id} className="flex flex-wrap items-center justify-between gap-2 py-2 text-sm">
              <span>
                #{v.id} · {v.status === "published" ? <b>{t("Live now")}</b> : t("Earlier")}{v.is_sample ? ` · ${t("sample starter content")}` : ""} · {when(v.published_at)} {v.published_by ? `· ${v.published_by}` : ""}
              </span>
              {v.status === "archived" && <Button type="button" size="sm" variant="outline" onClick={() => restore(v)}>{t("Restore previous")}</Button>}
            </li>
          ))}
        </ul>
      </section>
    </div>
  );
}
