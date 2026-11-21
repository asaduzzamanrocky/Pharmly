"use client";

import { useGSAP } from "@gsap/react";
import { gsap } from "gsap";
import { ScrollTrigger } from "gsap/ScrollTrigger";

/**
 * Motion helpers. GSAP is registered once, here. This module is only imported by the lazily loaded PageMotion component and by code that runs on a
 * click (drawer, add to cart), so GSAP is not part of the first page bundle.
 *
 * Rules every helper follows: only transform and opacity are animated (no layout shift); users who prefer reduced motion get everything at once,
 * with no movement; every tween and ScrollTrigger is reverted when its component unmounts (useGSAP / gsap.context); hidden tabs pause the timeline.
 */

let registered = false;
export function registerMotion() {
  if (registered || typeof window === "undefined") return;
  registered = true;
  gsap.registerPlugin(ScrollTrigger, useGSAP);
  (window as unknown as { __sfMotion?: string }).__sfMotion = "ok";
  // a hidden tab does no animation work
  document.addEventListener("visibilitychange", () => (document.hidden ? gsap.globalTimeline.pause() : gsap.globalTimeline.resume()));
  // positions change when fonts and images arrive
  const refresh = () => ScrollTrigger.refresh();
  window.addEventListener("load", refresh);
  document.fonts?.ready.then(refresh).catch(() => {});
}

// Registered when this module loads: useGSAP runs in a layout effect, before any effect a component could use to register.
registerMotion();

export const NO_MOTION = "(prefers-reduced-motion: reduce)";
export const MOTION_OK = "(prefers-reduced-motion: no-preference)";

/** Pages that must stay calm and fast: no decorative animation at all. */
export const CALM_PATHS = ["/cart", "/checkout", "/verify", "/login", "/register", "/forgot", "/account", "/orders", "/track", "/request"];
export const isCalm = (path: string) => CALM_PATHS.some((p) => path === p || path.startsWith(p + "/"));

/** Fade-and-rise for every [data-reveal] element, once, when it scrolls into view (ScrollTrigger). Elements already in view animate right away. */
export function useReveal(scope: React.RefObject<HTMLElement | null>, deps: unknown[] = [], enabled = true) {
  useGSAP(
    () => {
      if (!enabled) return;
      const mm = gsap.matchMedia();
      mm.add(MOTION_OK, () => {
        const items = gsap.utils.toArray<HTMLElement>("[data-reveal]:not([data-motion])", document);
        items.forEach((el) => {
          el.setAttribute("data-motion", "done");
          gsap.fromTo(el, { opacity: 0, y: 24 }, { opacity: 1, y: 0, duration: 0.6, ease: "power2.out", clearProps: "opacity,transform", scrollTrigger: { trigger: el, start: "top 90%", once: true } });
        });
      });
    },
    { scope, dependencies: deps, revertOnUpdate: false },
  );
}

/** Cards (or any children) of a [data-stagger] container rise one after the other, once. Used for product grids on first load and page change. */
export function useStagger(scope: React.RefObject<HTMLElement | null>, deps: unknown[] = [], enabled = true) {
  useGSAP(
    () => {
      if (!enabled) return;
      const mm = gsap.matchMedia();
      mm.add(MOTION_OK, () => {
        gsap.utils.toArray<HTMLElement>("[data-stagger]:not([data-motion])", document).forEach((group) => {
          group.setAttribute("data-motion", "done");
          const kids = Array.from(group.children) as HTMLElement[];
          gsap.fromTo(kids, { opacity: 0, y: 20 }, { opacity: 1, y: 0, duration: 0.5, ease: "power2.out", stagger: 0.06, clearProps: "opacity,transform", scrollTrigger: { trigger: group, start: "top 92%", once: true } });
        });
      });
    },
    { scope, dependencies: deps, revertOnUpdate: false },
  );
}

/** The header gains a shadow and its logo shrinks a little after a small scroll (the class is-shrunk; the visual change is in CSS: transform and shadow only). */
export function useHeaderShrink() {
  useGSAP(() => {
    const header = document.querySelector<HTMLElement>(".sf-header");
    if (!header) return;
    const apply = (y: number) => header.classList.toggle("is-shrunk", y > 24);
    apply(window.scrollY);
    ScrollTrigger.create({ start: 0, end: "max", onUpdate: (self) => apply(self.scroll()) });
  }, []);
}

/** The home hero: heading, text, button and search box come in once per visit (session), opacity and translate only. */
export function useHeroEntrance(scope: React.RefObject<HTMLElement | null>, enabled = true) {
  useGSAP(
    () => {
      if (!enabled) return;
      const hero = document.querySelector<HTMLElement>("[data-hero]");
      if (!hero) return;
      let seen = false;
      try {
        seen = sessionStorage.getItem("sf-hero-seen") === "1";
        sessionStorage.setItem("sf-hero-seen", "1");
      } catch {}
      if (seen) return;
      const mm = gsap.matchMedia();
      mm.add(MOTION_OK, () => {
        const parts = gsap.utils.toArray<HTMLElement>("[data-hero-item]", hero);
        if (parts.length) gsap.timeline({ defaults: { ease: "power2.out" } }).fromTo(parts, { opacity: 0, y: 28 }, { opacity: 1, y: 0, duration: 0.7, stagger: 0.12, clearProps: "opacity,transform" });
      });
    },
    { scope },
  );
}

export { gsap, ScrollTrigger };

/**
 * "Add to cart" micro-animation: a small dot flies from the button to the cart icon and the badge bumps. Transform and opacity only, over the page
 * (position fixed, removed afterwards), so nothing moves. Does nothing with reduced motion or when the cart icon is not on screen.
 */
export function flyToCart(from: HTMLElement) {
  if (window.matchMedia(NO_MOTION).matches) return;
  const target = document.querySelector<HTMLElement>("[data-cart-icon]");
  if (!target || target.offsetParent === null) return;
  const a = from.getBoundingClientRect();
  const b = target.getBoundingClientRect();
  const dot = document.createElement("span");
  dot.setAttribute("aria-hidden", "true");
  dot.style.cssText = `position:fixed;left:${a.left + a.width / 2 - 8}px;top:${a.top + a.height / 2 - 8}px;width:16px;height:16px;border-radius:9999px;background:var(--brand);z-index:60;pointer-events:none`;
  document.body.appendChild(dot);
  gsap
    .timeline({ onComplete: () => dot.remove() })
    .to(dot, { x: b.left + b.width / 2 - (a.left + a.width / 2), y: b.top + b.height / 2 - (a.top + a.height / 2), scale: 0.4, duration: 0.6, ease: "power2.inOut" })
    .add(() => {
      const badge = document.querySelector<HTMLElement>("[data-cart-badge]") ?? target;
      gsap.fromTo(badge, { scale: 1.5 }, { scale: 1, duration: 0.35, ease: "back.out(2)", clearProps: "transform" });
    });
}
