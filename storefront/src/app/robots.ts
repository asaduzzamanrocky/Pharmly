import type { MetadataRoute } from "next";
import { siteUrl } from "@/lib/site";

export default function robots(): MetadataRoute.Robots {
  // The client demo: nothing is indexed, nothing is allowed.
  if (process.env.NEXT_PUBLIC_DEMO_MODE === "true") return { rules: { userAgent: "*", disallow: "/" } };

  return {
    rules: {
      userAgent: "*",
      allow: "/",
      disallow: ["/api/", "/cart", "/checkout", "/orders", "/account", "/login", "/register", "/verify", "/forgot", "/track", "/request", "/preview", "/preview-exit", "/revalidate"],
    },
    sitemap: `${siteUrl()}/sitemap.xml`,
  };
}
