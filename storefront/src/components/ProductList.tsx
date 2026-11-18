"use client";

import { useRouter, useSearchParams } from "next/navigation";
import { useEffect, useState } from "react";
import { api, ApiError } from "@/lib/api";
import { useI18n } from "@/lib/i18n";
import type { Category, Page, Product } from "@/lib/types";
import ProductCard from "@/components/ProductCard";

export default function ProductList() {
  const { t } = useI18n();
  const router = useRouter();
  const params = useSearchParams();
  const search = params.get("search") ?? "";
  const category = params.get("category") ?? "";
  const rx = params.get("rx") ?? "";
  const pageNo = Number(params.get("page") ?? "1") || 1;

  const [data, setData] = useState<Page<Product> | null>(null);
  const [cats, setCats] = useState<Category[]>([]);
  const [error, setError] = useState<string | null>(null);
  const [loading, setLoading] = useState(true);
  const [reloadKey, setReloadKey] = useState(0);

  useEffect(() => {
    api.get<Category[]>("categories").then(setCats).catch(() => {});
  }, []);

  useEffect(() => {
    let current = true;
    const t0 = setTimeout(() => {
      setLoading(true);
      setError(null);
      api
        .get<Page<Product>>("products", { search, category_id: category, rx, page: pageNo })
        .then((d) => current && setData(d))
        .catch((e) => current && setError(e instanceof ApiError ? e.message : "Failed to load."))
        .finally(() => current && setLoading(false));
    }, 0);
    return () => {
      current = false;
      clearTimeout(t0);
    };
  }, [search, category, rx, pageNo, reloadKey]);

  const go = (next: Record<string, string>) => {
    const q = new URLSearchParams({ search, category, rx, page: "1", ...next });
    for (const [k, v] of [...q.entries()]) if (!v || (k === "page" && v === "1")) q.delete(k);
    router.push(`/products${q.toString() ? `?${q}` : ""}`);
  };

  return (
    <div className="space-y-4">
      <h1 className="text-2xl font-bold">{t("list.title")}</h1>

      <div className="flex flex-col sm:flex-row gap-2">
        <input
          key={search}
          defaultValue={search}
          placeholder={t("search.placeholder")}
          aria-label={t("search.placeholder")}
          className="field sm:max-w-sm"
          onKeyDown={(e) => e.key === "Enter" && go({ search: e.currentTarget.value.trim() })}
        />
        <select className="field sm:max-w-xs" value={category} onChange={(e) => go({ category: e.target.value })} aria-label="Category">
          <option value="">{t("list.all")}</option>
          {cats.map((c) => (
            <option key={c.id} value={c.id}>
              {c.name} ({c.product_count})
            </option>
          ))}
        </select>
        <label className="flex items-center gap-2 text-sm">
          <input type="checkbox" checked={rx === "only"} onChange={(e) => go({ rx: e.target.checked ? "only" : "" })} />
          {t("list.rxOnly")}
        </label>
      </div>

      {error ? (
        <div className="card p-5 text-center space-y-2">
          <p className="text-destructive">{error}</p>
          <button className="btn" onClick={() => setReloadKey((k) => k + 1)}>{t("common.retry")}</button>
        </div>
      ) : loading && !data ? (
        <p className="text-muted-foreground">{t("common.loading")}</p>
      ) : data && data.data.length === 0 ? (
        <p className="text-muted-foreground">{t("list.none")}</p>
      ) : (
        <div className={`grid grid-cols-2 sm:grid-cols-3 lg:grid-cols-4 gap-3 ${loading ? "opacity-60" : ""}`}>
          {data?.data.map((p) => <ProductCard key={p.id} p={p} />)}
        </div>
      )}

      {data && data.last_page > 1 && (
        <div className="flex items-center justify-center gap-3 pt-2">
          <button className="btn btn-outline" disabled={pageNo <= 1} onClick={() => go({ page: String(pageNo - 1) })}>{t("list.prev")}</button>
          <span className="text-sm text-muted-foreground">{data.current_page} / {data.last_page}</span>
          <button className="btn btn-outline" disabled={pageNo >= data.last_page} onClick={() => go({ page: String(pageNo + 1) })}>{t("list.next")}</button>
        </div>
      )}
    </div>
  );
}
