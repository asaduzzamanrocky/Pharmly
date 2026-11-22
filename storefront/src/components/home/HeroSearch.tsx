"use client";

import Link from "next/link";
import { useRouter } from "next/navigation";
import { useEffect, useId, useRef, useState } from "react";
import { api } from "@/lib/api";
import { useI18n } from "@/lib/i18n";
import type { Page, Product } from "@/lib/types";

/**
 * The big search box in the home hero. While you type it suggests medicines (the same search as the medicine list, typing mistakes forgiven): up to six
 * names with strength and form, reachable with the arrow keys. Enter goes to the list with the text. It is a combobox with a list of options.
 */
export default function HeroSearch() {
  const { t } = useI18n();
  const router = useRouter();
  const [q, setQ] = useState("");
  const [items, setItems] = useState<Product[]>([]);
  const [open, setOpen] = useState(false);
  const [active, setActive] = useState(-1);
  const listId = useId();
  const seq = useRef(0);

  useEffect(() => {
    const term = q.trim();
    const id = ++seq.current;
    const timer = setTimeout(() => {
      if (term.length < 2) {
        setItems([]);
        return;
      }
      api.get<Page<Product>>("products", { search: term, per_page: 6 }).then((r) => id === seq.current && (setItems(r.data), setActive(-1))).catch(() => id === seq.current && setItems([]));
    }, 220);
    return () => clearTimeout(timer);
  }, [q]);

  const go = (text: string) => router.push(text.trim() ? `/products?search=${encodeURIComponent(text.trim())}` : "/products");

  const onKey = (e: React.KeyboardEvent) => {
    if (e.key === "ArrowDown" && items.length) {
      e.preventDefault();
      setOpen(true);
      setActive((a) => (a + 1) % items.length);
    } else if (e.key === "ArrowUp" && items.length) {
      e.preventDefault();
      setActive((a) => (a <= 0 ? items.length - 1 : a - 1));
    } else if (e.key === "Escape") {
      setOpen(false);
    } else if (e.key === "Enter" && active >= 0 && items[active]) {
      e.preventDefault();
      router.push(items[active].catalogue_only && items[active].directory ? `/directory/medicine/${items[active].directory!.slug}` : `/products/${items[active].id}`);
    }
  };

  const show = open && items.length > 0;

  return (
    <form
      role="search"
      className="sf-hero__search mt-6 flex max-w-xl relative"
      onSubmit={(e) => {
        e.preventDefault();
        go(q);
      }}
    >
      <input
        value={q}
        onChange={(e) => {
          setQ(e.target.value);
          setOpen(true);
        }}
        onFocus={() => setOpen(true)}
        onBlur={() => setTimeout(() => setOpen(false), 150)}
        onKeyDown={onKey}
        className="field flex-1 min-w-0 !min-h-12"
        placeholder={t("search.placeholder")}
        aria-label={t("search.placeholder")}
        role="combobox"
        aria-expanded={show}
        aria-controls={listId}
        aria-autocomplete="list"
        aria-activedescendant={active >= 0 ? `${listId}-${active}` : undefined}
        autoComplete="off"
        data-testid="hero-search"
      />
      <button type="submit" className="btn !min-h-12">{t("hero.search")}</button>
      {show && (
        <ul id={listId} role="listbox" className="absolute left-0 right-0 top-full z-20 bg-white border border-[var(--line)] shadow-lg max-h-80 overflow-auto" data-testid="hero-suggestions">
          {items.map((p, i) => (
            <li key={p.id} id={`${listId}-${i}`} role="option" aria-selected={i === active}>
              <Link href={p.catalogue_only && p.directory ? `/directory/medicine/${p.directory.slug}` : `/products/${p.id}`} className={`block px-3 py-2 text-sm hover:bg-[var(--surface)] ${i === active ? "bg-[var(--surface)]" : ""}`}>
                <span className="font-semibold">{p.name}</span> <span className="text-[var(--ink-soft)]">{[p.strength, p.dosage_form].filter(Boolean).join(" · ")}</span>
                {p.generic_name && <span className="block text-xs text-[var(--ink-soft)]">{p.generic_name}</span>}
              </Link>
            </li>
          ))}
        </ul>
      )}
    </form>
  );
}
