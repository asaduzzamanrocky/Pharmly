import Link from "next/link";
import type { CfgSection, ShopSettings } from "@/lib/types";
import ProductCard from "@/components/ProductCard";
import ContactCard from "@/components/ContactCard";
import Icon from "@/components/home/Icon";
import Picture from "@/components/Picture";
import HeroSearch from "@/components/home/HeroSearch";
import MedicineTabs from "@/components/home/MedicineTabs";
import { shopName } from "@/lib/shop";

const safeHref = (h: string | null) => (h && /^(\/(?!\/)|https?:\/\/|tel:|mailto:)/i.test(h) ? h : "/products");

function Anchor({ href, className, children }: { href: string; className?: string; children: React.ReactNode }) {
  return /^\//.test(href) ? (
    <Link href={href} className={className}>{children}</Link>
  ) : (
    <a href={href} className={className} rel="noopener noreferrer">{children}</a>
  );
}

/**
 * The home page, drawn from the published config. Every section has a data-section attribute with its type and stable class names (sf-<type>,
 * sf-<type>__<part>), because the visual restyle and the animations hang on them. The announcement bar is drawn by the layout, not here.
 */
export default function Sections({ sections, shop }: { sections: CfgSection[]; shop: ShopSettings | null }) {
  return (
    <div className="space-y-8" data-testid="home-sections">
      {group(sections.filter((s) => s.type !== "announcement")).map((g, index) =>
        Array.isArray(g) ? (
          <MedicineTabs key={g.map((r) => r.id).join("-")} rows={g.map((r) => ({ id: String(r.id), title: r.title, source: r.source, products: r.products }))} />
        ) : (
          <Section key={String(g.id)} s={g} shop={shop} first={index === 0} />
        ),
      )}
    </div>
  );
}

type Row = Extract<CfgSection, { type: "medicine_row" }>;

/** Two or more medicine rows next to each other are shown as tabs; everything else stays as it is. */
function group(list: CfgSection[]): (CfgSection | Row[])[] {
  const out: (CfgSection | Row[])[] = [];
  let run: Row[] = [];
  const flush = () => {
    if (run.length > 1) out.push(run);
    else out.push(...run);
    run = [];
  };
  for (const s of list) {
    if (s.type === "medicine_row") run.push(s);
    else {
      flush();
      out.push(s);
    }
  }
  flush();
  return out;
}

