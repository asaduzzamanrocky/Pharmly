import type { NextConfig } from "next";

// The browser only ever talks to the Next.js app (localhost:3000).
// Next.js forwards /api/* and /sanctum/* to the Laravel API, so the
// session cookie stays "same-origin" and Sanctum's cookie login works.
const apiTarget = (process.env.API_PROXY_TARGET || "http://127.0.0.1:8000").replace(/\/$/, "");

// The e2e tests run a dev server with its own output folder so it never mixes with `npm run build` (.next).
const nextConfig: NextConfig = {
  distDir: process.env.NEXT_DIST_DIR || ".next",
  async rewrites() {
    return [
      { source: "/api/:path*", destination: `${apiTarget}/api/:path*` },
      { source: "/sanctum/:path*", destination: `${apiTarget}/sanctum/:path*` },
    ];
  },
};

export default nextConfig;
