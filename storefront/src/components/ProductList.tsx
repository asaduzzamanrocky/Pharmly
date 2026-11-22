"use client";

import { useRouter, useSearchParams } from "next/navigation";
import { useEffect, useState } from "react";
import { api, ApiError } from "@/lib/api";
import { useI18n } from "@/lib/i18n";
import type { Category, Page, Product } from "@/lib/types";
import Link from "next/link";
import ProductCard from "@/components/ProductCard";
import PageHeader from "@/components/PageHeader";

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
    <div className="w-full">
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

const FORMS = ["Tablet", "Capsule", "Syrup", "Suspension", "Injection", "Cream", "Ointment", "Drops", "Inhaler", "Sachet"];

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
  const form = params.get("form") ?? "";
  const priceMin = params.get("price_min") ?? "";
  const priceMax = params.get("price_max") ?? "";
  const sort = params.get("sort") ?? "";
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
        .get<Page<Product>>("products", { search, category_id: category, brand_id: brand, generic_id: generic, stock, rx, form, price_min: priceMin, price_max: priceMax, sort, page: pageNo })
        .then((d) => current && setData(d))
        .catch((e) => current && setError(e instanceof ApiError ? e.message : t("common.loadFailed")))
        .finally(() => current && setLoading(false));
    }, 0);
    return () => {
      current = false;
      clearTimeout(t0);
    };
  }, [search, category, rx, brand, generic, stock, form, priceMin, priceMax, sort, pageNo, reloadKey]);

  const go = (next: Record<string, string>) => {
    const q = new URLSearchParams({ search, category, rx, brand, generic, stock, form, price_min: priceMin, price_max: priceMax, sort, page: "1", ...next });
    for (const [k, v] of [...q.entries()]) if (!v || (k === "page" && v === "1")) q.delete(k);
    router.push(`/products${q.toString() ? `?${q}` : ""}`);
  };

  // tell the motion code a new page of cards is on screen (it animates the grid on first load and on page change only)
  useEffect(() => {
    if (data && !loading) window.dispatchEvent(new Event("sf:content"));
  }, [data, loading]);

  const filters = (
    <div className="space-y-5" data-testid="filters">
      <div className="space-y-1.5">
        <p className="caps text-xs">{t("list.title")}</p>
        <input
          key={search}
          defaultValue={search}
          placeholder={t("search.placeholder")}
          aria-label={t("search.placeholder")}
          className="field"
          onKeyDown={(e) => e.key === "Enter" && go({ search: e.currentTarget.value.trim() })}
        />
      </div>
      <div className="space-y-1.5">
        <label htmlFor="flt-category" className="caps text-xs">{t("filter.category")}</label>
        <select id="flt-category" className="field" value={category} onChange={(e) => go({ category: e.target.value })}>
          <option value="">{t("list.all")}</option>
          {cats.map((c) => (
            <option key={c.id} value={c.id}>
              {c.name} ({c.product_count})
            </option>
          ))}
        </select>
      </div>
      <div className="space-y-1.5">
        <p className="caps text-xs">{t("list.brand")}</p>
        <LookupFilter kind="brands" label={t("list.brand")} value={brand} onPick={(id) => go({ brand: id })} />
      </div>
      <div className="space-y-1.5">
        <p className="caps text-xs">{t("list.generic")}</p>
        <LookupFilter kind="generics" label={t("list.generic")} value={generic} onPick={(id) => go({ generic: id })} />
      </div>
      <div className="space-y-1.5">
        <label htmlFor="flt-form" className="caps text-xs">{t("filter.form")}</label>
        <select id="flt-form" className="field" value={form} onChange={(e) => go({ form: e.target.value })}>
          <option value="">{t("list.all")}</option>
          {FORMS.map((f) => <option key={f} value={f}>{f}</option>)}
        </select>
      </div>
      <div className="grid grid-cols-2 gap-2">
        <div className="space-y-1.5">
          <label htmlFor="flt-pmin" className="caps text-xs">{t("filter.priceMin")}</label>
          <input id="flt-pmin" key={"min" + priceMin} type="number" min={0} inputMode="decimal" className="field" defaultValue={priceMin} onBlur={(e) => e.currentTarget.value !== priceMin && go({ price_min: e.currentTarget.value })} onKeyDown={(e) => e.key === "Enter" && go({ price_min: e.currentTarget.value })} />
        </div>
        <div className="space-y-1.5">
          <label htmlFor="flt-pmax" className="caps text-xs">{t("filter.priceMax")}</label>
          <input id="flt-pmax" key={"max" + priceMax} type="number" min={0} inputMode="decimal" className="field" defaultValue={priceMax} onBlur={(e) => e.currentTarget.value !== priceMax && go({ price_max: e.currentTarget.value })} onKeyDown={(e) => e.key === "Enter" && go({ price_max: e.currentTarget.value })} />
        </div>
      </div>
      <fieldset className="space-y-1.5">
        <legend className="caps text-xs mb-1.5">{t("p.inStock")}</legend>
        {([["", "list.stockAll"], ["in", "list.stockIn"], ["out", "list.stockOut"]] as const).map(([v, k]) => (
          <label key={v} className="flex items-center gap-2 text-sm">
            <input type="radio" name="stock" checked={stock === v} onChange={() => go({ stock: v })} />
            {t(k)}
          </label>
        ))}
      </fieldset>
      <label className="flex items-center gap-2 text-sm">
        <input type="checkbox" checked={rx === "only"} onChange={(e) => go({ rx: e.target.checked ? "only" : "" })} />
        {t("list.rxOnly")}
      </label>
      {(brand || generic || stock || category || rx || search || form || priceMin || priceMax || sort) && (
        <button className="btn btn-outline btn-sm" onClick={() => router.push("/products")}>{t("list.clear")}</button>
      )}
    </div>
  );

  return (
    <div>
      <PageHeader banner="capsules-blister" title={t("list.title")} home={t("nav.home")} crumbs={[{ label: t("list.title") }]} />
      <div className="grid gap-8 lg:grid-cols-[16rem_1fr]">
        {/* on a phone the filters fold away; on a desktop they are a sidebar */}
        <aside>
          <details className="lg:hidden card p-4" data-testid="filters-mobile">
            <summary className="caps text-sm cursor-pointer">{t("filter.category")} / {t("list.brand")} / {t("p.inStock")}</summary>
            <div className="pt-4">{filters}</div>
          </details>
          <div className="hidden lg:block">{filters}</div>
        </aside>

        <div className="space-y-4 min-w-0">
          <div className="flex items-center justify-between gap-3 flex-wrap">
            <p className="text-sm text-[var(--ink-soft)] min-h-5" data-testid="result-count">{data ? `${data.total} ${t("list.count")}` : ""}</p>
            <label className="flex items-center gap-2 text-sm">
              {t("sort.label")}
              <select className="field !w-auto" value={sort} onChange={(e) => go({ sort: e.target.value })} data-testid="sort">
                {(["", "price_asc", "price_desc", "newest"] as const).map((v) => <option key={v} value={v}>{t(v ? `sort.${v}` : "sort.relevance")}</option>)}
              </select>
            </label>
          </div>

          {error ? (
            <div className="card p-5 text-center space-y-2">
              <p className="text-destructive">{error}</p>
              <button className="btn" onClick={() => setReloadKey((k) => k + 1)}>{t("common.retry")}</button>
            </div>
          ) : loading && !data ? (
            // placeholders the size of real cards, so the page does not jump when the medicines arrive
            <div className="grid grid-cols-2 md:grid-cols-3 gap-3 sm:gap-4" aria-busy="true" aria-label={t("common.loading")}>
              {Array.from({ length: 6 }).map((_, i) => (
                <div key={i} className="card h-72 sm:h-80 bg-[var(--surface)]" aria-hidden="true" />
              ))}
            </div>
          ) : data && data.data.length === 0 ? (
            <p className="text-muted-foreground">{t("list.none")}</p>
          ) : (
            <div key={pageNo + search + category + brand + generic + stock + rx + form + priceMin + priceMax + sort} data-stagger className={`grid grid-cols-2 md:grid-cols-3 gap-3 sm:gap-4 ${loading ? "opacity-60" : ""}`}>
              {data?.data.map((p) => <ProductCard key={p.id} p={p} />)}
            </div>
          )}

          {data?.limited && <p className="text-sm text-center bg-muted p-3" data-testid="page-limit">{t("list.limit")}</p>}

          {data && data.last_page > 1 && (
            <nav className="flex items-center justify-center gap-3 pt-2" aria-label="Pagination">
              <button className="btn btn-outline btn-sm" disabled={pageNo <= 1} onClick={() => go({ page: String(pageNo - 1) })}>{t("list.prev")}</button>
              <span className="text-sm text-muted-foreground">{data.current_page} / {Math.min(data.last_page, data.max_page ?? data.last_page)}</span>
              <button className="btn btn-outline btn-sm" disabled={pageNo >= Math.min(data.last_page, data.max_page ?? data.last_page)} onClick={() => go({ page: String(pageNo + 1) })}>{t("list.next")}</button>
            </nav>
          )}

          <p className="text-center text-sm pt-2">
            <Link href="/request" className="underline font-medium">{t("req.cantFind")}</Link>
          </p>
        </div>
      </div>
    </div>
  );
}
