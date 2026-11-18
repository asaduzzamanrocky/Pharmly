import type { Metadata, Viewport } from "next";
import { cookies } from "next/headers";
import "./globals.css";
import { AuthProvider } from "@/lib/auth";
import { CartProvider } from "@/lib/cart";
import { I18nProvider, type Lang } from "@/lib/i18n";
import { serverGet } from "@/lib/api";
import type { ShopSettings } from "@/lib/types";
import Header from "@/components/Header";
import Footer from "@/components/Footer";

export const viewport: Viewport = { width: "device-width", initialScale: 1, themeColor: "#003032" };

export async function generateMetadata(): Promise<Metadata> {
  const shop = await serverGet<ShopSettings>("settings");
  const name = shop?.shop_name || "PharmaFlow Pharmacy";
  return {
    title: { default: `${name} - Online pharmacy`, template: `%s | ${name}` },
    description: "Order genuine medicines online from a licensed pharmacy and get them delivered to your door.",
    metadataBase: new URL(process.env.NEXT_PUBLIC_SITE_URL || "http://localhost:3001"),
  };
}

export default async function RootLayout({ children }: { children: React.ReactNode }) {
  const jar = await cookies();
  const lang: Lang = jar.get("lang")?.value === "bn" ? "bn" : "en";
  const shop = await serverGet<ShopSettings>("settings");

  return (
    <html lang={lang}>
      <body className="min-h-screen flex flex-col antialiased">
        <I18nProvider initial={lang}>
          <AuthProvider>
            <CartProvider>
              <Header shopName={shop?.shop_name || "PharmaFlow Pharmacy"} />
              <main className="flex-1 w-full max-w-6xl mx-auto px-4 py-5">{children}</main>
              <Footer shop={shop} />
            </CartProvider>
          </AuthProvider>
        </I18nProvider>
      </body>
    </html>
  );
}
