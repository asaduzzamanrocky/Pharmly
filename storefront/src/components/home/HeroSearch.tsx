"use client";

import { useRouter } from "next/navigation";
import { useState } from "react";
import { useI18n } from "@/lib/i18n";

/** The big search box in the home hero: goes to the medicine list with the search text. */
export default function HeroSearch() {
  const { t } = useI18n();
  const router = useRouter();
  const [q, setQ] = useState("");
  return (
    <form
      role="search"
      className="sf-hero__search mt-6 flex max-w-xl"
      onSubmit={(e) => {
        e.preventDefault();
        router.push(q.trim() ? `/products?search=${encodeURIComponent(q.trim())}` : "/products");
      }}
    >
      <input value={q} onChange={(e) => setQ(e.target.value)} className="field flex-1 min-w-0 !min-h-12" placeholder={t("search.placeholder")} aria-label={t("search.placeholder")} data-testid="hero-search" />
      <button type="submit" className="btn !min-h-12">{t("hero.search")}</button>
    </form>
  );
}
