"use client";

import Link from "next/link";
import { useRouter } from "next/navigation";
import { useCallback, useEffect, useRef, useState } from "react";
import { useAuth } from "@/lib/auth";
import { useCart } from "@/lib/cart";
import { useI18n } from "@/lib/i18n";
import { menuLabel } from "@/lib/menu";
import { shopName } from "@/lib/shop";
import type { CfgMenuItem, ShopSettings } from "@/lib/types";
import PreviewBanner from "@/components/PreviewBanner";
import { useCartDrawer } from "@/components/CartDrawer";

const isInternal = (h: string) => /^\/(?!\/)/.test(h);
const isLink = (h: string | null | undefined): h is string => !!h && /^(\/(?!\/)|https?:\/\/|tel:|mailto:)/i.test(h);

function NavLink({ href, onClick, className, children }: { href: string; onClick?: () => void; className?: string; children: React.ReactNode }) {
  return isInternal(href) ? (
    <Link href={href} onClick={onClick} className={className}>{children}</Link>
  ) : (
    <a href={href} onClick={onClick} className={className} rel="noopener noreferrer">{children}</a>
  );
}

function Icon({ d, className = "h-5 w-5" }: { d: string; className?: string }) {
  return (
    <svg viewBox="0 0 24 24" fill="none" stroke="currentColor" strokeWidth="1.8" strokeLinecap="round" strokeLinejoin="round" className={className} aria-hidden="true">
      <path d={d} />
    </svg>
  );
}
const SEARCH = "M11 19a8 8 0 100-16 8 8 0 000 16zM21 21l-4.3-4.3";
const BAG = "M5 8h14l-1 12H6zM9 8V6a3 3 0 016 0v2";
const MENU = "M4 7h16M4 12h16M4 17h16";
const CLOSE = "M6 6l12 12M18 6L6 18";

/**
 * Header: an optional preview banner and announcement (one line each), a calm top bar with the shop phone and WhatsApp, and the main bar with
 * logo, menu from the storefront config, search, cart and language. The rows above the main bar scroll away (sticky with a negative offset, so
 * nothing in the page moves); the main bar stays and gains a shadow. On a phone the menu is a drawer that traps focus.
 */
