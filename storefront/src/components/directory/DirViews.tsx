"use client";

import Link from "next/link";
import PageHeader from "@/components/PageHeader";
import Picture from "@/components/Picture";
import ContactButtons from "@/components/ContactButtons";
import RequestMedicine from "@/components/RequestMedicine";
import { TabPanels, descriptionTabs, type Tab } from "@/components/ProductTabs";
import DirFilters from "@/components/directory/DirFilters";
import { DirDisclaimer, DirPager, DirRowItem, DirSearchBox } from "@/components/directory/DirShared";
import { LETTERS, letterPath, type DirConfig, type DirGeneric, type DirHome, type DirMedicine, type DirPage } from "@/lib/directory";
import { useI18n } from "@/lib/i18n";
import { useShop } from "@/lib/useShop";

/** Every directory page says plainly that the directory is off. It never leaks that medicines exist. */
export function DirUnavailable() {
  const { t } = useI18n();

  return (
    <div className="space-y-4 py-10 text-center" data-testid="dir-unavailable">
      <h1 className="text-2xl font-bold">{t("dir.unavailable")}</h1>
      <p className="text-[var(--ink-soft)]">{t("dir.unavailableText")}</p>
      <p><Link href="/products" className="btn">{t("nav.products")}</Link></p>
      <DirDisclaimer />
    </div>
  );
}

function AZ({ letters }: { letters: DirHome["letters"] }) {
  const { t, n } = useI18n();
  const have = new Map(letters.map((l) => [l.letter, l.count]));
  const all = [...LETTERS, "#"];

  return (
    <nav aria-label={t("dir.az")} className="flex flex-wrap gap-1.5" data-testid="dir-az">
      {all.map((l) => {
        const c = have.get(l) ?? 0;
        const label = l === "#" ? t("dir.other") : l;
        return c > 0 ? (
          <Link key={l} href={letterPath(l)} className="inline-flex h-11 min-w-11 px-2 items-center justify-center border border-[var(--line)] font-semibold hover:border-[var(--brand)] hover:text-[var(--brand)]" aria-label={`${label}: ${t("dir.count", { n: n(c) })}`} data-testid={`az-${l}`}>{label}</Link>
        ) : (
          <span key={l} className="inline-flex h-11 min-w-11 px-2 items-center justify-center border border-dashed border-[var(--line)] text-[var(--ink-soft)]" aria-hidden="true">{label}</span>
        );
      })}
    </nav>
  );
}

export function DirHomeView({ cfg, home }: { cfg: DirConfig; home: DirHome }) {
  const { t, n } = useI18n();
  const s = cfg.sections ?? {};

  return (
    <div className="space-y-8" data-section="directory-home">
      <PageHeader banner="medicine-assortment" title={cfg.title || t("dir.title")} home={t("nav.home")} crumbs={[{ label: cfg.title || t("dir.title") }]} />
      <section className="sf-directory__intro grid gap-6 md:grid-cols-2 items-center" data-reveal>
        <div className="space-y-4">
          {cfg.intro && <p className="text-[var(--ink-soft)]">{cfg.intro}</p>}
          {s.search !== false && <DirSearchBox />}
        </div>
        {cfg.hero && <Picture image={cfg.hero} sizes="(min-width: 768px) 50vw, 100vw" className="sf-directory__hero w-full h-auto" />}
      </section>
      {s.az !== false && (
        <section className="space-y-3" data-reveal>
          <h2 className="text-lg font-bold">{t("dir.az")}</h2>
          <AZ letters={home.letters} />
        </section>
      )}
      {s.popular_generics !== false && home.popular_generics.length > 0 && (
        <section className="space-y-3" data-reveal>
          <h2 className="text-lg font-bold">{t("dir.popular")}</h2>
          <ul className="grid gap-2 sm:grid-cols-2 lg:grid-cols-3" data-testid="dir-popular">
            {home.popular_generics.map((g) => (
              <li key={g.id}><Link href={`/directory/generic/${g.slug}`} className="card sf-card p-3 flex justify-between gap-2 hover:border-[var(--brand)]"><span className="font-medium">{g.name}</span><span className="text-sm text-[var(--ink-soft)]">{t("dir.count", { n: n(g.medicines) })}</span></Link></li>
            ))}
          </ul>
        </section>
      )}
      <DirDisclaimer text={cfg.disclaimer} />
    </div>
  );
}

