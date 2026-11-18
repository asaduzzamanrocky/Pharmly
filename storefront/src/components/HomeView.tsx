"use client";

import Link from "next/link";
import { useI18n } from "@/lib/i18n";
import type { Category, Product } from "@/lib/types";
import ProductCard from "@/components/ProductCard";

export default function HomeView({ featured, categories }: { featured: Product[]; categories: Category[] }) {
  const { t } = useI18n();

  return (
    <div className="space-y-8">
      <section className="rounded-2xl bg-primary text-primary-foreground p-6 sm:p-10">
        <h1 className="text-2xl sm:text-4xl font-bold max-w-2xl">{t("home.hero")}</h1>
        <p className="mt-2 text-primary-foreground/80 max-w-xl">{t("home.sub")}</p>
        <Link href="/products" className="btn btn-lime mt-5">{t("home.shop")}</Link>
      </section>

      {categories.length > 0 && (
        <section>
          <h2 className="text-lg font-bold mb-3">{t("home.categories")}</h2>
          <div className="flex flex-wrap gap-2">
            {categories.map((c) => (
              <Link key={c.id} href={`/products?category=${c.id}`} className="card px-4 py-2 text-sm hover:border-primary">
                {c.name} <span className="text-muted-foreground">({c.product_count})</span>
              </Link>
            ))}
          </div>
        </section>
      )}

      <section>
        <h2 className="text-lg font-bold mb-3">{t("home.featured")}</h2>
        {featured.length === 0 ? (
          <p className="text-muted-foreground">{t("home.empty")}</p>
        ) : (
          <div className="grid grid-cols-2 sm:grid-cols-3 lg:grid-cols-4 gap-3">
            {featured.map((p) => (
              <ProductCard key={p.id} p={p} />
            ))}
          </div>
        )}
      </section>
    </div>
  );
}
