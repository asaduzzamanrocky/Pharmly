"use client";

import dynamic from "next/dynamic";

/** GSAP and the animation hooks load after the page is shown (not in the first bundle). If this never loads, the page is complete without it. */
const PageMotion = dynamic(() => import("@/components/motion/PageMotion"), { ssr: false });

export default function MotionLoader() {
  return <PageMotion />;
}
