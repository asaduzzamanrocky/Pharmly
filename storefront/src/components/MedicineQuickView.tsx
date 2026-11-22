"use client";

import Link from "next/link";
import { useEffect, useRef, useState } from "react";
import ContactButtons from "@/components/ContactButtons";
import { TabPanels, descriptionTabs, type Tab } from "@/components/ProductTabs";
import { api } from "@/lib/api";
import { dirFetch, type DirMedicine } from "@/lib/directory";
import { taka, useI18n } from "@/lib/i18n";
import type { MedicineDescription, Product } from "@/lib/types";
import { useShop } from "@/lib/useShop";

/** What the popup needs, whether the medicine comes from the shop or only from the catalogue (the Medicine directory). */
interface View {
  name: string;
  strength: string | null;
  form: string | null;
  generic: string | null;
  manufacturer: string | null;
  pack: string | null;
  inStock: boolean;
  price: string | null;
  rx: boolean;
  description: MedicineDescription | null;
  href: string;
  catalogueOnly: boolean;
}

export interface QuickItem {
  id: number;
  name: string;
  catalogue_only?: boolean;
  directory?: { id: number; slug: string } | null;
}

async function load(item: QuickItem): Promise<View | null> {
  if (item.catalogue_only && item.directory) {
    const m = await dirFetch<DirMedicine>(`medicines/${item.id}`);
    if (!m) return null;
    return {
      name: m.name, strength: m.strength, form: m.dosage_form, generic: m.generic?.name ?? null, manufacturer: m.facts.manufacturer, pack: m.facts.pack_details,
      inStock: false, price: null, rx: m.facts.requires_prescription, description: m.description, href: `/directory/medicine/${item.directory.slug}`, catalogueOnly: true,
    };
  }
  const p = await api.get<Product>(`products/${item.id}`).catch(() => null);
  if (!p) return null;
  return {
    name: p.name, strength: p.strength, form: p.dosage_form, generic: p.generic_name, manufacturer: p.facts?.manufacturer ?? p.brand, pack: p.facts?.pack_details ?? null,
    inStock: p.in_stock, price: p.in_stock && p.packs[0] ? p.packs[0].price : null, rx: p.requires_prescription, description: p.description ?? null, href: `/products/${p.id}`, catalogueOnly: false,
  };
}

/**
 * The popup a customer gets from the home search: the medicine's description, uses, dosage, warnings and overdose text, and its details (generic,
 * manufacturer, pack). No picture. The text comes ONLY from a pharmacist-reviewed description; without one the popup says so and offers Ask the
 * pharmacist (Call and WhatsApp). Prices are shown only for a medicine the shop has in stock.
 */
