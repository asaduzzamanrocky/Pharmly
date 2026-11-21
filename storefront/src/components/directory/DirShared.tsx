"use client";

import Link from "next/link";
import { useEffect, useRef, useState } from "react";
import { useRouter } from "next/navigation";
import { useI18n } from "@/lib/i18n";
import { dirFetch, type DirRow } from "@/lib/directory";
import { taka } from "@/lib/i18n";

/** The strong disclaimer on every directory page. The text comes from the Admin settings; the built-in text is the fallback. */
export function DirDisclaimer({ text }: { text?: string }) {
  const { t } = useI18n();

  return (
    <p className="sf-directory__disclaimer border border-[var(--line)] bg-[var(--surface)] px-4 py-3 text-sm" role="note" data-testid="dir-disclaimer">
      {text || t("dir.disclaimer")}
    </p>
  );
}

/** Search as you type: suggestions after two letters, Enter or the button opens the full results. */
export function DirSearchBox({ initial = "" }: { initial?: string }) {
  const { t } = useI18n();
  const router = useRouter();
  const [q, setQ] = useState(initial);
  const [items, setItems] = useState<DirRow[]>([]);
  const [open, setOpen] = useState(false);
  const [active, setActive] = useState(-1);
  const box = useRef<HTMLFormElement>(null);

  useEffect(() => {
    const term = q.trim();
    if (term.length < 2) return;
    const ctl = new AbortController();
    const id = setTimeout(() => {
      dirFetch<DirRow[]>("suggest", { q: term }, ctl.signal).then((r) => {
        setItems(r ?? []);
        setOpen(true);
      });
    }, 200);
    return () => {
      clearTimeout(id);
      ctl.abort();
    };
  }, [q]);

  useEffect(() => {
    const away = (e: MouseEvent) => !box.current?.contains(e.target as Node) && setOpen(false);
    document.addEventListener("mousedown", away);
    return () => document.removeEventListener("mousedown", away);
  }, []);

  const show = open && q.trim().length >= 2 && items.length > 0;
  const go = () => router.push(`/directory/search?q=${encodeURIComponent(q.trim())}`);

  return (
    <form
      ref={box}
      role="search"
      className="relative flex gap-2"
      onSubmit={(e) => {
        e.preventDefault();
        if (active >= 0 && show) router.push(`/directory/medicine/${items[active].slug}`);
        else if (q.trim()) go();
      }}
    >
      <input
        value={q}
        onChange={(e) => {
          setQ(e.target.value);
          setActive(-1);
          if (e.target.value.trim().length < 2) setItems([]);
        }}
        onKeyDown={(e) => {
          if (e.key === "ArrowDown" && show) {
            e.preventDefault();
            setActive((a) => (a + 1) % items.length);
          } else if (e.key === "ArrowUp" && show) {
            e.preventDefault();
            setActive((a) => (a <= 0 ? items.length - 1 : a - 1));
          } else if (e.key === "Escape") setOpen(false);
        }}
        className="field flex-1 min-w-0 !min-h-12"
        placeholder={t("dir.search")}
        aria-label={t("dir.search")}
        role="combobox"
        aria-expanded={show}
        aria-controls="dir-suggest"
        aria-autocomplete="list"
        autoComplete="off"
        data-testid="dir-search"
      />
      <button type="submit" className="btn !min-h-12" data-testid="dir-search-go">{t("dir.searchGo")}</button>
      {show && (
        <ul id="dir-suggest" role="listbox" aria-label={t("dir.suggestions")} className="absolute left-0 right-0 top-full z-20 bg-white border border-[var(--line)] shadow-lg max-h-80 overflow-auto" data-testid="dir-suggestions">
          {items.map((m, i) => (
            <li key={m.id} role="option" aria-selected={i === active}>
              <Link href={`/directory/medicine/${m.slug}`} className={`block px-3 py-2 text-sm hover:bg-[var(--surface)] ${i === active ? "bg-[var(--surface)]" : ""}`}>
                <span className="font-semibold">{m.name}</span> <span className="text-[var(--ink-soft)]">{[m.strength, m.dosage_form].filter(Boolean).join(" · ")}</span>
                {m.generic && <span className="block text-xs text-[var(--ink-soft)]">{m.generic.name}</span>}
              </Link>
            </li>
          ))}
        </ul>
      )}
    </form>
  );
}

/** One medicine in a list: name, strength and form, generic, manufacturer, a stock word (never a quantity) and the catalogue price when an Admin allows it. */
export function DirRowItem({ m }: { m: DirRow }) {
  const { t } = useI18n();

  return (
    <li className="sf-directory__row card sf-card p-3 sm:p-4 flex flex-wrap items-start justify-between gap-3" data-testid="dir-row" data-reveal-item>
      <div className="min-w-0 space-y-0.5">
        <Link href={`/directory/medicine/${m.slug}`} className="font-semibold underline-offset-2 hover:underline" data-testid="dir-row-link">{m.name} {m.strength}</Link>
        <p className="text-sm text-[var(--ink-soft)]">{[m.dosage_form, m.manufacturer].filter(Boolean).join(" · ")}</p>
        {m.generic && (m.generic.slug ? <Link href={`/directory/generic/${m.generic.slug}`} className="text-sm underline">{m.generic.name}</Link> : <span className="text-sm">{m.generic.name}</span>)}
      </div>
      <div className="text-right space-y-1">
        {m.in_stock ? <span className="badge badge-ok">{t("dir.inStock")}</span> : <span className="badge badge-out">{t("dir.notInStock")}</span>}
        {m.price && <p className="text-sm" data-testid="dir-price">{taka(m.price.per_unit)} <span className="text-[var(--ink-soft)]">{t("dir.perUnit")}</span></p>}
      </div>
    </li>
  );
}

/** Previous / next as plain links, so the pages can be followed without scripts. */
export function DirPager({ base, query, page, last }: { base: string; query: Record<string, string>; page: number; last: number }) {
  const { t } = useI18n();
  if (last <= 1) return null;
  const href = (p: number) => {
    const q = new URLSearchParams({ ...query, ...(p > 1 ? { page: String(p) } : {}) });
    return `${base}${q.toString() ? `?${q}` : ""}`;
  };

  return (
    <nav className="flex items-center justify-center gap-3 pt-2" aria-label="Pagination" data-testid="dir-pager">
      {page > 1 ? <Link href={href(page - 1)} rel="prev" className="btn btn-outline btn-sm">{t("list.prev")}</Link> : <span className="btn btn-outline btn-sm opacity-50" aria-disabled="true">{t("list.prev")}</span>}
      <span className="text-sm text-[var(--ink-soft)]">{page} / {last}</span>
      {page < last ? <Link href={href(page + 1)} rel="next" className="btn btn-outline btn-sm">{t("list.next")}</Link> : <span className="btn btn-outline btn-sm opacity-50" aria-disabled="true">{t("list.next")}</span>}
    </nav>
  );
}
