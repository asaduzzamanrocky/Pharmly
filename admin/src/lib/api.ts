import { appPath, withBase } from "@/lib/basePath";
// Single API client for the Laravel backend.
// Requests go to the same origin (/api, /sanctum) and are proxied by Next.js.

export class ApiError extends Error {
  status: number;
  errors: Record<string, string[]>;
  /** The whole error body (for answers that carry more than messages, e.g. a list of close matches). */
  data: Record<string, unknown>;

  constructor(status: number, message: string, errors: Record<string, string[]> = {}, data: Record<string, unknown> = {}) {
    super(message);
    this.status = status;
    this.errors = errors;
    this.data = data;
  }

  /** First validation message for a field, if any. */
  field(name: string): string | undefined {
    return this.errors[name]?.[0];
  }
}

export interface Paginated<T> {
  data: T[];
  current_page: number;
  last_page: number;
  per_page: number;
  total: number;
  from: number | null;
  to: number | null;
  /** Extra figures some endpoints add next to the page (e.g. /api/stock). */
  summary?: unknown;
}

function readCookie(name: string): string | null {
  if (typeof document === "undefined") return null;
  const match = document.cookie.split("; ").find((c) => c.startsWith(name + "="));
  return match ? decodeURIComponent(match.split("=").slice(1).join("=")) : null;
}

let csrfReady = false;

async function ensureCsrfCookie(force = false) {
  if (csrfReady && !force && readCookie("XSRF-TOKEN")) return;
  await fetch("/sanctum/csrf-cookie", { credentials: "include" });
  csrfReady = true;
}

type Query = Record<string, string | number | boolean | null | undefined>;

function buildUrl(path: string, query?: Query) {
  const url = path.startsWith("/") ? path : `/api/${path}`;
  if (!query) return url;
  const params = new URLSearchParams();
  for (const [key, value] of Object.entries(query)) {
    if (value === undefined || value === null || value === "") continue;
    params.set(key, typeof value === "boolean" ? (value ? "1" : "0") : String(value));
  }
  const qs = params.toString();
  return qs ? `${url}?${qs}` : url;
}

async function request<T>(method: string, path: string, body?: unknown, query?: Query, retry = true): Promise<T> {
  const unsafe = method !== "GET";
  if (unsafe) await ensureCsrfCookie();

  const headers: Record<string, string> = {
    Accept: "application/json",
    "X-Requested-With": "XMLHttpRequest",
  };
  const isForm = typeof FormData !== "undefined" && body instanceof FormData;
  // A FormData body (file upload) gets its multipart Content-Type from the browser.
  if (body !== undefined && !isForm) headers["Content-Type"] = "application/json";
  const xsrf = readCookie("XSRF-TOKEN");
  if (xsrf) headers["X-XSRF-TOKEN"] = xsrf;
  // An Admin may work in another branch or in all of them (chosen in the header; the API ignores it for everyone else).
  try {
    const branch = typeof localStorage !== "undefined" ? localStorage.getItem("pf_branch") : null;
    if (branch) headers["X-Branch-Id"] = branch;
  } catch {
    /* private mode */
  }

  let res: Response;
  try {
    res = await fetch(buildUrl(path, query), {
      method,
      credentials: "include",
      headers,
      body: body === undefined ? undefined : isForm ? (body as FormData) : JSON.stringify(body),
    });
  } catch {
    throw new ApiError(0, "Cannot reach the API. Is `php artisan serve` running?");
  }

  // CSRF token expired: refresh it once and retry.
  if (res.status === 419 && retry) {
    await ensureCsrfCookie(true);
    return request<T>(method, path, body, query, false);
  }

  const text = await res.text();
  const data = text ? safeJson(text) : null;

  if (!res.ok) {
    const body = (data && typeof data === "object" ? data : {}) as { message?: unknown; errors?: Record<string, string[]> };
    const fallback =
      res.status >= 500 ? "Server error. Check the Laravel log (api/storage/logs)." : `Request failed (${res.status})`;
    const message = typeof body.message === "string" && body.message ? body.message : fallback;
    // Signed out by the server (idle timeout or a switched-off account): back to the login page.
    if (res.status === 401 && typeof window !== "undefined" && !path.includes("/auth/login") && !appPath(window.location.pathname).startsWith("/login")) {
      // eslint-disable-next-line @next/next/no-location-assign-relative-destination -- plain module, no router here; a full reload also clears stale state
      window.location.href = `${withBase("/login")}?next=${encodeURIComponent(appPath(window.location.pathname))}`;
    }
    throw new ApiError(res.status, message, body.errors ?? {}, body as Record<string, unknown>);
  }

  return data as T;
}