export default function Header({ shop, menu: items, preview = false, announcement = null }: { shop: ShopSettings | null; menu: CfgMenuItem[]; preview?: boolean; announcement?: { text: string; link: string | null } | null }) {
  const { t, lang, setLang } = useI18n();
  const { customer, logout } = useAuth();
  const { count } = useCart();
  const { show: showCart } = useCartDrawer();
  const router = useRouter();
  const [q, setQ] = useState("");
  const [drawer, setDrawer] = useState(false);
  const opener = useRef<HTMLButtonElement>(null);
  const panel = useRef<HTMLDivElement>(null);
  const overlay = useRef<HTMLDivElement>(null);
  const aboveN = (preview ? 1 : 0) + (announcement ? 1 : 0);

  const search = (e: React.FormEvent) => {
    e.preventDefault();
    router.push(q.trim() ? `/products?search=${encodeURIComponent(q.trim())}` : "/products");
    setDrawer(false);
  };

  const close = useCallback(() => setDrawer(false), []);

  // The drawer opens and closes with a GSAP timeline (loaded when first needed); with reduced motion it just appears. Focus is trapped inside while it is open.
  useEffect(() => {
    const p = panel.current;
    const o = overlay.current;
    if (!p || !o) return;
    let cancelled = false;
    let tl: { kill: () => void } | null = null;
    document.body.style.overflow = drawer ? "hidden" : "";
    if (drawer) {
      p.hidden = false;
      o.hidden = false;
      const reduce = window.matchMedia("(prefers-reduced-motion: reduce)").matches;
      if (!reduce) {
        import("gsap").then(({ gsap }) => {
          if (cancelled) return;
          tl = gsap.timeline().fromTo(o, { opacity: 0 }, { opacity: 1, duration: 0.2 }).fromTo(p, { xPercent: 100 }, { xPercent: 0, duration: 0.3, ease: "power2.out", clearProps: "transform" }, 0);
        });
      }
      p.querySelector<HTMLElement>("input,a,button")?.focus();
    } else if (!p.hidden) {
      const finish = () => {
        p.hidden = true;
        o.hidden = true;
        opener.current?.focus();
      };
      const reduce = window.matchMedia("(prefers-reduced-motion: reduce)").matches;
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
  }, [drawer]);

  const onKeyDown = (e: React.KeyboardEvent) => {
    if (e.key === "Escape") return close();
    if (e.key !== "Tab" || !panel.current) return;
    const focusable = Array.from(panel.current.querySelectorAll<HTMLElement>("a[href],button:not([disabled]),input,select")).filter((el) => el.offsetParent !== null);
    if (!focusable.length) return;
    const first = focusable[0];
    const last = focusable[focusable.length - 1];
    if (e.shiftKey && document.activeElement === first) {
      e.preventDefault();
      last.focus();
    } else if (!e.shiftKey && document.activeElement === last) {
      e.preventDefault();
      first.focus();
    }
  };

  const account = customer ? (
    <>
      <Link href="/orders" onClick={close}>{t("nav.orders")}</Link>
      <Link href="/account" onClick={close}>{t("nav.account")}</Link>
      <button
        onClick={async () => {
          await logout();
          close();
          router.push("/");
        }}
      >
        {t("nav.logout")}
      </button>
    </>
  ) : (
    <>
      <Link href="/login" onClick={close}>{t("nav.login")}</Link>
      <Link href="/register" onClick={close}>{t("nav.register")}</Link>
    </>
  );

  const langButton = (
    <button onClick={() => setLang(lang === "en" ? "bn" : "en")} className="border border-[var(--line)] px-2 py-0.5 text-xs font-semibold hover:border-[var(--brand)] hover:text-[var(--brand)]" aria-label={`${lang === "en" ? "বাংলা" : "English"} - ${t("nav.switchLang")}`} data-testid="lang-switch">
      {/* this one word uses the phone's own Bangla font, so the 74 KB web font is only downloaded on Bangla pages */}
      {lang === "en" ? <span lang="bn" className="font-[family-name:'Noto_Sans_Bengali','Nirmala_UI',sans-serif]">বাংলা</span> : "English"}
    </button>
  );

  const links = (onClick?: () => void) =>
    items.map((m, i) => (
      <span key={i} className="sf-nav__item relative group inline-flex flex-col" data-testid="nav-item">
        <NavLink href={m.url} onClick={onClick}>{menuLabel(m.label, lang, t)}</NavLink>
        {m.children && m.children.length > 0 && (
          <span className="sf-nav__children md:absolute md:top-full md:left-0 md:hidden md:group-hover:flex md:group-focus-within:flex flex-col gap-2 md:bg-white md:border md:border-[var(--line)] md:p-3 md:min-w-44 pl-3 pt-1 z-40">
            {m.children.map((c, j) => (
              <NavLink key={j} href={c.url} onClick={onClick}>{menuLabel(c.label, lang, t)}</NavLink>
            ))}
          </span>
        )}
      </span>
    ));

  const searchBox = (id: string) => (
    <form onSubmit={search} role="search" className="relative w-full">
      <input id={id} value={q} onChange={(e) => setQ(e.target.value)} placeholder={t("search.placeholder")} aria-label={t("search.placeholder")} className="field pr-11" />
      <button type="submit" className="absolute right-0 top-0 h-full w-11 flex items-center justify-center text-[var(--ink-soft)] hover:text-[var(--brand)]" aria-label={t("search.placeholder")}>
        <Icon d={SEARCH} />
      </button>
    </form>
  );

  return (
    <header className="sf-header" style={{ ["--above-n" as string]: aboveN }} data-testid="site-header">
      {preview && <div className="h-[var(--row-h)] overflow-hidden flex items-center justify-center"><PreviewBanner /></div>}
      {announcement && (
        <div data-section="announcement" className="sf-announcement h-[var(--row-h)] overflow-hidden flex items-center justify-center bg-accent text-accent-foreground text-xs px-4" data-testid="announcement-bar">
          {isLink(announcement.link) ? (
            <NavLink href={announcement.link} className="hover:underline truncate"><span className="sf-announcement__text">{announcement.text}</span></NavLink>
          ) : (
            <span className="sf-announcement__text truncate">{announcement.text}</span>
          )}
        </div>
      )}

      {/* top bar: calm, phone and WhatsApp on the left, account links and language on the right (not on a phone: they are in the drawer) */}
      <div className="sf-topbar hidden md:block bg-[var(--surface)] border-b border-[var(--line)] text-xs" style={{ height: "var(--topbar-h)" }}>
        <div className="container-x h-full flex items-center justify-between gap-4">
          <div className="flex items-center gap-4 text-[var(--ink-soft)]">
            {shop?.phone_tel && <a href={shop.phone_tel} className="hover:text-[var(--brand)]" data-testid="topbar-call">{t("contact.call")}: {shop.shop_phone}</a>}
            {shop?.whatsapp_link && <a href={shop.whatsapp_link} target="_blank" rel="noopener noreferrer" className="hover:text-[var(--brand)]" data-testid="topbar-whatsapp">{t("contact.whatsapp")}</a>}
          </div>
          <div className="flex items-center gap-4 [&_a:hover]:text-[var(--brand)] [&_button:hover]:text-[var(--brand)]">
            {account}
            {langButton}
          </div>
        </div>
      </div>

      <div className="sf-header__main bg-white border-b border-[var(--line)]">
        <div className="container-x flex items-center gap-4 py-3 md:py-4">
          <Link href="/" className="sf-header__logo flex items-center gap-2 min-w-0 shrink">
            {shop?.logo_url && (
              // fixed height and width: the logo never moves the page when it loads
              // eslint-disable-next-line @next/next/no-img-element
              <img src={shop.logo_url} alt="" width={96} height={32} className="h-8 w-16 sm:w-24 object-contain object-left shrink-0" data-testid="shop-logo" />
            )}
            <span className="font-display font-bold text-lg uppercase tracking-wider text-[#2b2b2b] truncate max-w-[9rem] sm:max-w-[16rem]" data-testid="header-name">{shopName(shop, lang)}</span>
          </Link>
          <nav className="sf-nav hidden md:flex items-center gap-4 lg:gap-6 mx-auto whitespace-nowrap" aria-label={t("nav.menu")}>{links()}</nav>
          <div className="hidden lg:block w-64">{searchBox("search-desktop")}</div>
          <div className="flex items-center gap-3 ml-auto md:ml-0">
            <span className="md:hidden">{langButton}</span>
            <button type="button" onClick={showCart} className="relative inline-flex h-11 w-11 items-center justify-center hover:text-[var(--brand)]" aria-label={t("nav.cart")} data-cart-icon data-testid="cart-link">
              <Icon d={BAG} className="h-6 w-6" />
              {count > 0 && <span className="absolute top-0.5 right-0 min-w-5 h-5 px-1 rounded-full bg-[var(--brand)] text-[var(--brand-contrast)] text-[11px] font-bold flex items-center justify-center" data-testid="cart-count" data-cart-badge>{count}</span>}
            </button>
            <button ref={opener} className="md:hidden inline-flex h-11 w-11 items-center justify-center" onClick={() => setDrawer(true)} aria-label={t("nav.menu")} aria-expanded={drawer} aria-controls="mobile-drawer" data-testid="menu-open">
              <Icon d={MENU} className="h-6 w-6" />
            </button>
          </div>
        </div>
      </div>

      {/* mobile drawer */}
      <div ref={overlay} hidden className="fixed inset-0 z-50 bg-black/40 md:hidden" onClick={close} aria-hidden="true" />
      <div
        ref={panel}
        hidden
        id="mobile-drawer"
        role="dialog"
        aria-modal="true"
        aria-label={t("nav.menu")}
        onKeyDown={onKeyDown}
        className="fixed top-0 right-0 bottom-0 z-50 w-[min(22rem,90vw)] bg-white md:hidden overflow-y-auto p-5 flex flex-col gap-5"
        data-testid="mobile-drawer"
      >
        <div className="flex items-center justify-between">
          <span className="caps text-sm">{t("nav.menu")}</span>
          <button className="inline-flex h-11 w-11 items-center justify-center" onClick={close} aria-label="Close"><Icon d={CLOSE} className="h-6 w-6" /></button>
        </div>
        {searchBox("search-mobile")}
        <nav className="sf-nav flex flex-col gap-4" aria-label={t("nav.menu")}>{links(close)}</nav>
        <div className="flex flex-col gap-3 border-t border-[var(--line)] pt-4 text-sm [&_button]:text-left">{account}</div>
        <div className="flex flex-col gap-2 border-t border-[var(--line)] pt-4 text-sm text-[var(--ink-soft)]">
          {shop?.phone_tel && <a href={shop.phone_tel}>{t("contact.call")}: {shop.shop_phone}</a>}
          {shop?.whatsapp_link && <a href={shop.whatsapp_link} target="_blank" rel="noopener noreferrer">{t("contact.whatsapp")}</a>}
        </div>
      </div>
    </header>
  );
}