export default function MedicineQuickView({ item, onClose }: { item: QuickItem; onClose: () => void }) {
  const { t } = useI18n();
  const shop = useShop();
  const [view, setView] = useState<View | null | undefined>(undefined);
  const closeRef = useRef<HTMLButtonElement>(null);
  const panel = useRef<HTMLDivElement>(null);

  useEffect(() => {
    let alive = true;
    load(item).then((v) => alive && setView(v)).catch(() => alive && setView(null));
    return () => {
      alive = false;
    };
  }, [item]);

  useEffect(() => {
    const opener = document.activeElement as HTMLElement | null;
    document.body.style.overflow = "hidden";
    closeRef.current?.focus();
    return () => {
      document.body.style.overflow = "";
      opener?.focus?.();
    };
  }, []);

  const onKeyDown = (e: React.KeyboardEvent) => {
    if (e.key === "Escape") {
      e.stopPropagation();
      onClose();
    } else if (e.key === "Tab" && panel.current) {
      const f = [...panel.current.querySelectorAll<HTMLElement>('a[href], button:not([disabled]), input, select, [tabindex="0"]')].filter((x) => x.offsetParent !== null);
      if (!f.length) return;
      const first = f[0];
      const last = f[f.length - 1];
      if (e.shiftKey && document.activeElement === first) {
        e.preventDefault();
        last.focus();
      } else if (!e.shiftKey && document.activeElement === last) {
        e.preventDefault();
        first.focus();
      }
    }
  };

  const tabs: Tab[] = [];
  if (view) {
    for (const tab of descriptionTabs(view.description, t)) {
      // the popup uses plain words: Description (overview) and Uses (indications)
      const label = tab.id === "overview" ? t("qv.description") : tab.id === "indications" ? t("qv.uses") : tab.label;
      tabs.push({ ...tab, label });
    }
    tabs.push({
      id: "details",
      label: t("qv.details"),
      body: (
        <dl className="grid gap-2 text-sm sm:grid-cols-2" data-testid="qv-details">
          {view.generic && <div><dt className="caps text-xs">{t("dir.genericOf")}</dt><dd>{view.generic}</dd></div>}
          {view.strength && <div><dt className="caps text-xs">{t("qv.strength")}</dt><dd>{view.strength}</dd></div>}
          {view.form && <div><dt className="caps text-xs">{t("dir.form")}</dt><dd>{view.form}</dd></div>}
          {view.manufacturer && <div><dt className="caps text-xs">{t("dir.maker2")}</dt><dd>{view.manufacturer}</dd></div>}
          {view.pack && <div className="sm:col-span-2"><dt className="caps text-xs">{t("dir.pack")}</dt><dd>{view.pack}</dd></div>}
          {view.rx && <div className="sm:col-span-2"><dd className="font-medium">{t("dir.rx")}</dd></div>}
        </dl>
      ),
    });
  }
  const has = !!view?.description && tabs.length > 1;

  return (
    <div className="fixed inset-0 z-50 flex items-end sm:items-center justify-center bg-black/50 p-0 sm:p-4" onMouseDown={(e) => e.target === e.currentTarget && onClose()} data-testid="qv-backdrop">
      <div ref={panel} role="dialog" aria-modal="true" aria-label={item.name} onKeyDown={onKeyDown} className="bg-white w-full sm:max-w-2xl max-h-[92vh] overflow-y-auto shadow-xl" data-testid="quick-view">
        <div className="sticky top-0 z-10 flex items-start justify-between gap-3 bg-white border-b border-[var(--line)] px-5 py-4">
          <div className="min-w-0">
            <h2 className="text-xl font-bold leading-tight font-display" data-testid="qv-title">{view ? `${view.name} ${view.strength ?? ""}`.trim() : item.name}</h2>
            {view && <p className="text-sm text-[var(--ink-soft)]">{[view.form, view.generic].filter(Boolean).join(" · ")}</p>}
          </div>
          <button ref={closeRef} type="button" onClick={onClose} className="inline-flex h-11 w-11 shrink-0 items-center justify-center text-xl" aria-label={t("qv.close")} data-testid="qv-close">✕</button>
        </div>

        <div className="px-5 py-4 space-y-4">
          {view === undefined && <p className="text-[var(--ink-soft)]" role="status">{t("dir.loading")}</p>}
          {view === null && <p className="text-destructive" role="alert">{t("dir.error")}</p>}
          {view && (
            <>
              <div className="flex flex-wrap items-center gap-3" data-testid="qv-status">
                {view.inStock ? <span className="badge badge-ok">{t("dir.inStock")}</span> : view.catalogueOnly ? <span className="badge badge-store">{t("p.catalogue")}</span> : <span className="badge badge-out">{t("p.out")}</span>}
                {view.price && <span className="font-bold text-lg">{taka(view.price)}</span>}
              </div>

              {!has && (
                <div className="border border-[var(--line)] p-3 space-y-2" data-testid="qv-ask">
                  <p className="font-semibold">{t("mono.ask")}</p>
                  <p className="text-sm text-[var(--ink-soft)]">{t("mono.askText")}</p>
                  {shop && (shop.phone_tel || shop.whatsapp_link) && <ContactButtons shop={shop} tone="light" />}
                </div>
              )}

              <section aria-label={t("qv.info")} data-testid="qv-tabs" data-has-description={has ? "yes" : "no"}>
                <TabPanels label={view.name} tabs={tabs} />
              </section>
              <p className="text-xs text-[var(--ink-soft)]">{t("mono.note")}</p>

              <div className="flex flex-wrap gap-2 pt-1">
                <Link href={view.href} className="btn" data-testid="qv-open">{view.catalogueOnly ? t("qv.openDirectory") : t("qv.open")}</Link>
                <button type="button" className="btn btn-outline" onClick={onClose}>{t("qv.close")}</button>
              </div>
            </>
          )}
        </div>
      </div>
    </div>
  );
}

