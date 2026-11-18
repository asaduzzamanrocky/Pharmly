import type { MetadataRoute } from "next";

export default function robots(): MetadataRoute.Robots {
  const base = (process.env.NEXT_PUBLIC_SITE_URL || "http://localhost:3001").replace(/\/$/, "");
  return {
    rules: { userAgent: "*", allow: "/", disallow: ["/cart", "/checkout", "/orders", "/account", "/login", "/register", "/verify", "/forgot"] },
    sitemap: `${base}/sitemap.xml`,
  };
}
