"use client";

import { placeholderKey, type PlaceholderKey } from "@/lib/placeholder";
import type { Product } from "@/lib/types";

/**
 * Simple drawings of a medicine pack by dosage form, used when a medicine has no photo (so there is never a broken or empty picture).
 * All of them have the same size (4:3), so the page does not shift.
 */
const ART: Record<PlaceholderKey, React.ReactNode> = {
  tablet: (
    <>
      <circle cx="48" cy="36" r="20" fill="#e9eef0" stroke="#8aa3a8" strokeWidth="3" />
      <path d="M33 36h30" stroke="#8aa3a8" strokeWidth="3" strokeLinecap="round" />
    </>
  ),
  capsule: (
    <g transform="rotate(-35 48 36)">
      <path d="M26 24h22v24H26a12 12 0 0 1 0-24z" fill="#f2b8a2" stroke="#b97a63" strokeWidth="3" />
      <path d="M48 24h22a12 12 0 0 1 0 24H48z" fill="#e9eef0" stroke="#8aa3a8" strokeWidth="3" />
    </g>
  ),
  syrup: (
    <>
      <rect x="38" y="10" width="20" height="8" rx="2" fill="#8aa3a8" />
      <path d="M40 18h16v6l6 8v28a4 4 0 0 1-4 4H38a4 4 0 0 1-4-4V32l6-8z" fill="#e9eef0" stroke="#8aa3a8" strokeWidth="3" />
      <rect x="38" y="38" width="20" height="14" rx="2" fill="#f2b8a2" />
    </>
  ),
  injection: (
    <g transform="rotate(-30 48 36)">
      <rect x="30" y="28" width="34" height="16" rx="3" fill="#e9eef0" stroke="#8aa3a8" strokeWidth="3" />
      <path d="M64 36h12M18 36h12M24 30v12" stroke="#8aa3a8" strokeWidth="3" strokeLinecap="round" />
      <rect x="40" y="31" width="14" height="10" fill="#f2b8a2" />
    </g>
  ),
  cream: (
    <>
      <path d="M30 22h36l-4 34H34z" fill="#e9eef0" stroke="#8aa3a8" strokeWidth="3" strokeLinejoin="round" />
      <rect x="40" y="12" width="16" height="10" rx="2" fill="#8aa3a8" />
      <path d="M33 56h30v6H33z" fill="#8aa3a8" />
      <rect x="38" y="30" width="20" height="12" rx="2" fill="#f2b8a2" />
    </>
  ),
  drops: (
    <>
      <path d="M44 8h8v10h-8z" fill="#8aa3a8" />
      <path d="M40 18h16v8l4 6v26a4 4 0 0 1-4 4H40a4 4 0 0 1-4-4V32l4-6z" fill="#e9eef0" stroke="#8aa3a8" strokeWidth="3" />
      <path d="M48 36c-5 7-6 10-6 12a6 6 0 0 0 12 0c0-2-1-5-6-12z" fill="#7fb6d6" />
    </>
  ),
  inhaler: (
    <>
      <path d="M32 14h20a4 4 0 0 1 4 4v30h12a4 4 0 0 1 4 4v8a4 4 0 0 1-4 4H40a8 8 0 0 1-8-8z" fill="#e9eef0" stroke="#8aa3a8" strokeWidth="3" strokeLinejoin="round" />
      <rect x="36" y="22" width="12" height="14" rx="2" fill="#7fb6d6" />
    </>
  ),
  other: (
    <>
      <rect x="22" y="14" width="52" height="44" rx="6" fill="#e9eef0" stroke="#8aa3a8" strokeWidth="3" />
      <path d="M48 24v24M36 36h24" stroke="#d96a6a" strokeWidth="6" strokeLinecap="round" />
    </>
  ),
};

export function MedicinePlaceholder({ form, className = "" }: { form: string | null | undefined; className?: string }) {
  const key = placeholderKey(form);
  return (
    <svg viewBox="0 0 96 72" className={className} role="img" aria-label={form || "Medicine"} data-placeholder={key} xmlns="http://www.w3.org/2000/svg">
      {ART[key]}
    </svg>
  );
}

/**
 * The photo of a medicine, or the placeholder for its dosage form. The box has a fixed 4:3 shape and the picture carries its real width and
 * height, so nothing moves when it loads. Photos load lazily and in the size the screen needs (srcset).
 */
export default function MedicineImage({ p, size = "card", eager = false }: { p: Pick<Product, "image" | "dosage_form" | "name">; size?: "card" | "page"; eager?: boolean }) {
  const box = size === "card" ? "w-full aspect-[4/3]" : "w-full aspect-[4/3] md:max-w-[18rem]";
  const sizes = size === "card" ? "(min-width: 768px) 220px, 45vw" : "(min-width: 768px) 288px, 90vw";
  return (
    <div className={`${box} rounded-lg bg-muted flex items-center justify-center overflow-hidden`} data-testid="medicine-image">
      {p.image ? (
        // eslint-disable-next-line @next/next/no-img-element
        <img
          src={p.image.src}
          srcSet={p.image.srcset}
          sizes={sizes}
          width={p.image.width}
          height={p.image.height}
          alt={p.image.alt}
          loading={eager ? "eager" : "lazy"}
          decoding="async"
          className="h-full w-full object-contain bg-white"
          data-testid="medicine-photo"
        />
      ) : (
        <MedicinePlaceholder form={p.dosage_form} className="h-4/5 w-4/5" />
      )}
    </div>
  );
}
