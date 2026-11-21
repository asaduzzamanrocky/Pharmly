/** The public address of this site (NEXT_PUBLIC_SITE_URL), without a trailing slash. Used for canonical links, the sitemap and share cards. */
export function siteUrl(): string {
  return (process.env.NEXT_PUBLIC_SITE_URL || "http://localhost:3001").replace(/\/$/, "");
}