/** A letter page or the search results: the filters, the rows, the pager and the empty / no-result states. */
export function DirListView({ cfg, title, crumbs, list, base, query, forms, search }: { cfg: DirConfig; title: string; crumbs: { label: string; href?: string }[]; list: DirPage | null; base: string; query: Record<string, string>; forms: string[]; search?: boolean }) {
  const { t, n } = useI18n();

  return (
    <div className="space-y-5" data-section="directory-list">
      <PageHeader banner="pills-white-surface" title={title} home={t("nav.home")} crumbs={[{ label: cfg.title || t("dir.title"), href: "/directory" }, ...crumbs]} />
      <DirSearchBox initial={search ? query.q ?? "" : ""} />
      <DirFilters base={base} query={query} forms={forms} />
      {list === null ? (
        <p className="text-destructive" role="alert" data-testid="dir-error">{t("dir.error")}</p>
      ) : list.data.length === 0 ? (
        <div className="space-y-3" data-testid="dir-none">
          <p className="text-[var(--ink-soft)]">{t("dir.none")}</p>
          <AskBlock cfg={cfg} />
        </div>
      ) : (
        <>
          <p className="text-sm text-[var(--ink-soft)]" data-testid="dir-count">{t("dir.count", { n: n(list.total) })}</p>
          <ul className="grid gap-3" data-stagger>{list.data.map((m) => <DirRowItem key={m.id} m={m} />)}</ul>
          <DirPager base={base} query={query} page={list.current_page} last={list.last_page} />
        </>
      )}
      <DirDisclaimer text={cfg.disclaimer} />
    </div>
  );
}

/** "Can't find your medicine? Request it" only where the existing gate allows requests; otherwise "Ask the pharmacist" (Call and WhatsApp). */
function AskBlock({ cfg }: { cfg: DirConfig }) {
  const { t } = useI18n();
  const shop = useShop();

  return (
    <div className="border border-[var(--line)] p-4 space-y-2" data-testid="dir-ask">
      {cfg.requests_allowed ? <Link href="/request" className="underline font-medium" data-testid="dir-request-link">{t("dir.request")}</Link> : <p className="font-semibold" data-testid="dir-ask-pharmacist">{t("dir.ask")}</p>}
      {shop && (shop.phone_tel || shop.whatsapp_link) && <ContactButtons shop={shop} tone="light" />}
    </div>
  );
}

export function DirGenericView({ cfg, g }: { cfg: DirConfig; g: DirGeneric }) {
  const { t, n } = useI18n();
  const tabs: Tab[] = descriptionTabs(g.description, t);

  return (
    <div className="space-y-6" data-section="directory-generic">
      <PageHeader banner="medical-supplies" title={g.name} home={t("nav.home")} crumbs={[{ label: cfg.title || t("dir.title"), href: "/directory" }, { label: g.name }]} />
      <dl className="grid gap-3 sm:grid-cols-3 text-sm">
        {g.drug_class && <div><dt className="caps text-xs">{t("dir.class")}</dt><dd>{g.drug_class}</dd></div>}
        <div><dt className="caps text-xs">{t("dir.strengths")}</dt><dd data-testid="dir-strengths">{g.strengths.join(", ") || "-"}</dd></div>
        <div><dt className="caps text-xs">{t("dir.forms")}</dt><dd data-testid="dir-forms">{g.forms.join(", ") || "-"}</dd></div>
      </dl>
      {tabs.length > 0 && <section className="space-y-3"><TabPanels label={g.name} tabs={tabs} /></section>}
      <section className="space-y-3">
        <h2 className="text-lg font-bold">{t("dir.brands")} <span className="text-sm font-normal text-[var(--ink-soft)]">({t("dir.count", { n: n(g.medicine_count) })})</span></h2>
        <ul className="grid gap-3" data-stagger data-testid="dir-generic-medicines">{g.medicines.map((m) => <DirRowItem key={m.id} m={m} />)}</ul>
      </section>
      <DirDisclaimer text={cfg.disclaimer} />
    </div>
  );
}

