"use client";

import { useRouter, useSearchParams } from "next/navigation";
import { useEffect, useState } from "react";
import { api, ApiError } from "@/lib/api";
import { useI18n } from "@/lib/i18n";
import type { Category, Page, Product } from "@/lib/types";
import Link from "next/link";
import ProductCard from "@/components/ProductCard";

/** Type a few letters, pick a brand or generic name from the list. The chosen id is kept in the address. */
function LookupFilter({ kind, label, value, onPick }: { kind: "brands" | "generics"; label: string; value: string; onPick: (id: string) => void }) {
  const [text, setText] = useState("");
  const [options, setOptions] = useState<{ id: number; name: string }[]>([]);
  const [picked, setPicked] = useState("");

  useEffect(() => {
    if (text.trim().length < 2) return;
    let current = true;
    const t0 = setTimeout(() => {
      api.get<{ id: number; name: string }[]>(kind, { q: text.trim() }).then((r) => current && setOptions(r)).catch(() => {});
    }, 250);
    return () => {
      current = false;
      clearTimeout(t0);
    };
  }, [text, kind]);

  return (
    <div className="sm:max-w-xs w-full">
      <input
        className="field"
        list={`lookup-${kind}`}
        placeholder={value && picked ? picked : label}
        aria-label={label}
        value={text}
        onChange={(e) => {
          const v = e.target.value;
          setText(v);
          const hit = options.find((o) => o.name === v);
          if (hit) {
            setPicked(hit.name);
            setText("");
            onPick(String(hit.id));
          } else if (v === "" && value) {
            onPick("");
          }
        }}
      />
      <datalist id={`lookup-${kind}`}>
        {options.map((o) => (
          <option key={o.id} value={o.name} />
        ))}
      </datalist>
    </div>
  );
}

export default function ProductList() {
  const { t } = useI18n();
  const router = useRouter();
  const params = useSearchParams();
  const search = params.get("search") ?? "";
  const category = params.get("category") ?? "";
  const rx = params.get("rx") ?? "";
  const brand = params.get("brand") ?? "";
  const generic = params.get("generic") ?? "";
  const stock = params.get("stock") ?? "";
  const pageNo = Math.min(Math.max(Number(params.get("page") ?? "1") || 1, 1), 100);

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
        .get<Page<Product>>("products", { search, category_id: category, brand_id: brand, generic_id: generic, stock, rx, page: pageNo })
        .then((d) => current && setData(d))
        .catch((e) => current && setError(e instanceof ApiError ? e.message : t("common.loadFailed")))
        .finally(() => current && setLoading(false));
    }, 0);
    return () => {
      current = false;
      clearTimeout(t0);
    };
  }, [search, category, rx, brand, generic, stock, pageNo, reloadKey]);

  const go = (next: Record<string, string>) => {
    const q = new URLSearchParams({ search, category, rx, brand, generic, stock, page: "1", ...next });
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
        <select className="field sm:max-w-xs" value={category} onChange={(e) => go({ category: e.target.value })} aria-label={t("filter.category")}>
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

      <div className="flex flex-col sm:flex-row gap-2">
        <LookupFilter kind="brands" label={t("list.brand")} value={brand} onPick={(id) => go({ brand: id })} />
        <LookupFilter kind="generics" label={t("list.generic")} value={generic} onPick={(id) => go({ generic: id })} />
        <select className="field sm:max-w-xs" value={stock} onChange={(e) => go({ stock: e.target.value })} aria-label={t("p.inStock")}>
          <option value="">{t("list.stockAll")}</option>
          <option value="in">{t("list.stockIn")}</option>
          <option value="out">{t("list.stockOut")}</option>
        </select>
        {(brand || generic || stock || category || rx || search) && (
          <button className="btn btn-outline" onClick={() => router.push("/products")}>{t("list.clear")}</button>
        )}
        {data && <span className="text-sm text-muted-foreground self-center">{data.total} {t("list.count")}</span>}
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

      {data?.limited && <p className="text-sm text-center rounded-lg bg-muted p-3" data-testid="page-limit">{t("list.limit")}</p>}

      {data && data.last_page > 1 && (
        <div className="flex items-center justify-center gap-3 pt-2">
          <button className="btn btn-outline" disabled={pageNo <= 1} onClick={() => go({ page: String(pageNo - 1) })}>{t("list.prev")}</button>
          <span className="text-sm text-muted-foreground">{data.current_page} / {Math.min(data.last_page, data.max_page ?? data.last_page)}</span>
          <button className="btn btn-outline" disabled={pageNo >= Math.min(data.last_page, data.max_page ?? data.last_page)} onClick={() => go({ page: String(pageNo + 1) })}>{t("list.next")}</button>
        </div>
      )}

      <p className="text-center text-sm pt-2">
        <Link href="/request" className="underline font-medium">{t("req.cantFind")}</Link>
      </p>
    </div>
  );
}
