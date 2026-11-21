import Link from "next/link";
import type { CfgImage, CfgSection, ShopSettings } from "@/lib/types";
import ProductCard from "@/components/ProductCard";
import ContactCard from "@/components/ContactCard";
import Icon from "@/components/home/Icon";

/** A picture from the config: real size, srcset and alt text from the server, lazy loading unless it is the first thing on the page. */
function Picture({ image, sizes, className, eager }: { image: CfgImage; sizes: string; className?: string; eager?: boolean }) {
  return (
    // eslint-disable-next-line @next/next/no-img-element
    <img src={image.src} srcSet={image.srcset} sizes={sizes} width={image.width} height={image.height} alt={image.alt} loading={eager ? "eager" : "lazy"} className={className} />
  );
}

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
      {sections
        .filter((s) => s.type !== "announcement")
        .map((s, index) => (
          <Section key={String(s.id)} s={s} shop={shop} first={index === 0} />
        ))}
    </div>
  );
}

function Section({ s, shop, first }: { s: CfgSection; shop: ShopSettings | null; first: boolean }) {
  switch (s.type) {
    case "hero":
      return (
        <section data-section="hero" className="sf-hero rounded-2xl bg-primary text-primary-foreground overflow-hidden">
          <div className="sf-hero__slides flex overflow-x-auto snap-x snap-mandatory">
            {s.slides.map((slide, i) => (
              <div key={i} data-slide={i} className="sf-hero__slide snap-center shrink-0 w-full grid gap-4 p-6 sm:p-10 md:grid-cols-2 items-center">
                <div className="sf-hero__text">
                  {first && i === 0 ? (
                    <h1 className="sf-hero__title text-2xl sm:text-4xl font-bold max-w-2xl">{slide.title}</h1>
                  ) : (
                    <h2 className="sf-hero__title text-2xl sm:text-4xl font-bold max-w-2xl">{slide.title}</h2>
                  )}
                  {slide.subtext && <p className="sf-hero__subtext mt-2 text-primary-foreground/80 max-w-xl">{slide.subtext}</p>}
                  {slide.button && slide.link && (
                    <Anchor href={safeHref(slide.link)} className="sf-hero__button btn btn-lime mt-5">{slide.button}</Anchor>
                  )}
                </div>
                {slide.image && <Picture image={slide.image} sizes="(min-width: 768px) 50vw, 100vw" className="sf-hero__image w-full h-auto rounded-xl" eager={first && i === 0} />}
              </div>
            ))}
          </div>
        </section>
      );
    case "trust_strip":
      return (
        <section data-section="trust_strip" className="sf-trust_strip grid gap-3 sm:grid-cols-2 lg:grid-cols-4">
          {s.items.map((it, i) => (
            <div key={i} className="sf-trust_strip__item card p-4 flex gap-3 items-start">
              <span className="sf-trust_strip__icon text-primary"><Icon name={it.icon} /></span>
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
        <section data-section="category_tiles" className="sf-category_tiles">
          {s.title && <h2 className="sf-category_tiles__title text-lg font-bold mb-3">{s.title}</h2>}
          <div className="sf-category_tiles__grid grid grid-cols-2 sm:grid-cols-3 lg:grid-cols-4 gap-3">
            {s.tiles.map((tile) => (
              <Link key={tile.category_id} href={`/products?category=${tile.category_id}`} className="sf-category_tiles__tile card overflow-hidden hover:border-primary block">
                {tile.image ? (
                  <Picture image={tile.image} sizes="(min-width: 1024px) 25vw, 50vw" className="w-full h-auto" />
                ) : (
                  <span className="sf-category_tiles__placeholder block h-16 bg-muted" aria-hidden="true" />
                )}
                <span className="sf-category_tiles__name block p-3 text-sm font-semibold">{tile.name}</span>
              </Link>
            ))}
          </div>
        </section>
      );
    case "medicine_row":
      return (
        <section data-section="medicine_row" className="sf-medicine_row">
          <h2 className="sf-medicine_row__title text-lg font-bold mb-3">{s.title}</h2>
          <div className="sf-medicine_row__grid grid grid-cols-2 sm:grid-cols-3 lg:grid-cols-4 gap-3">
            {s.products.map((p) => (
              <ProductCard key={p.id} p={p} />
            ))}
          </div>
        </section>
      );
    case "request_banner":
      return (
        <section data-section="request_banner" className="sf-request_banner card p-5 flex flex-wrap items-center justify-between gap-3">
          <div>
            <p className="sf-request_banner__title font-bold">{s.title}</p>
            {s.text && <p className="sf-request_banner__text text-sm text-muted-foreground">{s.text}</p>}
          </div>
          <Link href="/request" className="sf-request_banner__button btn">{s.button}</Link>
        </section>
      );
    case "delivery_strip":
      return (
        <section data-section="delivery_strip" className="sf-delivery_strip rounded-xl bg-muted px-4 py-3 text-sm">
          <Link href="/delivery-information" className="sf-delivery_strip__text hover:underline">{s.text}</Link>
        </section>
      );
    case "text_block":
      return (
        <section data-section="text_block" className="sf-text_block card p-5">
          {s.title && <h2 className="sf-text_block__title text-lg font-bold mb-2">{s.title}</h2>}
          {/* cleaned by the API on save and again on output: paragraph, heading, bold, italic, list, link */}
          <div className="sf-text_block__body content-page" dangerouslySetInnerHTML={{ __html: s.body }} />
        </section>
      );
    case "contact_hours":
      return (
        <section data-section="contact_hours" className="sf-contact_hours card p-5 space-y-2">
          {s.title && <h2 className="sf-contact_hours__title text-lg font-bold">{s.title}</h2>}
          <ContactCard shop={shop} />
        </section>
      );
    case "faq_list":
      return (
        <section data-section="faq_list" className="sf-faq_list card p-5 space-y-2">
          {s.title && <h2 className="sf-faq_list__title text-lg font-bold">{s.title}</h2>}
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