export function DirMedicineView({ cfg, m }: { cfg: DirConfig; m: DirMedicine }) {
  const { t, n } = useI18n();
  const shop = useShop();
  const tabs: Tab[] = descriptionTabs(m.description, t);
  const has = tabs.length > 0;

  tabs.push({
    id: "pack",
    label: t("dir.pack"),
    body: (
      <ul className="space-y-1">
        {m.facts.pack_details && <li>{m.facts.pack_details}</li>}
        {m.facts.units_per_strip > 1 && <li className="text-[var(--ink-soft)]">{n(m.facts.units_per_strip)} / {t("dir.perStrip")}</li>}
        <li className="text-[var(--ink-soft)]">{[m.strength, m.dosage_form].filter(Boolean).join(" · ")}</li>
        {m.facts.requires_prescription && <li>{t("dir.rx")}</li>}
      </ul>
    ),
  });
  tabs.push({
    id: "manufacturer",
    label: t("dir.maker2"),
    body: (
      <ul className="space-y-1">
        <li>{m.facts.manufacturer ?? "-"}</li>
        {m.generic && <li className="text-[var(--ink-soft)]">{t("dir.genericOf")}: {m.generic.slug ? <Link href={`/directory/generic/${m.generic.slug}`} className="underline">{m.generic.name}</Link> : m.generic.name}</li>}
        {m.drug_class && <li className="text-[var(--ink-soft)]">{t("dir.class")}: {m.drug_class}</li>}
      </ul>
    ),
  });
  if (m.other_brands.length > 0) {
    tabs.push({
      id: "brands",
      label: t("dir.otherBrands"),
      body: (
        <ul className="divide-y divide-border" data-testid="dir-other-brands">
          {m.other_brands.map((o) => (
            <li key={o.id} className="py-2 flex flex-wrap justify-between gap-2">
              <Link href={`/directory/medicine/${o.slug}`} className="font-medium underline">{o.name} {o.strength}</Link>
              <span className="text-sm text-[var(--ink-soft)]">{[o.dosage_form, o.manufacturer].filter(Boolean).join(" · ")}</span>
            </li>
          ))}
        </ul>
      ),
    });
  }

  return (
    <div className="space-y-6" data-section="directory-medicine">
      <PageHeader banner="pharmacy-shelves-white" title={`${m.name} ${m.strength ?? ""}`.trim()} home={t("nav.home")} crumbs={[{ label: cfg.title || t("dir.title"), href: "/directory" }, ...(m.generic?.slug ? [{ label: m.generic.name, href: `/directory/generic/${m.generic.slug}` }] : []), { label: m.name }]} />

      <section className="card sf-card p-4 space-y-3" data-testid="dir-availability">
        {m.in_stock ? (
          <>
            <p className="font-semibold" data-testid="dir-in-stock">{t("dir.inStock")}</p>
            {m.in_shop && <Link href={`/products/${m.id}`} className="btn" data-testid="dir-shop-link">{t("dir.viewShop")}</Link>}
          </>
        ) : (
          <>
            <p className="font-semibold" data-testid="dir-not-in-stock">{t("dir.notInStock")}</p>
            {shop && (shop.phone_tel || shop.whatsapp_link) && <ContactButtons shop={shop} tone="light" />}
            {m.can_request && <RequestMedicine medicine={{ id: m.id, name: m.name }} />}
          </>
        )}
        {m.price && (
          <p className="text-sm" data-testid="dir-price">
            {t("dir.price")}: <b>৳{Number(m.price.per_unit).toFixed(2)}</b> {t("dir.perUnit")}{m.price.per_strip ? <>; <b>৳{Number(m.price.per_strip).toFixed(2)}</b> {t("dir.perStrip")}</> : null}
            <span className="block text-xs text-[var(--ink-soft)]">{m.price.note}</span>
          </p>
        )}
      </section>

      {!m.in_stock && m.alternatives.length > 0 && (
        <section className="space-y-2" data-testid="dir-alternatives">
          <h2 className="text-lg font-bold">{t("dir.alternatives")}</h2>
          {m.alternatives_note && <p className="text-sm">{m.alternatives_note}</p>}
          <ul className="grid gap-2 sm:grid-cols-2">
            {m.alternatives.map((a) => (
              <li key={a.id}><Link href={`/products/${a.id}`} className="card sf-card p-3 block hover:border-[var(--brand)]"><span className="font-medium">{a.name} {a.strength}</span><span className="block text-sm text-[var(--ink-soft)]">{[a.dosage_form, a.brand].filter(Boolean).join(" · ")}</span></Link></li>
            ))}
          </ul>
        </section>
      )}

      <section className="space-y-4" data-testid="dir-tabs" data-has-description={has ? "yes" : "no"}>
        {!has && (
          <div className="border border-[var(--line)] p-4 space-y-2" data-testid="ask-pharmacist">
            <p className="font-semibold">{t("mono.ask")}</p>
            <p className="text-sm text-[var(--ink-soft)]">{t("mono.askText")}</p>
            {shop && (shop.phone_tel || shop.whatsapp_link) && <ContactButtons shop={shop} tone="light" />}
          </div>
        )}
        <TabPanels label={m.name} tabs={tabs} />
        {m.description?.notice && <p className="text-[11px] text-[var(--ink-soft)]">{m.description.notice}</p>}
      </section>
      <DirDisclaimer text={cfg.disclaimer} />
    </div>
  );
}
