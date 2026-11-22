import type { NextConfig } from "next";

// The browser talks only to this app. Next.js forwards /api/* to the Laravel API
// (same pattern as the admin app). API_PROXY_TARGET is read at build time.
const apiTarget = (process.env.API_PROXY_TARGET || "http://127.0.0.1:8000").replace(/\/$/, "");

const isDev = process.env.NODE_ENV !== "production";

/**
 * Security headers for every page. The storefront loads nothing from other sites. 'unsafe-inline' is needed by Next.js's own inline
 * scripts and by style attributes; the dev server also needs eval and websockets for hot reload.
 * When a payment gateway is switched on, its page is reached by a normal link / redirect; if it ever needs a form post from this site,
 * add its domain to form-action (and nothing else) at that time.
 */
// Who may show this site in a frame: nobody, except the admin (its publish preview). FRAME_ANCESTORS lists the admin address(es) on a live server.
const frameAncestors = process.env.FRAME_ANCESTORS || (isDev ? "http://localhost:3000 http://127.0.0.1:3000 http://localhost:3010" : "'none'");

const csp = [
  "default-src 'self'",
  `script-src 'self' 'unsafe-inline'${isDev ? " 'unsafe-eval'" : ""}`,
  "style-src 'self' 'unsafe-inline'",
  "img-src 'self' data: blob:",
  "font-src 'self' data:",
  `connect-src 'self'${isDev ? " ws: wss:" : ""}`,
  "frame-src 'none'",
  "worker-src 'self' blob:",
  "object-src 'none'",
  "base-uri 'self'",
  "form-action 'self'",
  `frame-ancestors ${frameAncestors}`,
].join("; ");

const securityHeaders = [
  { key: "Content-Security-Policy", value: csp },
  { key: "X-Content-Type-Options", value: "nosniff" },
  { key: "Referrer-Policy", value: "strict-origin-when-cross-origin" },
  { key: "Permissions-Policy", value: "camera=(), microphone=(), geolocation=(), payment=(), usb=()" },
  ...(process.env.NEXT_PUBLIC_DEMO_MODE === "true" ? [{ key: "X-Robots-Tag", value: "noindex, nofollow" }] : []),
  ...(isDev ? [] : [{ key: "Strict-Transport-Security", value: "max-age=31536000; includeSubDomains" }]),
];

// The e2e tests run a dev server with its own output folder so it never mixes with `npm run build` (.next).
const nextConfig: NextConfig = {
  distDir: process.env.NEXT_DIST_DIR || ".next",
  poweredByHeader: false,
  // The deployable package (tools/package/build-dist.ps1) builds with NEXT_OUTPUT=standalone: a small self-contained server (only the node packages it
  // really needs). Without that variable the build is unchanged.
  ...(process.env.NEXT_OUTPUT === "standalone" ? { output: "standalone" as const, outputFileTracingRoot: __dirname } : {}),
  async headers() {
    return [{ source: "/:path*", headers: securityHeaders }];
  },
  async rewrites() {
    return [{ source: "/api/:path*", destination: `${apiTarget}/api/:path*` }];
  },
};

export default nextConfig;
