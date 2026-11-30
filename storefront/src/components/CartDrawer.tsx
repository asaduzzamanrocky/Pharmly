"use client";

import Link from "next/link";
import { createContext, useCallback, useContext, useEffect, useRef, useState } from "react";
import { useCart } from "@/lib/cart";
import { taka, useI18n, type Key } from "@/lib/i18n";
import { useThemeConfig } from "@/lib/themeConfig";
import { useShop } from "@/lib/useShop";
import LottiePlayer from "@/components/LottiePlayer";

const Ctx = createContext<{ open: boolean; show: () => void; hide: () => void } | null>(null);

export function useCartDrawer() {
  const c = useContext(Ctx);
  if (!c) throw new Error("CartDrawerProvider is missing");
  return c;
}

/** The empty-cart picture: the shop's Lottie animation (when it chose one), or a plain bag drawing. */
export function EmptyCartArt({ className = "mx-auto h-40 w-40" }: { className?: string }) {
  const { animation } = useThemeConfig();
  const fallback = (
    <svg viewBox="0 0 24 24" className={`${className} text-[var(--line)]`} fill="none" stroke="currentColor" strokeWidth="1" aria-hidden="true">
      <path d="M5 8h14l-1 12H6zM9 8V6a3 3 0 016 0v2" />
    </svg>
  );
  return <LottiePlayer name={animation} fallback={fallback} className={className} />;
}

/**
 * The cart as a side drawer, opened from the header and the mobile bar. A GSAP timeline slides it in (none with reduced motion), focus stays inside while
 * it is open, Escape closes it. It shows the lines with quantity limits from the stock, prescription items flagged, and the items total; the delivery
 * charge is its own line at checkout. The cart page stays for the full view.
 */
