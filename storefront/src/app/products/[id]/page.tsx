import type { Metadata } from "next";
import { cookies } from "next/headers";
import { notFound } from "next/navigation";
import { serverGet } from "@/lib/api";
import type { Product } from "@/lib/types";
import ProductView from "@/components/ProductView";

type Props = { params: Promise<{ id: string }> };

async function load(id: string) {
  // the visitor's language: the reviewed description comes in Bangla where a Bangla text exists
  const lang = (await cookies()).get("lang")?.value === "bn" ? "bn" : "en";
  return /^\d+$/.test(id) ? serverGet<Product>(`products/${id}`, undefined, lang) : null;
}

export async function generateMetadata({ params }: Props): Promise<Metadata> {
  const p = await load((await params).id);
  if (!p) return { title: "Product not found", robots: { index: false } };
  // A controlled medicine has a shop-only page: it is not indexed and carries no price or description to share.
  if (p.controlled) return { title: p.name, robots: { index: false, follow: false } };
  const detail = [p.strength, p.dosage_form].filter(Boolean).join(" ");
  return {
    title: `${p.name} ${detail}`.trim(),
    alternates: { canonical: `/products/${p.id}` },
    description: (p.description?.sections.find((s) => s.key === "overview")?.html.replace(/<[^>]*>/g, " ").replace(/\s+/g, " ").trim().slice(0, 160)) || `Buy ${p.name}${p.generic_name ? ` (${p.generic_name})` : ""} online. ${p.in_stock ? "In stock." : "Currently out of stock."}`,
  };
}

export default async function ProductPage({ params }: Props) {
  const p = await load((await params).id);
  if (!p) notFound();

  // Structured data for search engines. No medical claims: name, form, price and availability only.
  // Only for a medicine that can be bought online right now; never for a controlled one.
  const jsonLd = p.controlled || !p.can_order_online ? null : {
    "@context": "https://schema.org",
    "@type": "Product",
    name: [p.name, p.strength].filter(Boolean).join(" "),
    category: p.category?.name,
    // the reviewed overview only: nothing is claimed for a medicine without a reviewed description
    description: p.description?.sections.find((s) => s.key === "overview")?.html.replace(/<[^>]*>/g, " ").replace(/\s+/g, " ").trim() || undefined,
    brand: p.brand ? { "@type": "Brand", name: p.brand } : undefined,
    offers: {
      "@type": "Offer",
      priceCurrency: "BDT",
      price: p.packs[0]?.price ?? p.price_per_unit,
      availability: p.in_stock ? "https://schema.org/InStock" : "https://schema.org/OutOfStock",
    },
  };

  return (
    <>
      {jsonLd && <script type="application/ld+json" dangerouslySetInnerHTML={{ __html: JSON.stringify(jsonLd).replace(/</g, "\\u003c") }} />}
      <ProductView p={p} />
    </>
  );
}
