"use client";

import dynamic from "next/dynamic";
import { useEffect, useState } from "react";

/** GSAP and the scroll animations. If this never loads, the page is complete without it. */
const PageMotion = dynamic(() => import("@/components/motion/PageMotion"), { ssr: false });

const FIRST_TOUCH = ["scroll", "pointerdown", "keydown", "touchstart", "wheel"] as const;

/**
 * Loads the animation code at the visitor's first scroll, tap or key press (the animations it drives happen then), or a few seconds after the page
 * has loaded. So it never competes with the first screen on a phone. The home page's opening fade is plain CSS (globals.css) and needs no code.
 */
export default function MotionLoader() {
  const [go, setGo] = useState(false);

  useEffect(() => {
    let timer: ReturnType<typeof setTimeout> | undefined;
    const start = () => setGo(true);
    const later = () => {
      timer = setTimeout(start, 4000);
    };
    FIRST_TOUCH.forEach((e) => window.addEventListener(e, start, { once: true, passive: true }));
    if (document.readyState === "complete") later();
    else window.addEventListener("load", later, { once: true });
    return () => {
      FIRST_TOUCH.forEach((e) => window.removeEventListener(e, start));
      window.removeEventListener("load", later);
      clearTimeout(timer);
    };
  }, []);

  return go ? <PageMotion /> : null;
}