export function CartDrawerProvider({ children }: { children: React.ReactNode }) {
  const { t, n } = useI18n();
  const cart = useCart();
  const incl = useShop()?.prices_include_vat ?? true;
  const [open, setOpen] = useState(false);
  const panel = useRef<HTMLDivElement>(null);
  const overlay = useRef<HTMLDivElement>(null);
  const opener = useRef<Element | null>(null);

  const show = useCallback(() => {
    opener.current = document.activeElement;
    setOpen(true);
  }, []);
  const hide = useCallback(() => setOpen(false), []);

  useEffect(() => {
    const p = panel.current;
    const o = overlay.current;
    if (!p || !o) return;
    let cancelled = false;
    let tl: { kill: () => void } | null = null;
    const reduce = window.matchMedia("(prefers-reduced-motion: reduce)").matches;
    if (open) {
      document.body.style.overflow = "hidden";
      p.hidden = false;
      o.hidden = false;
      if (!reduce) {
        import("gsap").then(({ gsap }) => {
          if (cancelled) return;
          tl = gsap.timeline().fromTo(o, { opacity: 0 }, { opacity: 1, duration: 0.2 }).fromTo(p, { xPercent: 100 }, { xPercent: 0, duration: 0.3, ease: "power2.out", clearProps: "transform" }, 0);
        });
      }
      p.querySelector<HTMLElement>("a,button,input")?.focus();
    } else if (!p.hidden) {
      const finish = () => {
        p.hidden = true;
        o.hidden = true;
        (opener.current as HTMLElement | null)?.focus?.();
      };
      if (reduce) finish();
      else
        import("gsap").then(({ gsap }) => {
          if (cancelled) return;
          tl = gsap.timeline({ onComplete: finish }).to(p, { xPercent: 100, duration: 0.25, ease: "power2.in" }).to(o, { opacity: 0, duration: 0.2 }, 0);
        });
    }
    return () => {
      cancelled = true;
      tl?.kill();
      document.body.style.overflow = "";
    };
  }, [open]);

  const onKeyDown = (e: React.KeyboardEvent) => {
    if (e.key === "Escape") return hide();
    if (e.key !== "Tab" || !panel.current) return;
    const f = Array.from(panel.current.querySelectorAll<HTMLElement>("a[href],button:not([disabled]),input")).filter((el) => el.offsetParent !== null);
    if (!f.length) return;
    if (e.shiftKey && document.activeElement === f[0]) {
      e.preventDefault();
      f[f.length - 1].focus();
    } else if (!e.shiftKey && document.activeElement === f[f.length - 1]) {
      e.preventDefault();
      f[0].focus();
    }
  };

  return (
    <Ctx.Provider value={{ open, show, hide }}>
      {children}
      <div ref={overlay} hidden className="fixed inset-0 z-50 bg-black/40" onClick={hide} aria-hidden="true" />
      <div ref={panel} hidden role="dialog" aria-modal="true" aria-label={t("cart.title")} onKeyDown={onKeyDown} className="fixed top-0 right-0 bottom-0 z-50 w-[min(26rem,94vw)] bg-white flex flex-col shadow-xl" data-testid="cart-drawer">
        <div className="flex items-center justify-between p-4 border-b border-[var(--line)]">
          <p className="caps text-sm">{t("cart.title")} ({n(cart.count)})</p>
          <button className="inline-flex h-11 w-11 items-center justify-center text-xl" onClick={hide} aria-label="Close" data-testid="cart-drawer-close">✕</button>
        </div>
        <div className="flex-1 overflow-y-auto p-4">
          {cart.lines.length === 0 ? (
            <div className="text-center space-y-3 py-6" data-testid="cart-drawer-empty">
              {open && <EmptyCartArt />}
              <p className="text-[var(--ink-soft)]">{t("cart.empty")}</p>
              <Link href="/products" onClick={hide} className="btn">{t("cart.continue")}</Link>
            </div>
          ) : (
            <ul className="space-y-3">
              {cart.lines.map((l) => (
                <li key={`${l.medicine_id}-${l.sale_unit}`} className="flex gap-3 items-start border-b border-[var(--line)] pb-3" data-testid="cart-drawer-line">
                  <div className="flex-1 min-w-0">
                    <p className="font-semibold text-sm leading-tight">{l.name} {l.strength}</p>
                    <p className="text-xs text-[var(--ink-soft)]">
                      {t(`unit.${l.sale_unit}` as Key)} · {taka(l.price)}
                      {l.requires_prescription && <span className="block text-destructive font-semibold">{t("p.rx")}</span>}
                      {l.available === false && <span className="block text-destructive">{t("cart.unavailable")}</span>}
                    </p>
                    <div className="mt-1 flex items-center gap-2">
                      {l.available !== false && (
                        <>
                          <button className="h-8 w-8 border border-[var(--line)]" aria-label="-" onClick={() => cart.setQty(l.medicine_id, l.sale_unit, Math.max(1, Math.min(l.quantity, l.max_qty || l.quantity) - 1))}>-</button>
                          <span className="w-6 text-center text-sm" data-testid="cart-drawer-qty">{n(Math.min(l.quantity, l.max_qty || l.quantity))}</span>
                          <button className="h-8 w-8 border border-[var(--line)]" aria-label="+" disabled={l.quantity >= l.max_qty} onClick={() => cart.setQty(l.medicine_id, l.sale_unit, Math.min(l.max_qty, l.quantity + 1))}>+</button>
                        </>
                      )}
                      <button className="ml-2 text-xs text-destructive underline" onClick={() => cart.remove(l.medicine_id, l.sale_unit)}>{t("cart.remove")}</button>
                    </div>
                  </div>
                  {l.available !== false && <p className="font-semibold text-sm">{taka(Number(l.price) * Math.min(l.quantity, l.max_qty || l.quantity))}</p>}
                </li>
              ))}
            </ul>
          )}
        </div>
        {cart.lines.length > 0 && (
          <div className="p-4 border-t border-[var(--line)] space-y-3">
            <p className="flex justify-between font-semibold"><span>{t(incl ? "cart.subtotalIncl" : "cart.subtotal")}</span><span>{taka(cart.subtotal)}</span></p>
            <p className="text-xs text-[var(--ink-soft)]">{t("cart.deliveryAtCheckout")}</p>
            <div className="flex gap-2">
              <Link href="/cart" onClick={hide} className="btn btn-outline flex-1" data-testid="cart-drawer-view">{t("cart.view")}</Link>
              <Link href="/checkout" onClick={hide} className="btn flex-1" data-testid="cart-drawer-checkout">{t("cart.checkout")}</Link>
            </div>
          </div>
        )}
      </div>
    </Ctx.Provider>
  );
}
