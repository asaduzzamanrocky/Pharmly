"use client";

import { useRouter } from "next/navigation";
import { useEffect, useState } from "react";
import { useI18n } from "@/lib/i18n";
import { dirFetch } from "@/lib/directory";

/** Type a few letters, pick a name. The chosen id goes into the address. */
function Lookup({ kind, label, shown, onPick }: { kind: "brands" | "generics"; label: string; shown: string; onPick: (id: string, name: string) => void }) {
  const [text, setText] = useState("");
  const [options, setOptions] = useState<{ id: number; name: string }[]>([]);

  useEffect(() => {
    if (text.trim().length < 2) return;
    const ctl = new AbortController();
    const id = setTimeout(() => {
      dirFetch<{ id: number; name: string }[]>(`lookup/${kind}`, { q: text.trim() }, ctl.signal).then((r) => setOptions(r ?? []));
    }, 250);
    return () => {
      clearTimeout(id);
      ctl.abort();
    };
  }, [text, kind]);

  return (
    <div>
      <input
        className="field"
        list={`dir-lookup-${kind}`}
        placeholder={shown || label}
        aria-label={label}
        value={text}
        onChange={(e) => {
          const v = e.target.value;
          setText(v);
          const hit = options.find((o) => o.name === v);
          if (hit) {
            setText("");
            onPick(String(hit.id), hit.name);
          }
        }}
      />
      <datalist id={`dir-lookup-${kind}`}>{options.map((o) => <option key={o.id} value={o.name} />)}</datalist>
    </div>
  );
}

/** Dosage form, generic and manufacturer filters for a directory list. They keep the current search and letter and reset the page. */
export default function DirFilters({ base, query, forms }: { base: string; query: Record<string, string>; forms: string[] }) {
  const { t } = useI18n();
  const router = useRouter();
  const [names, setNames] = useState<{ generic_id?: string; brand_id?: string }>({});

  const go = (patch: Record<string, string>) => {
    const q = new URLSearchParams({ ...query, ...patch });
    for (const [k, v] of [...q.entries()]) if (!v) q.delete(k);
    q.delete("page");
    router.push(`${base}${q.toString() ? `?${q}` : ""}`);
  };
  const active = ["form", "generic_id", "brand_id"].some((k) => query[k]);

  return (
    <div className="sf-directory__filters grid gap-3 sm:grid-cols-3" data-testid="dir-filters">
      <div className="space-y-1">
        <label htmlFor="dir-form" className="caps text-xs">{t("dir.form")}</label>
        <select id="dir-form" className="field" value={query.form ?? ""} onChange={(e) => go({ form: e.target.value })}>
          <option value="">{t("dir.any")}</option>
          {forms.map((f) => <option key={f} value={f}>{f}</option>)}
        </select>
      </div>
      <div className="space-y-1">
        <p className="caps text-xs">{t("dir.generic")}</p>
        <Lookup kind="generics" label={t("dir.generic")} shown={query.generic_id ? names.generic_id ?? `#${query.generic_id}` : ""} onPick={(id, name) => { setNames((n) => ({ ...n, generic_id: name })); go({ generic_id: id }); }} />
      </div>
      <div className="space-y-1">
        <p className="caps text-xs">{t("dir.maker")}</p>
        <Lookup kind="brands" label={t("dir.maker")} shown={query.brand_id ? names.brand_id ?? `#${query.brand_id}` : ""} onPick={(id, name) => { setNames((n) => ({ ...n, brand_id: name })); go({ brand_id: id }); }} />
      </div>
      {active && <button type="button" className="btn btn-outline btn-sm sm:col-span-3 justify-self-start" onClick={() => go({ form: "", generic_id: "", brand_id: "" })}>{t("dir.clear")}</button>}
    </div>
  );
}
