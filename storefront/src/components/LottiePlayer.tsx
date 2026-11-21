"use client";

import { useEffect, useRef, useState } from "react";

/**
 * A Lottie animation from /animations/<name>.json, loaded only when it is about to be seen: the small light player is imported on demand, nothing is
 * fetched on the first page load. It stays still with reduced motion (first frame), pauses when it is off screen or the tab is hidden, and shows the
 * static fallback if anything fails or when the shop chose "none".
 */
export default function LottiePlayer({ name, fallback, className, label }: { name: string; fallback: React.ReactNode; className?: string; label?: string }) {
  const box = useRef<HTMLDivElement>(null);
  const [failed, setFailed] = useState(name === "none");

  useEffect(() => {
    if (name === "none" || !box.current) return;
    const el = box.current;
    let anim: { play: () => void; pause: () => void; goToAndStop: (n: number, f: boolean) => void; destroy: () => void } | null = null;
    let visible = false;
    let cancelled = false;
    const reduce = window.matchMedia("(prefers-reduced-motion: reduce)").matches;

    const sync = () => {
      if (!anim) return;
      if (visible && !document.hidden && !reduce) anim.play();
      else anim.pause();
    };
    const start = async () => {
      try {
        const [{ default: lottie }, data] = await Promise.all([import("lottie-web/build/player/lottie_light"), fetch(`/animations/${name}.json`).then((r) => (r.ok ? r.json() : Promise.reject(new Error("animation file")))) ]);
        if (cancelled) return;
        anim = lottie.loadAnimation({ container: el, renderer: "svg", loop: true, autoplay: false, animationData: data, rendererSettings: { preserveAspectRatio: "xMidYMid meet" } });
        if (reduce) anim.goToAndStop(0, true);
        sync();
      } catch {
        if (!cancelled) setFailed(true);
      }
    };
    const io = new IntersectionObserver((entries) => {
      const now = entries.some((e) => e.isIntersecting);
      if (now && !anim && !visible) void start();
      visible = now;
      sync();
    });
    io.observe(el);
    document.addEventListener("visibilitychange", sync);
    return () => {
      cancelled = true;
      io.disconnect();
      document.removeEventListener("visibilitychange", sync);
      anim?.destroy();
    };
  }, [name]);

  if (failed) return <>{fallback}</>;
  return <div ref={box} className={className} role="img" aria-label={label ?? ""} aria-hidden={label ? undefined : true} data-testid="lottie" />;
}
