"use client";

import Link from "next/link";
import { useEffect, useState } from "react";
import { toast } from "sonner";
import { useAuth } from "@/components/providers/AuthProvider";
import { api } from "@/lib/api";
import { useLang } from "@/lib/i18n";
import { describeError } from "@/lib/useResource";

interface Row {
  slug: string;
  title_en: string;
  status: "template" | "edited" | "reviewed";
  edited_at: string | null;
  edited_by: string | null;
  reviewed_at: string | null;
  reviewed_by: string | null;
}

const BADGE: Record<Row["status"], string> = {
  template: "bg-warning/15 text-warning",
  edited: "bg-info/15 text-info",
  reviewed: "bg-success/15 text-success",
};

export default function ContentPagesList() {
  const { t } = useLang();
  const { hasRole } = useAuth();
  const [rows, setRows] = useState<Row[] | null>(null);

  useEffect(() => {
    let alive = true;
    const id = setTimeout(() => {
      api.get<Row[]>("/api/content-pages").then((d) => alive && setRows(d)).catch((e) => toast.error(describeError(e).message));
    }, 0);
    return () => {
      alive = false;
      clearTimeout(id);
    };
  }, []);

  if (!hasRole("Admin", "Manager")) return <p className="text-muted-foreground">{t("Only an Admin or a Manager can edit the content pages.")}</p>;

  const label = (s: Row["status"]) => (s === "template" ? t("Template: not edited yet") : s === "edited" ? t("Edited: waiting for an Admin's review") : t("Reviewed"));

  return (
    <div className="space-y-4 max-w-4xl">
      <div>
        <h1 className="text-2xl font-bold text-foreground">{t("Content pages")}</h1>
        <p className="text-sm text-muted-foreground">
          {t("About, contact, delivery, returns, privacy, terms, prescription policy and FAQ. They start as templates that must be edited and then marked as reviewed by an Admin (with a lawyer where it matters) before going live.")}
        </p>
      </div>
      <div className="bg-card rounded-xl border border-border divide-y divide-border">
        {rows?.map((r) => (
          <Link key={r.slug} href={`/settings/pages/${r.slug}`} className="flex flex-wrap items-center justify-between gap-2 px-4 py-3 hover:bg-muted/40" data-testid={`page-row-${r.slug}`}>
            <div>
              <p className="font-medium text-foreground">{r.title_en}</p>
              <p className="text-xs text-muted-foreground">/{r.slug}</p>
            </div>
            <div className="text-right">
              <span className={`inline-block rounded-full px-2.5 py-0.5 text-xs font-semibold ${BADGE[r.status]}`}>{label(r.status)}</span>
              {r.status === "reviewed" && r.reviewed_by && <p className="text-[11px] text-muted-foreground mt-1">{t("by")} {r.reviewed_by}</p>}
            </div>
          </Link>
        ))}
        {rows === null && <p className="px-4 py-6 text-muted-foreground">{t("Loading...")}</p>}
      </div>
    </div>
  );
}
