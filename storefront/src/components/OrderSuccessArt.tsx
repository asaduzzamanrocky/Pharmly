"use client";

import { useThemeConfig } from "@/lib/themeConfig";
import LottiePlayer from "@/components/LottiePlayer";

/** The picture on the order confirmation: the shop's Lottie animation when it chose one, otherwise a plain check mark. */
export function OrderSuccessArt() {
  const { animation } = useThemeConfig();
  const fallback = (
    <svg viewBox="0 0 24 24" className="h-16 w-16 text-success shrink-0" fill="none" stroke="currentColor" strokeWidth="1.6" strokeLinecap="round" strokeLinejoin="round" aria-hidden="true">
      <circle cx="12" cy="12" r="10" />
      <path d="M7 12.5l3.2 3.2L17 9" />
    </svg>
  );
  return <LottiePlayer name={animation} fallback={fallback} className="h-24 w-24 shrink-0" />;
}
