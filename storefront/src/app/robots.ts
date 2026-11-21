import type { MetadataRoute } from "next";
import { siteUrl } from "@/lib/site";

export default function robots(): MetadataRoute.Robots {
  return {
    rules: {
      userAgent: "*",
      allow: "/",
      disallow: ["/api/", "/cart", "/checkout", "/orders", "/account", "/login", "/register", "/verify", "/forgot", "/track", "/request"],
    },
    sitemap: `${siteUrl()}/sitemap.xml`,
  };
}
