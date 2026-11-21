"use client";

import { useId, useRef, useState } from "react";
import ProductCard from "@/components/ProductCard";
import type { Product } from "@/lib/types";

/** Two or more medicine rows in a row become tabs (Featured / New / Most requested ...). Each panel keeps the markup of a single row. */
export default function MedicineTabs({ rows }: { rows: { id: string; title: string; source: string; products: Product[] }[] }) {
  const [active, setActive] = useState(0);
  const uid = useId();
  const tabs = useRef<(HTMLButtonElement | null)[]>([]);

  const onKey = (e: React.KeyboardEvent) => {
    if (e.key !== "ArrowRight" && e.key !== "ArrowLeft" && e.key !== "Home" && e.key !== "End") return;
    e.preventDefault();
    const next = e.key === "Home" ? 0 : e.key === "End" ? rows.length - 1 : (active + (e.key === "ArrowRight" ? 1 : -1) + rows.length) % rows.length;
    setActive(next);
    tabs.current[next]?.focus();
  };

  return (
    <div data-section="medicine_tabs" className="sf-medicine_tabs" data-reveal>
      <div role="tablist" aria-label="Medicines" className="sf-medicine_tabs__list flex flex-wrap justify-center gap-x-6 gap-y-2 border-b border-[var(--line)] mb-6" onKeyDown={onKey}>
        {rows.map((r, i) => (
          <button
            key={r.id}
            ref={(el) => {
              tabs.current[i] = el;
            }}
            role="tab"
            id={`${uid}-tab-${i}`}
            aria-selected={active === i}
            aria-controls={`${uid}-panel-${i}`}
            tabIndex={active === i ? 0 : -1}
            onClick={() => setActive(i)}
            className={`caps text-sm pb-3 -mb-px border-b-2 min-h-11 ${active === i ? "border-[var(--brand)] text-[var(--brand)]" : "border-transparent text-[var(--ink)] hover:text-[var(--brand)]"}`}
            data-testid="medicine-tab"
          >
            {r.title}
          </button>
        ))}
      </div>
      {rows.map((r, i) => (
        <section key={r.id} data-section="medicine_row" className="sf-medicine_row" role="tabpanel" id={`${uid}-panel-${i}`} aria-labelledby={`${uid}-tab-${i}`} hidden={active !== i}>
          <div className="sf-medicine_row__grid grid grid-cols-2 sm:grid-cols-3 lg:grid-cols-4 gap-3 sm:gap-4">
            {r.products.map((p) => (
              <ProductCard key={p.id} p={p} />
            ))}
          </div>
        </section>
      ))}
    </div>
  );
}
