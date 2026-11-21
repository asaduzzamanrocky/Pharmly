"use client";

import { usePathname } from "next/navigation";
import { useEffect, useRef, useState } from "react";
import { isCalm, registerMotion, useHeaderShrink, useHeroEntrance, useReveal, useStagger } from "@/lib/motion";

/**
 * Runs the page animations from data attributes the pages carry: [data-hero] / [data-hero-item], [data-reveal], [data-stagger]. Calm pages (cart,
 * checkout, login, prescription upload ...) get none except the header. Mounted once in the layout, after the page is interactive.
 * Lists that load their content later (the medicine list) send the event "sf:content" when a new page of cards is on screen.
 */
export default function PageMotion() {
  const path = usePathname();
  const root = useRef<HTMLDivElement>(null);
  const [tick, setTick] = useState(0);
  const calm = isCalm(path);

  useEffect(() => {
    registerMotion();
    const on = () => setTick((n) => n + 1);
    window.addEventListener("sf:content", on);
    return () => window.removeEventListener("sf:content", on);
  }, []);

  useHeaderShrink();
  // the hooks look for their data attributes in the whole page; a calm page gets none of them
  useHeroEntrance(root, !calm);
  useReveal(root, [path, tick], !calm);
  useStagger(root, [path, tick], !calm);

  return <div ref={root} hidden data-motion-root />;
}
