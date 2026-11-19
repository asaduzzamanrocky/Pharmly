import type { NextConfig } from "next";

// The browser talks only to this app. Next.js forwards /api/* to the Laravel API
// (same pattern as the admin app). API_PROXY_TARGET is read at build time.
const apiTarget = (process.env.API_PROXY_TARGET || "http://127.0.0.1:8000").replace(/\/$/, "");

// The e2e tests run a dev server with its own output folder so it never mixes with `npm run build` (.next).
const nextConfig: NextConfig = {
  distDir: process.env.NEXT_DIST_DIR || ".next",
  async rewrites() {
    return [{ source: "/api/:path*", destination: `${apiTarget}/api/:path*` }];
  },
};

export default nextConfig;
