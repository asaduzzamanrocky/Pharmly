import Link from "next/link";

/** The title band at the top of inner pages: a quiet grey strip with the page title and a breadcrumb. */
export default function PageHeader({ title, crumbs = [], home, plain = false }: { title: string; crumbs?: { label: string; href?: string }[]; home: string; plain?: boolean }) {
  return (
    <div className="sf-pageheader bg-[var(--surface)] border border-[var(--line)] px-5 py-5 mb-6" data-reveal>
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
  );
}