function safeJson(text: string): unknown {
  try {
    return JSON.parse(text);
  } catch {
    return null;
  }
}

export const api = {
  get: <T>(path: string, query?: Query) => request<T>("GET", path, undefined, query),
  post: <T>(path: string, body?: unknown) => request<T>("POST", path, body),
  put: <T>(path: string, body?: unknown) => request<T>("PUT", path, body),
  delete: <T>(path: string) => request<T>("DELETE", path),
};

// ---- Auth ----

export interface AuthUser {
  id: number;
  name: string;
  email: string;
  roles: string[];
  branch?: { id: number; name: string } | null;
  /** An Admin gave a temporary password: it must be replaced before anything else works. */
  must_change_password?: boolean;
}

export async function login(email: string, password: string): Promise<AuthUser> {
  await ensureCsrfCookie(true);
  const res = await api.post<{ user: AuthUser }>("/api/auth/login", { email, password });
  return res.user;
}

export async function logout(): Promise<void> {
  try {
    await api.post("/api/auth/logout");
  } finally {
    csrfReady = false;
  }
}

export function currentUser(): Promise<AuthUser> {
  return api.get<AuthUser>("/api/user");
}

// ---- Catalogue types (match the Laravel models) ----

export interface Brand {
  id: number;
  name: string;
  country_of_origin: string | null;
  created_at?: string;
}

export interface Category {
  id: number;
  name: string;
  parent_id: number | null;
  parent?: Category | null;
  created_at?: string;
}

export interface Unit {
  id: number;
  name: string;
  abbreviation: string;
  created_at?: string;
}

export interface Supplier {
  id: number;
  name: string;
  contact_person: string | null;
  phone: string | null;
  email: string | null;
  address: string | null;
  is_active: boolean;
  created_at?: string;
}

export interface Medicine {
  id: number;
  name: string;
  generic_name: string | null;
  brand_id: number | null;
  category_id: number | null;
  dosage_form: string;
  strength: string;
  unit_id: number;
  barcode: string | null;
  requires_prescription: boolean;
  is_controlled: boolean;
  mrp: string;
  selling_price: string;
  tax_rate: string;
  reorder_level: number;
  units_per_strip: number;
  strips_per_box: number;
  is_online: boolean;
  is_active: boolean;
  short_description?: string | null;
  pack_details?: string | null;
  storage_note?: string | null;
  brand?: Brand | null;
  category?: Category | null;
  unit?: Unit | null;
}

export interface DrugClass {
  id: number;
  name: string;
  generics_count?: number;
  created_at?: string;
}

export interface Generic {
  id: number;
  name: string;
  drug_class_id: number | null;
  drug_class?: DrugClass | null;
  medicines_count?: number;
  created_at?: string;
}

/** Credit limit figures (baki khata). `remaining` is null while the Admin has switched limits off. */
export interface CustomerCredit {
  enabled: boolean;
  /** The customer's own limit; 0 = the shop default applies. */
  credit_limit: string;
  effective_limit: string;
  owed: string;
  remaining: string | null;
}

export interface Customer {
  id: number;
  name: string;
  phone: string;
  address: string | null;
  sales_count?: number;
  credit?: CustomerCredit;
  created_at?: string;
}

export interface Doctor {
  id: number;
  name: string;
  registration_no: string;
  phone: string | null;
  speciality: string | null;
  created_at?: string;
}
