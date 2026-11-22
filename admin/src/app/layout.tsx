import DemoBanner from "@/components/demo/DemoBanner";
import { withBase } from "@/lib/basePath";
import type { Metadata, Viewport } from "next";
import { Plus_Jakarta_Sans } from "next/font/google";
import "./globals.css";
import { Toaster } from "sonner";
import ThemeProvider from "@/components/providers/ThemeProvider";

const plusJakarta = Plus_Jakarta_Sans({
  variable: "--font-plus-jakarta",
  subsets: ["latin"],
  weight: ["300", "400", "500", "600", "700", "800"],
});

export const metadata: Metadata = {
  title: {
    default: "PharmaFlow — Pharmacy Inventory Management Dashboard",
    template: "%s | PharmaFlow",
  },
  description:
    "Professional pharmacy inventory management admin dashboard. Manage medicines, sales, purchases, prescriptions, customers, staff, and financial reports — all in one place.",
  keywords: [
    "pharmacy management",
    "pharmacy dashboard",
    "inventory management",
    "medicine stock",
    "point of sale",
    "POS system",
    "pharmacy software",
    "drug store management",
    "prescription tracking",
    "pharmacy billing",
    "stock management",
    "expiry tracking",
    "pharmacy admin panel",
  ],
  authors: [{ name: "PharmaFlow" }],
  creator: "PharmaFlow",
  publisher: "PharmaFlow",
  metadataBase: new URL("https://pharmaly.com"),
  openGraph: {
    type: "website",
    locale: "en_US",
    url: "https://pharmaly.com",
    siteName: "PharmaFlow",
    title: "PharmaFlow — Pharmacy Inventory Management Dashboard",
    description:
      "Professional pharmacy inventory management admin dashboard. Manage medicines, sales, purchases, prescriptions, customers, staff, and financial reports.",
    images: [
      {
        url: withBase("/img/og-image.png"),
        width: 1200,
        height: 630,
        alt: "PharmaFlow Dashboard Preview",
      },
    ],
  },
  twitter: {
    card: "summary_large_image",
    title: "PharmaFlow — Pharmacy Inventory Management Dashboard",
    description:
      "Professional pharmacy inventory management admin dashboard. Manage medicines, sales, purchases, prescriptions, and more.",
    images: [withBase("/img/og-image.png")],
  },
  // A private back office: no search engine may index it (also see app/robots.ts).
  robots: { index: false, follow: false, nocache: true },
  manifest: withBase("/manifest.json"),
  icons: {
    icon: withBase("/favicon.ico"),
    shortcut: withBase("/img/favicon-16x16.png"),
    apple: withBase("/img/apple-touch-icon.png"),
  },
};

export const viewport: Viewport = {
  width: "device-width",
  initialScale: 1,
  maximumScale: 5,
  themeColor: [
    { media: "(prefers-color-scheme: light)", color: "#F6F7F6" },
    { media: "(prefers-color-scheme: dark)", color: "#0F1414" },
  ],
};

export default function RootLayout({
  children,
}: {
  children: React.ReactNode;
}) {
  return (
    <html lang="en" className={`${plusJakarta.variable} h-full`} suppressHydrationWarning>
      <head>
      </head>
      <body className="min-h-full">
        <DemoBanner />
        <ThemeProvider>
          {children}
        </ThemeProvider>
        <Toaster position="top-right" richColors closeButton />
      </body>
    </html>
  );
}
