import type { Metadata, Viewport } from "next";
import { cookies } from "next/headers";
import localFont from "next/font/local";
import "./globals.css";
import { AuthProvider } from "@/lib/auth";
import { CartProvider } from "@/lib/cart";
import { I18nProvider, type Lang } from "@/lib/i18n";
import { serverGet } from "@/lib/api";
import { loadConfig } from "@/lib/config";
import type { ShopSettings } from "@/lib/types";
import Header from "@/components/Header";
import Footer from "@/components/Footer";
import MotionLoader from "@/components/motion/MotionLoader";
import MobileBar from "@/components/MobileBar";
import { CartDrawerProvider } from "@/components/CartDrawer";
import { ThemeConfigProvider } from "@/lib/themeConfig";
import { shopName } from "@/lib/shop";
import { siteUrl } from "@/lib/site";
import DemoBanner, { DEMO_MODE } from "@/components/DemoBanner";

// Self-hosted fonts (files from the npm packages, copied into the build by next/font): no call to Google at run time, which also fits the CSP.
const montserrat = localFont({
  src: "../../node_modules/@fontsource-variable/montserrat/files/montserrat-latin-wght-normal.woff2",
  weight: "100 900",
  variable: "--font-montserrat",
  display: "swap",
  fallback: ["system-ui", "Segoe UI", "sans-serif"],
});
// Hind Siliguri only for Bangla letters; Latin text uses Montserrat.
const hind = localFont({
  src: [
    { path: "../../node_modules/@fontsource/hind-siliguri/files/hind-siliguri-bengali-400-normal.woff2", weight: "400" },
    { path: "../../node_modules/@fontsource/hind-siliguri/files/hind-siliguri-bengali-600-normal.woff2", weight: "600" },
    { path: "../../node_modules/@fontsource/hind-siliguri/files/hind-siliguri-bengali-700-normal.woff2", weight: "700" },
  ],
  variable: "--font-hind",
  display: "swap",
  preload: false,
  declarations: [{ prop: "unicode-range", value: "U+0951-0952,U+0964-0965,U+0980-09F2,U+09F4-09FE,U+1CD0,U+1CD2,U+1CD5-1CD6,U+1CD8,U+1CE1,U+1CEA,U+1CED,U+1CF2,U+1CF5-1CF7,U+200C-200D,U+20B9,U+25CC" }],
  fallback: ["Nirmala UI", "sans-serif"],
});

const DEFAULT_DESCRIPTION = "Order genuine medicines online from a licensed pharmacy and get them delivered to your door.";

async function currentLang(): Promise<Lang> {
  return (await cookies()).get("lang")?.value === "bn" ? "bn" : "en";
}

export async function generateViewport(): Promise<Viewport> {
  const { config } = await loadConfig(await currentLang());
  return { width: "device-width", initialScale: 1, themeColor: config.theme.brand_color };
}

export async function generateMetadata(): Promise<Metadata> {
  const lang = await currentLang();
  const shop = await serverGet<ShopSettings>("settings");
  const { config, preview } = await loadConfig(lang);
  const name = shopName(shop, lang);
  const share = config.seo.share_image;
  return {
    // The default title and description come from Theme and sharing in the admin; pages with their own title and description override them.
    title: { default: config.seo.title || `${name} - Online pharmacy`, template: `%s | ${name}` },
    icons: shop?.favicon_url ? { icon: shop.favicon_url } : undefined,
    description: config.seo.description || DEFAULT_DESCRIPTION,
    metadataBase: new URL(siteUrl()),
    openGraph: { siteName: name, type: "website", locale: lang === "bn" ? "bn_BD" : "en_BD", ...(share ? { images: [{ url: share.src, width: share.width, height: share.height, alt: share.alt }] } : {}) },
    twitter: { card: "summary_large_image" },
    // a preview of the draft is never offered to search engines
    // (the client demo is never indexed either)
    ...(preview || DEMO_MODE ? { robots: { index: false, follow: false } } : {}),
  };
}

export default async function RootLayout({ children }: { children: React.ReactNode }) {
  const lang = await currentLang();
  const shop = await serverGet<ShopSettings>("settings");
  const { config, preview } = await loadConfig(lang);
  const announcement = config.sections.find((s) => s.type === "announcement");
  const { brand_color, accent_color, button_style, font_scale } = config.theme;

  // Colours come from the config as #rrggbb (checked by the API and again here); they only set CSS variables.
  const style = {
    "--brand": brand_color,
    "--accent": accent_color,
    "--btn-radius": button_style === "square" ? "0.125rem" : "0.5rem",
    fontSize: `${Math.round(Math.max(0.9, Math.min(1.15, font_scale)) * 100)}%`,
  } as React.CSSProperties;

  return (
    <html lang={lang} style={style} data-button={button_style} className={`${montserrat.variable} ${hind.variable}`}>
      <head>
        {/* the heading font of the first screen (Bold only) */}
        <link rel="preload" href="/fonts/hidophin/Hidophin-Bold.woff2" as="font" type="font/woff2" crossOrigin="anonymous" />
      </head>
      <body className="min-h-screen flex flex-col antialiased">
        <DemoBanner />
        <I18nProvider initial={lang}>
          <AuthProvider>
            <CartProvider>
             <ThemeConfigProvider value={{ animation: config.theme.animation ?? "none", placeholders: config.placeholders }}>
              <CartDrawerProvider>
              <Header shop={shop} menu={config.menus.header} preview={preview} announcement={announcement && announcement.type === "announcement" ? { text: announcement.text, link: announcement.link } : null} />
              <main className="flex-1 w-full container-x py-6 pb-24 md:pb-6">{children}</main>
              <Footer shop={shop} menu={config.menus.footer} />
              <MobileBar />
              <MotionLoader />
              </CartDrawerProvider>
             </ThemeConfigProvider>
            </CartProvider>
          </AuthProvider>
        </I18nProvider>
      </body>
    </html>
  );
}
