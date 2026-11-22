/**
 * The admin can be served under a path (the client demo serves it at /admin behind one reverse proxy). Set NEXT_PUBLIC_BASE_PATH at build time
 * (for example "/admin"); empty by default, so normal use is unchanged. Next.js adds the base path to its own links, routes and assets, but NOT to
 * plain strings: a hard redirect (window.location), a raw <a href>, an <img src> or a metadata URL needs `withBase`.
 */
export const BASE_PATH = (process.env.NEXT_PUBLIC_BASE_PATH ?? "").replace(/\/$/, "");

/** "/dashboard" becomes "/admin/dashboard" when the base path is "/admin". Absolute http(s) addresses and API paths ("/api/...") are left alone. */
export function withBase(path: string): string {
  if (!BASE_PATH || !path.startsWith("/") || path.startsWith("//") || path.startsWith("/api/") || path.startsWith("/sanctum/")) return path;
  return path.startsWith(`${BASE_PATH}/`) || path === BASE_PATH ? path : `${BASE_PATH}${path}`;
}

/** The path of the browser address without the base path ("/admin/login" becomes "/login"). */
export function appPath(pathname: string): string {
  return BASE_PATH && pathname.startsWith(BASE_PATH) ? pathname.slice(BASE_PATH.length) || "/" : pathname;
}
