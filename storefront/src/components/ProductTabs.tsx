"use client";

import Link from "next/link";
import { useId, useRef, useState } from "react";
import { taka, useI18n, type Key } from "@/lib/i18n";
import { useShop } from "@/lib/useShop";
import ContactButtons from "@/components/ContactButtons";
import type { DescSection, MedicineDescription, Product } from "@/lib/types";

export type Tab = { id: string; label: string; body: React.ReactNode };

/** The tabs of a REVIEWED description (overview, indications, dosage ... storage). Shared by the shop page and the Medicine directory pages. */
export function descriptionTabs(d: MedicineDescription | null | undefined, t: (k: Key) => string): Tab[] {
  const list: Tab[] = [];
  if (!d) return list;
  const sectionHtml = (s: DescSection) => <div className="content-page" dangerouslySetInnerHTML={{ __html: s.html }} />;
  const own = new Map(d.sections.map((s) => [s.key, s] as const));
  for (const key of ["overview", "indications", "dosage", "contraindications", "warnings", "side_effects", "interactions", "pregnancy", "overdose"]) {
    const parts: React.ReactNode[] = [];
    const s = own.get(key);
    if (s) parts.push(<div key="own">{sectionHtml(s)}</div>);
    for (const c of d.components) {
      const cs = c.sections.find((x) => x.key === key);
      if (cs) parts.push(<div key={c.generic}><h3 className="font-semibold mt-3">{c.generic}</h3>{sectionHtml(cs)}</div>);
    }
    if (key === "overview" && d.short_description) parts.unshift(<p key="short" className="font-medium">{d.short_description}</p>);
    if (parts.length) list.push({ id: key, label: t(`mono.${key}` as Key), body: <>{parts}</> });
  }
  const storageParts: React.ReactNode[] = [];
  if (d.storage_note) storageParts.push(<p key="note">{d.storage_note}</p>);
  const storage = own.get("storage");
  if (storage) storageParts.push(<div key="own">{sectionHtml(storage)}</div>);
  for (const c of d.components) {
    const cs = c.sections.find((x) => x.key === "storage");
    if (cs) storageParts.push(<div key={c.generic}><h3 className="font-semibold mt-3">{c.generic}</h3>{sectionHtml(cs)}</div>);
  }
  if (storageParts.length) list.push({ id: "storage", label: t("mono.storage"), body: <>{storageParts}</> });

  return list;
}

/** An accessible tab list with its panels (arrow keys, Home, End). */
export function TabPanels({ label, tabs: list }: { label: string; tabs: Tab[] }) {
  const uid = useId();
  const tabs = useRef<(HTMLButtonElement | null)[]>([]);
  const [active, setActive] = useState(0);

  const onKey = (e: React.KeyboardEvent) => {
    if (!["ArrowRight", "ArrowLeft", "Home", "End"].includes(e.key)) return;
    e.preventDefault();
    const next = e.key === "Home" ? 0 : e.key === "End" ? list.length - 1 : (active + (e.key === "ArrowRight" ? 1 : -1) + list.length) % list.length;
    setActive(next);
    tabs.current[next]?.focus();
  };

  return (
    <>
      <div role="tablist" aria-label={label} className="flex flex-wrap gap-x-5 gap-y-1 border-b border-[var(--line)]" onKeyDown={onKey}>
        {list.map((tab, i) => (
          <button
            type="button"
            key={tab.id}
            ref={(el) => {
              tabs.current[i] = el;
            }}
            role="tab"
            id={`${uid}-t-${tab.id}`}
            aria-selected={active === i}
            aria-controls={`${uid}-p-${tab.id}`}
            tabIndex={active === i ? 0 : -1}
            onClick={() => setActive(i)}
            className={`caps text-xs pb-2 -mb-px border-b-2 min-h-11 ${active === i ? "border-[var(--brand)] text-[var(--brand)]" : "border-transparent hover:text-[var(--brand)]"}`}
            data-testid={`tab-${tab.id}`}
          >
            {tab.label}
          </button>
        ))}
      </div>
      {list.map((tab, i) => (
        <div key={tab.id} role="tabpanel" id={`${uid}-p-${tab.id}`} aria-labelledby={`${uid}-t-${tab.id}`} hidden={active !== i} data-testid={`panel-${tab.id}`}>
          {tab.body}
        </div>
      ))}
    </>
  );
}

/**
 * The medicine page in the style of a drug reference. The description sections (overview, indications, dosage ...) appear only when a pharmacist
 * reviewed the generic text; the catalogue facts (pack and price, manufacturer, other brands) are always there. Without a reviewed text the page
 * says "Ask the pharmacist" with the Call and WhatsApp buttons.
 */
export default function ProductTabs({ p }: { p: Product }) {
  const { t, n } = useI18n();
  const shop = useShop();
  const d = p.description ?? null;

  const list: Tab[] = descriptionTabs(d, t);

  // facts from the catalogue: always shown
  list.push({
    id: "pack",
    label: t("mono.pack"),
    body: (
      <div className="space-y-2">
        {p.facts?.pack_details && <p>{p.facts.pack_details}</p>}
        <ul className="space-y-1">
          {p.packs.map((x) => (
            <li key={x.unit}>{t(`unit.${x.unit}` as Key)}{x.size > 1 ? ` (${n(x.size)})` : ""}: <b>{taka(x.price)}</b></li>
          ))}
          {p.packs.length === 0 && <li className="text-muted-foreground">-</li>}
        </ul>
      </div>
    ),
  });
  list.push({
    id: "manufacturer",
    label: t("mono.manufacturer"),
    body: (
      <ul className="space-y-1">
        <li>{p.facts?.manufacturer ?? p.brand ?? "-"}</li>
        {p.generic_name && <li className="text-muted-foreground">{t("mono.genericOf")}: {p.generic_name}</li>}
        <li className="text-muted-foreground">{[p.strength, p.dosage_form].filter(Boolean).join(" · ")}</li>
      </ul>
    ),
  });
  list.push({
    id: "brands",
    label: t("mono.brands"),
    body:
      (p.other_brands ?? []).length === 0 ? (
        <p className="text-muted-foreground">{t("mono.noBrands")}</p>
      ) : (
        <ul className="divide-y divide-border" data-testid="other-brands">
          {(p.other_brands ?? []).map((o) => (
            <li key={o.id} className="py-2 flex flex-wrap justify-between gap-2">
              <Link href={`/products/${o.id}`} className="font-medium underline">{o.name} {o.strength}</Link>
              <span className="text-sm text-muted-foreground">
                {[o.dosage_form, o.brand].filter(Boolean).join(" · ")} · {o.packs.map((x) => `${t(`unit.${x.unit}` as Key)} ${taka(x.price)}`).join(", ")}
              </span>
            </li>
          ))}
        </ul>
      ),
  });

  return (
    <section className="space-y-4" data-testid="product-tabs" data-has-description={d ? "yes" : "no"}>
      {!d && (
        <div className="border border-border p-4 space-y-2" data-testid="ask-pharmacist">
          <p className="font-semibold">{t("mono.ask")}</p>
          <p className="text-sm text-muted-foreground">{t("mono.askText")}</p>
          {shop && (shop.phone_tel || shop.whatsapp_link) && <ContactButtons shop={shop} tone="light" />}
        </div>
      )}
      <TabPanels label={p.name} tabs={list} />
      <p className="text-xs text-muted-foreground" data-testid="mono-note">{t("mono.note")}</p>
      {d?.notice && <p className="text-[11px] text-muted-foreground">{d.notice}</p>}
    </section>
  );
}
