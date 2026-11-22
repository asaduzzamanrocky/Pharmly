/** The public address of this site (NEXT_PUBLIC_SITE_URL), without a trailing slash. Used for canonical links, the sitemap and share cards. */
export function siteUrl(): string {
  // SITE_URL (read at run time on the server) wins: the client demo only learns its public address when it starts.
  return (process.env.SITE_URL || process.env.NEXT_PUBLIC_SITE_URL || "http://localhost:3001").replace(/\/$/, "");
}
