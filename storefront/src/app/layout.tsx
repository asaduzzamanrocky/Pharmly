import type { Metadata, Viewport } from "next";
import { cookies } from "next/headers";
import "./globals.css";
import { AuthProvider } from "@/lib/auth";
import { CartProvider } from "@/lib/cart";
import { I18nProvider, type Lang } from "@/lib/i18n";
import { serverGet } from "@/lib/api";
import type { PageLink, ShopSettings } from "@/lib/types";
import Header from "@/components/Header";
import Footer from "@/components/Footer";
import { shopName } from "@/lib/shop";
import { siteUrl } from "@/lib/site";

export const viewport: Viewport = { width: "device-width", initialScale: 1, themeColor: "#003032" };

export async function generateMetadata(): Promise<Metadata> {
  const shop = await serverGet<ShopSettings>("settings");
  const jar = await cookies();
  const name = shopName(shop, jar.get("lang")?.value === "bn" ? "bn" : "en");
  return {
    title: { default: `${name} - Online pharmacy`, template: `%s | ${name}` },
    icons: shop?.favicon_url ? { icon: shop.favicon_url } : undefined,
    description: "Order genuine medicines online from a licensed pharmacy and get them delivered to your door.",
    metadataBase: new URL(siteUrl()),
    openGraph: { siteName: name, type: "website", locale: jar.get("lang")?.value === "bn" ? "bn_BD" : "en_BD" },
    twitter: { card: "summary_large_image" },
  };
}

export default async function RootLayout({ children }: { children: React.ReactNode }) {
  const jar = await cookies();
  const lang: Lang = jar.get("lang")?.value === "bn" ? "bn" : "en";
  const shop = await serverGet<ShopSettings>("settings");
  const pages = (await serverGet<PageLink[]>("pages", undefined, lang)) ?? [];

  return (
    <html lang={lang}>
      <body className="min-h-screen flex flex-col antialiased">
        <I18nProvider initial={lang}>
          <AuthProvider>
            <CartProvider>
              <Header shop={shop} />
              <main className="flex-1 w-full max-w-6xl mx-auto px-4 py-5">{children}</main>
              <Footer shop={shop} pages={pages} />
            </CartProvider>
          </AuthProvider>
        </I18nProvider>
      </body>
    </html>
  );
}
