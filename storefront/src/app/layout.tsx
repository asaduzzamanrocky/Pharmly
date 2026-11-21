import type { Metadata, Viewport } from "next";
import { cookies } from "next/headers";
import "./globals.css";
import { AuthProvider } from "@/lib/auth";
import { CartProvider } from "@/lib/cart";
import { I18nProvider, type Lang } from "@/lib/i18n";
import { serverGet } from "@/lib/api";
import { loadConfig } from "@/lib/config";
import type { ShopSettings } from "@/lib/types";
import Header from "@/components/Header";
import Footer from "@/components/Footer";
import AnnouncementBar from "@/components/AnnouncementBar";
import PreviewBanner from "@/components/PreviewBanner";
import { shopName } from "@/lib/shop";
import { siteUrl } from "@/lib/site";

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
    ...(preview ? { robots: { index: false, follow: false } } : {}),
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
    "--primary": brand_color,
    "--accent": accent_color,
    "--accent-foreground": brand_color,
    "--btn-radius": button_style === "square" ? "0.125rem" : "0.5rem",
    fontSize: `${Math.round(Math.max(0.9, Math.min(1.15, font_scale)) * 100)}%`,
  } as React.CSSProperties;

  return (
    <html lang={lang} style={style} data-button={button_style}>
      <body className="min-h-screen flex flex-col antialiased">
        <I18nProvider initial={lang}>
          <AuthProvider>
            <CartProvider>
              {preview && <PreviewBanner />}
              {announcement && announcement.type === "announcement" && <AnnouncementBar text={announcement.text} link={announcement.link} />}
              <Header shop={shop} menu={config.menus.header} />
              <main className="flex-1 w-full max-w-6xl mx-auto px-4 py-5">{children}</main>
              <Footer shop={shop} menu={config.menus.footer} />
            </CartProvider>
          </AuthProvider>
        </I18nProvider>
      </body>
    </html>
  );
}
