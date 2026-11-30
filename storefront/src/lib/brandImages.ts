/**
 * The optimised pictures from the owner's Media library (made by tools/media/optimise.mjs into public/images/brand/, AVIF and WebP at 384, 640, 768,
 * 1280 and 1920 px). Used as DECORATIVE banners behind page titles: they never show a product, so they make no claim about a medicine. The slugs and sizes
 * are the ones in api/resources/brand-images.json.
 */
export type BrandSlug = "capsules-blister" | "medicine-assortment" | "pills-white-surface" | "pharmacy-interior" | "pharmacy-shelves-white" | "pharmacy-shelves-tall" | "medical-supplies" | "infant-medicine";

const SIZES: Record<BrandSlug, { w: number; h: number }> = {
  "capsules-blister": { w: 1920, h: 1280 },
  "medicine-assortment": { w: 1920, h: 1280 },
  "pills-white-surface": { w: 1920, h: 2718 },
  "pharmacy-interior": { w: 1920, h: 1281 },
  "pharmacy-shelves-white": { w: 1920, h: 1280 },
  "pharmacy-shelves-tall": { w: 1920, h: 2848 },
  "medical-supplies": { w: 1920, h: 960 },
  "infant-medicine": { w: 1920, h: 1280 },
};

export function brandPicture(slug: BrandSlug) {
  const set = (ext: "avif" | "webp") => [384, 640, 768, 1280, 1920].map((w) => `/images/brand/${slug}-${w}.${ext} ${w}w`).join(", ");

  return { src: `/images/brand/${slug}-1280.webp`, srcset: set("webp"), avif: set("avif"), width: SIZES[slug].w, height: SIZES[slug].h };
}
