import type { NextConfig } from "next";

// The browser only ever talks to the Next.js app (localhost:3000).
// Next.js forwards /api/* and /sanctum/* to the Laravel API, so the
// session cookie stays "same-origin" and Sanctum's cookie login works.
const apiTarget = (process.env.API_PROXY_TARGET || "http://127.0.0.1:8000").replace(/\/$/, "");

const isDev = process.env.NODE_ENV !== "production";

/**
 * Security headers for every page. The admin loads nothing from other sites, so everything is 'self'.
 * 'unsafe-inline' is needed by Next.js's own inline scripts and by Tailwind / React style attributes (a nonce-based policy would
 * need a middleware on every request); the dev server also needs eval and websockets for hot reload.
 * Receipts and PDFs open from blob: / about:blank windows of this origin, so blob: is allowed for frames and images.
 */
const csp = [
  "default-src 'self'",
  `script-src 'self' 'unsafe-inline'${isDev ? " 'unsafe-eval'" : ""}`,
  "style-src 'self' 'unsafe-inline'",
  "img-src 'self' data: blob:",
  "font-src 'self' data:",
  `connect-src 'self'${isDev ? " ws: wss:" : ""}`,
  "frame-src 'self' blob:",
  "worker-src 'self' blob:",
  "object-src 'none'",
  "base-uri 'self'",
  "form-action 'self'",
  "frame-ancestors 'none'",
].join("; ");

const securityHeaders = [
  { key: "Content-Security-Policy", value: csp },
  { key: "X-Content-Type-Options", value: "nosniff" },
  { key: "X-Frame-Options", value: "DENY" },
  { key: "Referrer-Policy", value: "strict-origin-when-cross-origin" },
  { key: "Permissions-Policy", value: "camera=(), microphone=(), geolocation=(), payment=(), usb=()" },
  ...(process.env.NEXT_PUBLIC_DEMO_MODE === "true" ? [{ key: "X-Robots-Tag", value: "noindex, nofollow" }] : []),
  ...(isDev ? [] : [{ key: "Strict-Transport-Security", value: "max-age=31536000; includeSubDomains" }]),
];

// The e2e tests run a dev server with its own output folder so it never mixes with `npm run build` (.next).
// The client demo serves the admin under /admin behind one reverse proxy (NEXT_PUBLIC_BASE_PATH=/admin at build time). Empty = unchanged.
const basePath = (process.env.NEXT_PUBLIC_BASE_PATH || "").replace(/\/$/, "");

const nextConfig: NextConfig = {
  distDir: process.env.NEXT_DIST_DIR || ".next",
  ...(basePath ? { basePath } : {}),
  // The deployable package (tools/package/build-dist.ps1) builds with NEXT_OUTPUT=standalone: a small self-contained server (only the node packages it
  // really needs). Without that variable the build is unchanged.
  ...(process.env.NEXT_OUTPUT === "standalone" ? { output: "standalone" as const, outputFileTracingRoot: __dirname } : {}),
  poweredByHeader: false,
  async headers() {
    return [{ source: "/:path*", headers: securityHeaders }];
  },
  async rewrites() {
    return [
      { source: "/api/:path*", destination: `${apiTarget}/api/:path*` },
      { source: "/sanctum/:path*", destination: `${apiTarget}/sanctum/:path*` },
    ];
  },
};

export default nextConfig;
