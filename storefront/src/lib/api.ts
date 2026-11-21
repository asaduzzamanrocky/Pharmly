// API client for the Laravel store API. Browser calls go to the same origin (/api, proxied by Next.js);
// server components call the API directly (API_URL).

export class ApiError extends Error {
  status: number;
  errors: Record<string, string[]>;
  /** Machine-readable reason some endpoints add, e.g. "phone_not_verified". */
  code?: string;
  constructor(status: number, message: string, errors: Record<string, string[]> = {}, code?: string) {
    super(message);
    this.status = status;
    this.errors = errors;
    this.code = code;
  }
}

const TOKEN_KEY = "pf_token";

export function getToken(): string | null {
  try {
    return localStorage.getItem(TOKEN_KEY);
  } catch {
    return null;
  }
}

export function setToken(token: string | null) {
  try {
    if (token) localStorage.setItem(TOKEN_KEY, token);
    else localStorage.removeItem(TOKEN_KEY);
  } catch {
    /* private mode: the login just will not persist */
  }
}

type Query = Record<string, string | number | null | undefined>;

async function call<T>(method: string, path: string, body?: unknown, query?: Query): Promise<T> {
  const params = new URLSearchParams();
  for (const [k, v] of Object.entries(query ?? {})) if (v !== undefined && v !== null && v !== "") params.set(k, String(v));
  const url = `/api/store/${path}${params.toString() ? `?${params}` : ""}`;

  const headers: Record<string, string> = { Accept: "application/json" };
  // The language of the texts the API sends back (guests; a signed-in customer's saved language wins on the server).
  const lang = typeof document !== "undefined" ? /(?:^|; )lang=(bn|en)/.exec(document.cookie)?.[1] : undefined;
  if (lang) headers["X-Language"] = lang;
  const token = getToken();
  if (token) headers.Authorization = `Bearer ${token}`;
  const isForm = typeof FormData !== "undefined" && body instanceof FormData;
  if (body !== undefined && !isForm) headers["Content-Type"] = "application/json";

  let res: Response;
  try {
    res = await fetch(url, { method, headers, body: body === undefined ? undefined : isForm ? (body as FormData) : JSON.stringify(body) });
  } catch {
    throw new ApiError(0, "Cannot reach the shop. Check your connection and try again.");
  }

  if (res.status === 204) return undefined as T;
  const data = await res.json().catch(() => null);
  if (!res.ok) {
    const errors = (data?.errors ?? {}) as Record<string, string[]>;
    const first = Object.values(errors)[0]?.[0];
    throw new ApiError(res.status, first ?? data?.message ?? "Something went wrong.", errors, data?.code);
  }
  return data as T;
}

/** Open the invoice PDF of an order in a new tab (the login token is sent, so a plain link would not work). */
export async function openInvoice(orderNo: string): Promise<void> {
  const token = getToken();
  let res: Response;
  try {
    res = await fetch(`/api/store/orders/${encodeURIComponent(orderNo)}/invoice`, { headers: token ? { Authorization: `Bearer ${token}`, Accept: "application/pdf" } : { Accept: "application/pdf" } });
  } catch {
    throw new ApiError(0, "Cannot reach the shop. Check your connection and try again.");
  }
  if (!res.ok) throw new ApiError(res.status, "The invoice is not available.");
  const url = URL.createObjectURL(await res.blob());
  window.open(url, "_blank", "noopener");
  setTimeout(() => URL.revokeObjectURL(url), 60_000);
}

export const api = {
  get: <T>(path: string, query?: Query) => call<T>("GET", path, undefined, query),
  post: <T>(path: string, body?: unknown) => call<T>("POST", path, body ?? {}),
  put: <T>(path: string, body?: unknown) => call<T>("PUT", path, body ?? {}),
  delete: <T>(path: string) => call<T>("DELETE", path),
};

/** For server components (SEO pages): read a public endpoint straight from Laravel. */
export async function serverGet<T>(path: string, query?: Query, lang?: "en" | "bn", opts?: { tags?: string[]; noStore?: boolean }): Promise<T | null> {
  const base = (process.env.API_URL || process.env.API_PROXY_TARGET || "http://127.0.0.1:8000").replace(/\/$/, "");
  const params = new URLSearchParams();
  for (const [k, v] of Object.entries(query ?? {})) if (v !== undefined && v !== null && v !== "") params.set(k, String(v));
  try {
    const res = await fetch(`${base}/api/store/${path}${params.toString() ? `?${params}` : ""}`, {
      headers: { Accept: "application/json", ...(lang ? { "X-Language": lang } : {}) },
      ...(opts?.noStore ? { cache: "no-store" as const } : { next: { revalidate: 10, ...(opts?.tags ? { tags: opts.tags } : {}) } }),
    });
    return res.ok ? ((await res.json()) as T) : null;
  } catch {
    return null;
  }
}
