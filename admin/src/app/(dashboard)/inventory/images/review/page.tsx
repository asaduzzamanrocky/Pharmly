"use client";

import Link from "next/link";
import { useCallback, useEffect, useState } from "react";
import { toast } from "sonner";
import { Button } from "@/components/ui/button";
import { Input } from "@/components/ui/input";
import BatchList from "@/components/images/BatchList";
import FetchPanel from "@/components/images/FetchPanel";
import PlaceholderPanel from "@/components/images/PlaceholderPanel";
import ReviewCard from "@/components/images/ReviewCard";
import { useAuth } from "@/components/providers/AuthProvider";
import { api, type Paginated } from "@/lib/api";
import type { ReviewImage } from "@/lib/images";
import { useLang } from "@/lib/i18n";
import { describeError } from "@/lib/useResource";

type Page = Paginated<ReviewImage> & { status_counts: Record<string, number> };

/** The queue of pictures waiting for a decision. Nothing here is public until an Admin or a Pharmacist approves the match. */
export default function PictureReview() {
  const { t } = useLang();
  const { hasRole } = useAuth();
  const [status, setStatus] = useState<"pending" | "approved" | "rejected">("pending");
  const [confidence, setConfidence] = useState("");
  const [q, setQ] = useState("");
  const [page, setPage] = useState(1);
  const [data, setData] = useState<Page | null>(null);
  const [selected, setSelected] = useState<Set<number>>(new Set());
  const [batchKey, setBatchKey] = useState(0);

  const load = useCallback(() => {
    api.get<Page>("/api/medicine-images/review", { status, confidence: confidence || undefined, q: q || undefined, page })
      .then((r) => {
        setData(r);
        setSelected(new Set());
      })
      .catch((e) => toast.error(describeError(e).message));
  }, [status, confidence, q, page]);

  useEffect(() => {
    const id = setTimeout(load, q ? 300 : 0);
    return () => clearTimeout(id);
  }, [load, q]);

  if (!hasRole("Admin", "Manager", "Pharmacist")) return <p className="text-muted-foreground">{t("You do not have permission to see this page.")}</p>;

  async function bulkApprove() {
    try {
      const r = await api.post<{ approved: number[]; failed: Record<string, string> }>("/api/medicine-images/bulk-approve", { ids: [...selected] });
      toast.success(`${t("Approved")}: ${r.approved.length}`);
      Object.entries(r.failed).forEach(([id, why]) => toast.error(`#${id}: ${why}`));
      load();
    } catch (e) {
      toast.error(describeError(e).message);
    }
  }

  const high = data?.data.filter((i) => i.confidence === "high" && i.status === "pending") ?? [];

  return (
    <div className="max-w-6xl space-y-5">
      <div>
        <h1 className="text-2xl font-bold text-foreground">{t("Picture review")}</h1>
        <p className="text-sm text-muted-foreground">{t("Fetched and imported pictures are never public until an Admin or a Pharmacist confirms the match. When in doubt, reject.")}</p>
        <p className="text-sm mt-1">
          <Link href="/inventory/images" className="underline text-accent">{t("Medicine photos")}</Link>
          {hasRole("Admin") && <> · <Link href="/inventory/images/zip" className="underline text-accent">{t("Import images (ZIP)")}</Link></>}
        </p>
      </div>

      {hasRole("Admin") && <FetchPanel onFetched={() => { load(); setBatchKey((k) => k + 1); }} />}
      {hasRole("Admin") && <PlaceholderPanel />}

      <div className="flex flex-wrap items-center gap-2">
        {(["pending", "approved", "rejected"] as const).map((s) => (
          <Button key={s} type="button" size="sm" variant={status === s ? "default" : "outline"} onClick={() => { setStatus(s); setPage(1); }} data-testid={`tab-${s}`}>
            {t(s === "pending" ? "Waiting" : s === "approved" ? "Approved" : "Rejected")} ({data?.status_counts?.[s] ?? 0})
          </Button>
        ))}
        <select className="rounded-md border border-border bg-background px-2 py-1.5 text-sm" value={confidence} onChange={(e) => { setConfidence(e.target.value); setPage(1); }} aria-label={t("Match")}>
          <option value="">{t("Any match")}</option>
          <option value="high">high</option>
          <option value="medium">medium</option>
          <option value="manual">manual</option>
        </select>
        <Input value={q} onChange={(e) => { setQ(e.target.value); setPage(1); }} placeholder={t("Medicine or generic name")} aria-label={t("Medicine or generic name")} className="max-w-56" />
        {status === "pending" && hasRole("Admin", "Pharmacist") && high.length > 0 && (
          <>
            <Button type="button" size="sm" variant="ghost" onClick={() => setSelected(new Set(high.map((i) => i.id)))} data-testid="select-high">{t("Select all high matches on this page")}</Button>
            <Button type="button" size="sm" disabled={selected.size === 0} onClick={bulkApprove} data-testid="bulk-approve">{t("Approve selected")} ({selected.size})</Button>
          </>
        )}
      </div>

      <div className="space-y-3">
        {data?.data.map((img) => (
          <ReviewCard key={`${img.id}-${img.status}`} img={img} selected={selected.has(img.id)}
            onSelect={(on) => setSelected((s) => { const n = new Set(s); if (on) n.add(img.id); else n.delete(img.id); return n; })}
            onChanged={load} />
        ))}
        {data && data.data.length === 0 && <p className="text-muted-foreground text-sm" data-testid="queue-empty">{t("Nothing here.")}</p>}
      </div>

      {data && data.last_page > 1 && (
        <div className="flex items-center gap-2 text-sm">
          <Button type="button" size="sm" variant="outline" disabled={page <= 1} onClick={() => setPage(page - 1)}>{t("Previous")}</Button>
          <span>{data.current_page} / {data.last_page}</span>
          <Button type="button" size="sm" variant="outline" disabled={page >= data.last_page} onClick={() => setPage(page + 1)}>{t("Next")}</Button>
        </div>
      )}

      <BatchList refreshKey={batchKey} onChanged={load} />
    </div>
  );
}
