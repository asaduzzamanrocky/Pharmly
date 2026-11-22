import Link from "next/link";
import { brandPicture, type BrandSlug } from "@/lib/brandImages";

/**
 * The title band at the top of inner pages: a quiet grey strip with the page title and a breadcrumb. With `banner` (a picture from the Media library)
 * a decorative photo fades in from the right; the title always sits on the plain strip, so its contrast does not depend on the picture.
 */
export default function PageHeader({ title, crumbs = [], home, plain = false, banner }: { title: string; crumbs?: { label: string; href?: string }[]; home: string; plain?: boolean; banner?: BrandSlug }) {
  const pic = banner ? brandPicture(banner) : null;

  return (
    <div className="sf-pageheader relative overflow-hidden bg-[var(--surface)] border border-[var(--line)] px-5 py-5 mb-6" data-reveal>
      {pic && (
        <picture className="pointer-events-none absolute inset-y-0 right-0 w-2/5 sm:w-1/2 [mask-image:linear-gradient(to_left,#000_20%,transparent)]">
          <source type="image/avif" srcSet={pic.avif} sizes="(min-width: 640px) 50vw, 40vw" />
          <img src={pic.src} srcSet={pic.srcset} sizes="(min-width: 640px) 50vw, 40vw" width={pic.width} height={pic.height} alt="" aria-hidden="true" loading="lazy" decoding="async" className="sf-pageheader__banner h-full w-full object-cover opacity-70" />
        </picture>
      )}
      <div className="relative">
        {plain ? <p className="sf-pageheader__title caps text-xl sm:text-2xl font-bold" data-testid="page-title">{title}</p> : <h1 className="sf-pageheader__title caps text-xl sm:text-2xl" data-testid="page-title">{title}</h1>}
        {crumbs.length > 0 && (
          <nav aria-label="Breadcrumb" className="mt-1 text-xs text-[var(--ink-soft)]">
            <ol className="flex flex-wrap items-center gap-1.5">
              <li><Link href="/" className="hover:text-[var(--brand)]">{home}</Link></li>
              {crumbs.map((c, i) => (
                <li key={i} className="flex items-center gap-1.5">
                  <span aria-hidden="true">/</span>
                  {c.href ? <Link href={c.href} className="hover:text-[var(--brand)]">{c.label}</Link> : <span aria-current="page">{c.label}</span>}
                </li>
              ))}
            </ol>
          </nav>
        )}
      </div>
    </div>
  );
}