function Section({ s, shop, first }: { s: CfgSection; shop: ShopSettings | null; first: boolean }) {
  switch (s.type) {
    case "hero":
      return (
        <section data-section="hero" data-hero className="sf-hero bg-[var(--surface)] border border-[var(--line)] overflow-hidden relative">
          {/* neutral shapes instead of pictures: a ring and a dot in the brand colour */}
          {!s.slides.some((x) => x.image) && (
            <>
              <span aria-hidden="true" className="pointer-events-none absolute -right-16 -top-16 h-64 w-64 rounded-full border-[28px] border-[var(--brand)] opacity-10" />
              <span aria-hidden="true" className="pointer-events-none absolute right-24 bottom-6 h-6 w-6 rounded-full bg-[var(--brand)] opacity-20" />
            </>
          )}
          <div className="sf-hero__slides flex overflow-x-auto snap-x snap-mandatory">
            {s.slides.map((slide, i) => (
              <div key={i} data-slide={i} className={`sf-hero__slide snap-center shrink-0 w-full grid gap-8 p-6 sm:p-12 items-center ${slide.image ? "md:grid-cols-[1.05fr_0.95fr] lg:py-16" : "md:grid-cols-2"}`}>
                <div className="sf-hero__text">
                  {first && i === 0 && shopName(shop, "en") && <p className="sf-hero__shop caps text-xs text-[var(--brand)] mb-3" data-hero-item>{shop?.shop_name}</p>}
                  {first && i === 0 ? (
                    <h1 className="sf-hero__title text-3xl sm:text-5xl font-bold max-w-2xl uppercase tracking-wide" data-hero-item>{slide.title}</h1>
                  ) : (
                    <h2 className="sf-hero__title text-3xl sm:text-5xl font-bold max-w-2xl uppercase tracking-wide">{slide.title}</h2>
                  )}
                  {slide.subtext && <p className="sf-hero__subtext mt-3 text-[var(--ink-soft)] max-w-xl" data-hero-item={first && i === 0 ? "" : undefined}>{slide.subtext}</p>}
                  {slide.button && slide.link && (
                    <div data-hero-item={first && i === 0 ? "" : undefined}><Anchor href={safeHref(slide.link)} className="sf-hero__button btn mt-6">{slide.button}</Anchor></div>
                  )}
                  {first && i === 0 && <div data-hero-item><HeroSearch /></div>}
                </div>
                {slide.image && (
                  <div className="sf-hero__media relative self-stretch min-h-64">
                    <span aria-hidden="true" className="absolute -bottom-3 -right-3 h-full w-full bg-[var(--brand)] opacity-15" />
                    <Picture image={slide.image} sizes="(min-width: 768px) 45vw, 100vw" className="sf-hero__image absolute inset-0 w-full h-full object-cover" eager={first && i === 0} />
                  </div>
                )}
              </div>
            ))}
          </div>
        </section>
      );
    case "trust_strip":
      return (
        <section data-section="trust_strip" className="sf-trust_strip grid gap-4 sm:grid-cols-2 lg:grid-cols-4" data-reveal>
          {s.items.map((it, i) => (
            <div key={i} className="sf-trust_strip__item card p-4 flex gap-3 items-start">
              <span className="sf-trust_strip__icon text-[var(--brand)]"><Icon name={it.icon} /></span>
              <div>
                <p className="sf-trust_strip__title font-semibold">{it.title}</p>
                {it.text && <p className="sf-trust_strip__text text-sm text-muted-foreground">{it.text}</p>}
              </div>
            </div>
          ))}
        </section>
      );
    case "category_tiles":
      return (
        <section data-section="category_tiles" className="sf-category_tiles" data-reveal>
          {s.title && <h2 className="sf-category_tiles__title section-title is-center">{s.title}</h2>}
          <div className="sf-category_tiles__grid grid grid-cols-2 sm:grid-cols-3 lg:grid-cols-4 gap-3 sm:gap-4">
            {s.tiles.map((tile) => (
              <Link key={tile.category_id} href={`/products?category=${tile.category_id}`} className="sf-category_tiles__tile card sf-card overflow-hidden hover:border-[var(--brand)] block">
                {tile.image ? (
                  <Picture image={tile.image} sizes="(min-width: 1024px) 25vw, 50vw" className="w-full h-auto" />
                ) : (
                  <span className="sf-category_tiles__placeholder block h-16 bg-muted" aria-hidden="true" />
                )}
                <span className="sf-category_tiles__name caps block p-3 text-xs text-center">{tile.name}</span>
              </Link>
            ))}
          </div>
        </section>
      );
    case "medicine_row":
      return (
        <section data-section="medicine_row" className="sf-medicine_row" data-reveal>
          <h2 className="sf-medicine_row__title section-title is-center">{s.title}</h2>
          <div className="sf-medicine_row__grid grid grid-cols-2 sm:grid-cols-3 lg:grid-cols-4 gap-3 sm:gap-4">
            {s.products.map((p) => (
              <ProductCard key={p.id} p={p} />
            ))}
          </div>
        </section>
      );
    case "request_banner":
      return (
        <section data-section="request_banner" className="sf-request_banner bg-[var(--surface)] border border-[var(--line)] p-6 flex flex-wrap items-center justify-between gap-4" data-reveal>
          <div>
            <p className="sf-request_banner__title caps text-base">{s.title}</p>
            {s.text && <p className="sf-request_banner__text text-sm text-muted-foreground">{s.text}</p>}
          </div>
          <Link href="/request" className="sf-request_banner__button btn">{s.button}</Link>
        </section>
      );
    case "delivery_strip":
      return (
        <section data-section="delivery_strip" className="sf-delivery_strip bg-[var(--accent)] text-[var(--accent-foreground)] px-4 py-3 text-sm text-center" data-reveal>
          <Link href="/delivery-information" className="sf-delivery_strip__text hover:underline">{s.text}</Link>
        </section>
      );
    case "text_block":
      return (
        <section data-section="text_block" className="sf-text_block card p-6" data-reveal>
          {s.title && <h2 className="sf-text_block__title section-title">{s.title}</h2>}
          {/* cleaned by the API on save and again on output: paragraph, heading, bold, italic, list, link */}
          <div className="sf-text_block__body content-page" dangerouslySetInnerHTML={{ __html: s.body }} />
        </section>
      );
    case "contact_hours":
      return (
        <section data-section="contact_hours" className="sf-contact_hours card p-6 space-y-2" data-reveal>
          {s.title && <h2 className="sf-contact_hours__title section-title">{s.title}</h2>}
          <ContactCard shop={shop} />
        </section>
      );
    case "callouts":
      return (
        <section data-section="callouts" className={`sf-callouts grid gap-4 md:grid-cols-2 ${s.items.length > 2 ? "lg:grid-cols-3" : ""}`} data-reveal>
          {s.items.map((it, i) => (
            <div key={i} className="sf-callouts__item card p-5 flex gap-4 items-start">
              <span className="sf-callouts__icon text-[var(--brand)] shrink-0"><Icon name={it.icon} className="h-8 w-8" /></span>
              <div className="space-y-2">
                <p className="sf-callouts__title font-display font-bold text-lg">{it.title}</p>
                {it.text && <p className="sf-callouts__text text-sm text-[var(--ink-soft)]">{it.text}</p>}
                {it.link && <Anchor href={safeHref(it.link)} className="sf-callouts__button btn btn-outline btn-sm">{it.button}</Anchor>}
              </div>
            </div>
          ))}
        </section>
      );
    case "form_tiles":
      return (
        <section data-section="form_tiles" className="sf-form_tiles" data-reveal>
          {s.title && <h2 className="sf-form_tiles__title section-title is-center">{s.title}</h2>}
          <div className={s.tiles.some((x) => x.image) ? "sf-form_tiles__grid grid grid-cols-2 gap-3 sm:gap-4 md:grid-cols-4" : "sf-form_tiles__grid flex flex-wrap justify-center gap-3"}>
            {s.tiles.map((tile) => (
              <Link key={tile.form} href={`/products?form=${encodeURIComponent(tile.form)}`} className={`sf-form_tiles__tile card sf-card text-center hover:border-[var(--brand)] overflow-hidden group ${tile.image ? "" : "px-5 py-4 min-w-32"}`}>
                {tile.image && <Picture image={{ ...tile.image, alt: "" }} sizes="(min-width: 768px) 25vw, 50vw" className="w-full aspect-[4/3] object-cover transition-transform duration-500 group-hover:scale-105" />}
                <span className={`sf-form_tiles__label caps text-xs block ${tile.image ? "px-3 py-3 font-semibold" : ""}`}>{tile.label}</span>
              </Link>
            ))}
          </div>
        </section>
      );
    case "promo_banner":
      return (
        <section data-section="promo_banner" className={`sf-promo_banner grid md:grid-cols-2 bg-[var(--surface)] border border-[var(--line)] overflow-hidden ${s.align === "right" ? "" : ""}`} data-reveal>
          <div className={`sf-promo_banner__text p-6 sm:p-10 flex flex-col justify-center gap-3 ${s.align === "right" ? "md:order-2" : ""}`}>
            <h2 className="sf-promo_banner__title font-display font-bold text-2xl sm:text-3xl">{s.title}</h2>
            {s.text && <p className="sf-promo_banner__body text-[var(--ink-soft)]">{s.text}</p>}
            {s.button && s.link && <div><Anchor href={safeHref(s.link)} className="sf-promo_banner__button btn">{s.button}</Anchor></div>}
          </div>
          {s.image && (
            <div className={`sf-promo_banner__image relative min-h-56 md:min-h-[22rem] ${s.align === "right" ? "md:order-1" : ""}`}>
              <Picture image={s.image} sizes="(min-width: 768px) 50vw, 100vw" className="absolute inset-0 w-full h-full object-cover" />
            </div>
          )}
        </section>
      );
    case "faq_list":
      return (
        <section data-section="faq_list" className="sf-faq_list card p-6 space-y-2" data-reveal>
          {s.title && <h2 className="sf-faq_list__title section-title">{s.title}</h2>}
          {s.items.map((q, i) => (
            <details key={i} className="sf-faq_list__item border-t border-border pt-2">
              <summary className="sf-faq_list__question cursor-pointer font-semibold">{q.question}</summary>
              <div className="sf-faq_list__answer content-page" dangerouslySetInnerHTML={{ __html: q.answer }} />
            </details>
          ))}
        </section>
      );
    default:
      return null; // a section type this storefront does not know is skipped, never an error
  }
}
