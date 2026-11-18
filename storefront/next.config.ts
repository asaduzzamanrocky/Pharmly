import type { NextConfig } from "next";

// The browser talks only to this app. Next.js forwards /api/* to the Laravel API
// (same pattern as the admin app). API_PROXY_TARGET is read at build time.
const apiTarget = (process.env.API_PROXY_TARGET || "http://127.0.0.1:8000").replace(/\/$/, "");

const nextConfig: NextConfig = {
  async rewrites() {
    return [{ source: "/api/:path*", destination: `${apiTarget}/api/:path*` }];
  },
};

export default nextConfig;
