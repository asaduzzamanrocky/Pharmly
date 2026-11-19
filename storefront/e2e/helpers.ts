import { readFileSync } from "node:fs";
import path from "node:path";
import { expect, type APIRequestContext, type Page } from "@playwright/test";

export const API = `http://127.0.0.1:${process.env.E2E_API_PORT || "8011"}`;
const LOG = path.resolve(__dirname, "..", "..", "api", "storage", "logs", "laravel.log");

/** The newest one-time code the fake SMS driver wrote to the API log. */
export function lastSmsCode(): string {
  const log = readFileSync(LOG, "utf8");
  const found = [...log.matchAll(/\b(\d{6})\b\. It expires/g)];
  expect(found.length, "an SMS code in the API log").toBeGreaterThan(0);
  return found[found.length - 1][1];
}

/** Staff API with a bearer token (set-up and the pharmacist's side of the flow). */
let cachedToken: string | null = null;
export async function staffToken(request: APIRequestContext): Promise<string> {
  // One login for the whole run: the staff login route is rate limited.
  if (cachedToken) return cachedToken;
  const res = await request.post(`${API}/api/auth/login`, { data: { email: "admin@pharmaflow.test", password: "password123" }, headers: { Accept: "application/json" } });
  expect(res.status(), await res.text()).toBe(200);
  cachedToken = (await res.json()).token as string;
  return cachedToken;
}

export async function staff(request: APIRequestContext, token: string, method: "get" | "post" | "put", url: string, data?: unknown) {
  const res = await request[method](`${API}${url}`, { data, headers: { Accept: "application/json", Authorization: `Bearer ${token}` } });
  return { status: res.status(), body: await res.json().catch(() => null) };
}

/** Sign up through the real form and verify the phone with the code from the log. */
export async function signUpAndVerify(page: Page, phone: string, name = "Rahim Uddin") {
  await page.goto("/register");
  await page.getByLabel("Your name").fill(name);
  await page.getByLabel("Mobile number").fill(phone);
  await page.getByLabel("Password").fill("secret-pass-1");
  await page.getByRole("button", { name: /create|sign up|register/i }).click();
  await expect(page).toHaveURL(/verify/, { timeout: 30_000 });
  await page.getByLabel("6-digit code").fill(lastSmsCode());
  await page.getByRole("button", { name: "Verify" }).click();
  // A verified account is sent straight on (home page) and is logged in.
  await expect(page).not.toHaveURL(/verify/, { timeout: 30_000 });
  await expect(page.getByText("Log out").first()).toBeVisible();
}

/** A tiny valid PNG, used as the prescription photo. */
export const PNG = Buffer.from("iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAYAAAAfFcSJAAAADUlEQVR42mP8z8BQDwAEhQGAhKmMIQAAAABJRU5ErkJggg==", "base64");
