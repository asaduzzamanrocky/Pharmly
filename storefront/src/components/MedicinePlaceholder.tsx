"use client";

import Picture from "@/components/Picture";
import { placeholderKey, type PlaceholderKey } from "@/lib/placeholder";
import { useThemeConfig } from "@/lib/themeConfig";

/*
 * Our own drawings of a medicine by dosage form (made for this project, no outside artwork), used when a medicine has no approved picture, so there
 * is never a broken or empty picture. All have the same 4:3 size, so the page does not shift. The accent follows the shop's brand colour. An Admin
 * can replace any of them with a picture from the brand library (Admin > Inventory > Picture review).
 */
const LINE = "#7d979d";
const PALE = "#eef2f3";
const ACCENT = { fill: "var(--brand, #c8323c)", fillOpacity: 0.28 } as const;

const ART: Record<PlaceholderKey, React.ReactNode> = {
  tablet: (
    <>
      <ellipse cx="38" cy="40" rx="20" ry="20" fill={PALE} stroke={LINE} strokeWidth="3" />
      <path d="M24 40h28" stroke={LINE} strokeWidth="3" strokeLinecap="round" />
      <ellipse cx="62" cy="30" rx="14" ry="14" {...ACCENT} stroke={LINE} strokeWidth="3" />
    </>
  ),
  capsule: (
    <g transform="rotate(-35 48 36)">
      <path d="M26 24h22v24H26a12 12 0 0 1 0-24z" {...ACCENT} stroke={LINE} strokeWidth="3" />
      <path d="M48 24h22a12 12 0 0 1 0 24H48z" fill={PALE} stroke={LINE} strokeWidth="3" />
    </g>
  ),
  syrup: (
    <>
      <rect x="38" y="8" width="20" height="9" rx="2" fill={LINE} />
      <path d="M40 17h16v6l7 9v28a4 4 0 0 1-4 4H37a4 4 0 0 1-4-4V32l7-9z" fill={PALE} stroke={LINE} strokeWidth="3" />
      <rect x="37" y="39" width="22" height="15" rx="2" {...ACCENT} />
    </>
  ),
  suspension: (
    <>
      <rect x="39" y="8" width="18" height="8" rx="2" fill={LINE} />
      <path d="M36 16h24l3 8v36a4 4 0 0 1-4 4H37a4 4 0 0 1-4-4V24z" fill={PALE} stroke={LINE} strokeWidth="3" strokeLinejoin="round" />
      <path d="M33 40c6-4 10 4 15 0s9 4 15 0v20a4 4 0 0 1-4 4H37a4 4 0 0 1-4-4z" {...ACCENT} />
      <circle cx="42" cy="50" r="2" fill={LINE} />
      <circle cx="52" cy="55" r="2" fill={LINE} />
      <circle cx="56" cy="47" r="1.6" fill={LINE} />
    </>
  ),
  injection: (
    <g transform="rotate(-30 48 36)">
      <rect x="30" y="28" width="34" height="16" rx="3" fill={PALE} stroke={LINE} strokeWidth="3" />
      <path d="M64 36h12M18 36h12M24 30v12" stroke={LINE} strokeWidth="3" strokeLinecap="round" />
      <rect x="40" y="31" width="14" height="10" {...ACCENT} />
    </g>
  ),
  cream: (
    <>
      <path d="M30 22h36l-4 34H34z" fill={PALE} stroke={LINE} strokeWidth="3" strokeLinejoin="round" />
      <rect x="40" y="12" width="16" height="10" rx="2" fill={LINE} />
      <path d="M33 56h30v6H33z" fill={LINE} />
      <rect x="38" y="30" width="20" height="12" rx="2" {...ACCENT} />
    </>
  ),
  ointment: (
    <g transform="rotate(-18 48 36)">
      <path d="M22 24l44 4v16l-44 4z" fill={PALE} stroke={LINE} strokeWidth="3" strokeLinejoin="round" />
      <rect x="66" y="30" width="10" height="12" rx="2" fill={LINE} />
      <path d="M18 24v24" stroke={LINE} strokeWidth="5" strokeLinecap="round" />
      <rect x="32" y="30" width="22" height="12" rx="2" {...ACCENT} />
    </g>
  ),
  gel: (
    <>
      <path d="M30 14h24l-4 36H34z" fill={PALE} stroke={LINE} strokeWidth="3" strokeLinejoin="round" />
      <rect x="35" y="50" width="14" height="10" rx="2" fill={LINE} />
      <rect x="35" y="22" width="14" height="14" rx="2" {...ACCENT} />
      <path d="M66 40c-6 8-8 12-8 15a8 8 0 0 0 16 0c0-3-2-7-8-15z" {...ACCENT} stroke={LINE} strokeWidth="2.5" />
    </>
  ),
  drops: (
    <>
      <path d="M44 6h8v11h-8z" fill={LINE} />
      <path d="M40 17h16v8l4 6v28a4 4 0 0 1-4 4H40a4 4 0 0 1-4-4V31l4-6z" fill={PALE} stroke={LINE} strokeWidth="3" />
      <path d="M48 34c-5 7-6 10-6 12a6 6 0 0 0 12 0c0-2-1-5-6-12z" {...ACCENT} stroke={LINE} strokeWidth="2" />
    </>
  ),
  inhaler: (
    <>
      <path d="M32 14h20a4 4 0 0 1 4 4v30h12a4 4 0 0 1 4 4v8a4 4 0 0 1-4 4H40a8 8 0 0 1-8-8z" fill={PALE} stroke={LINE} strokeWidth="3" strokeLinejoin="round" />
      <rect x="36" y="22" width="12" height="14" rx="2" {...ACCENT} />
    </>
  ),
  sachet: (
    <g transform="rotate(8 48 36)">
      <rect x="28" y="10" width="40" height="52" rx="3" fill={PALE} stroke={LINE} strokeWidth="3" />
      <path d="M28 20h40" stroke={LINE} strokeWidth="2.5" strokeDasharray="4 3" />
      <rect x="36" y="30" width="24" height="18" rx="3" {...ACCENT} />
    </g>
  ),
  other: (
    <>
      <rect x="22" y="14" width="52" height="44" rx="6" fill={PALE} stroke={LINE} strokeWidth="3" />
      <path d="M48 24v24M36 36h24" stroke="var(--brand, #c8323c)" strokeOpacity="0.75" strokeWidth="6" strokeLinecap="round" />
    </>
  ),
};

export default function MedicinePlaceholder({ form, className = "" }: { form: string | null | undefined; className?: string }) {
  const key = placeholderKey(form);
  const chosen = useThemeConfig().placeholders?.[key];
  if (chosen) {
    return (
      <span className="block h-full w-full" data-placeholder={key}>
        <Picture image={{ ...chosen, alt: form || "Medicine" }} sizes="(min-width: 768px) 288px, 45vw" className="h-full w-full object-cover" />
      </span>
    );
  }
  return (
    <svg viewBox="0 0 96 72" className={className} role="img" aria-label={form || "Medicine"} data-placeholder={key} xmlns="http://www.w3.org/2000/svg">
      {ART[key]}
    </svg>
  );
}
