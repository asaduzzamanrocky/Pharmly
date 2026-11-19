"use client";

import Link from "next/link";
import { useRouter } from "next/navigation";
import { useState } from "react";
import { useAuth } from "@/lib/auth";
import { useCart } from "@/lib/cart";
import { useI18n } from "@/lib/i18n";

export default function Header({ shopName }: { shopName: string }) {
  const { t, lang, setLang } = useI18n();
  const { customer, logout } = useAuth();
  const { count } = useCart();
  const router = useRouter();
  const [q, setQ] = useState("");
  const [menu, setMenu] = useState(false);

  const search = (e: React.FormEvent) => {
    e.preventDefault();
    router.push(q.trim() ? `/products?search=${encodeURIComponent(q.trim())}` : "/products");
    setMenu(false);
  };

  const links = (
    <>
      <Link href="/products" onClick={() => setMenu(false)}>{t("nav.products")}</Link>
      {customer ? (
        <>
          <Link href="/orders" onClick={() => setMenu(false)}>{t("nav.orders")}</Link>
          <Link href="/account" onClick={() => setMenu(false)}>{t("nav.account")}</Link>
          <button
            onClick={async () => {
              await logout();
              setMenu(false);
              router.push("/");
            }}
          >
            {t("nav.logout")}
          </button>
        </>
      ) : (
        <>
          <Link href="/login" onClick={() => setMenu(false)}>{t("nav.login")}</Link>
          <Link href="/register" onClick={() => setMenu(false)}>{t("nav.register")}</Link>
        </>
      )}
    </>
  );

  return (
    <header className="bg-primary text-primary-foreground sticky top-0 z-30">
      <div className="max-w-6xl mx-auto px-4 py-3 flex items-center gap-3">
        <Link href="/" className="font-bold text-lg truncate max-w-[10rem] sm:max-w-none">{shopName}</Link>
        <form onSubmit={search} className="hidden md:flex flex-1 max-w-md">
          <input
            value={q}
            onChange={(e) => setQ(e.target.value)}
            placeholder={t("search.placeholder")}
            aria-label={t("search.placeholder")}
            className="w-full rounded-lg px-3 py-2 text-sm text-foreground bg-white"
          />
        </form>
        <nav className="hidden md:flex items-center gap-4 text-sm ml-auto [&_a:hover]:underline">{links}</nav>
        <div className="flex items-center gap-2 ml-auto md:ml-2">
          <button
            onClick={() => setLang(lang === "en" ? "bn" : "en")}
            className="rounded-md border border-white/30 px-2 py-1 text-xs"
            aria-label={t("nav.switchLang")}
          >
            {lang === "en" ? "বাংলা" : "English"}
          </button>
          <Link href="/cart" className="relative rounded-md bg-accent text-accent-foreground px-3 py-1.5 text-sm font-semibold" aria-label={t("nav.cart")}>
            {t("nav.cart")}
            {count > 0 && <span className="ml-1.5 rounded-full bg-primary text-primary-foreground px-1.5 text-xs">{count}</span>}
          </Link>
          <button className="md:hidden rounded-md border border-white/30 px-2 py-1 text-sm" onClick={() => setMenu((m) => !m)} aria-label={t("nav.menu")}>
            {menu ? "✕" : "☰"}
          </button>
        </div>
      </div>
      {menu && (
        <div className="md:hidden border-t border-white/15 px-4 pb-4 pt-3 space-y-3">
          <form onSubmit={search}>
            <input
              value={q}
              onChange={(e) => setQ(e.target.value)}
              placeholder={t("search.placeholder")}
              className="w-full rounded-lg px-3 py-2 text-sm text-foreground bg-white"
            />
          </form>
          <nav className="flex flex-col gap-3 text-sm [&_button]:text-left">{links}</nav>
        </div>
      )}
    </header>
  );
}
