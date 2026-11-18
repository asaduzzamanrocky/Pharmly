import { expect, type Page } from "@playwright/test";

export const ADMIN = { email: "admin@pharmaflow.test", password: "password123" };

/** Open the app with the saved admin session (see auth.setup.ts). */
export async function login(page: Page) {
  await page.goto("/dashboard");
  await expect(page).toHaveURL(/dashboard/, { timeout: 30_000 });
}

/** Log in through the real login form. */
export async function loginWithForm(page: Page, who = ADMIN) {
  await page.goto("/login");
  await page.getByPlaceholder("admin@pharmaflow.test").fill(who.email);
  await page.getByPlaceholder("Enter your password").fill(who.password);
  await page.getByRole("button", { name: /sign in/i }).click();
  await expect(page).toHaveURL(/dashboard/, { timeout: 30_000 });
}

/** Call the API as the logged-in browser session (same cookies), for set-up that is not the thing under test. */
export async function api(page: Page, method: "GET" | "POST" | "PUT" | "DELETE", url: string, data?: unknown) {
  const origin = new URL(page.url()).origin;
  const res = await page.request.fetch(url, {
    method,
    data,
    // Sanctum only treats a request as the logged-in browser session when it comes from the app's own origin.
    headers: { Accept: "application/json", Origin: origin, Referer: `${origin}/`, "X-XSRF-TOKEN": decodeURIComponent((await page.context().cookies()).find((c) => c.name === "XSRF-TOKEN")?.value ?? "") },
  });
  return { status: res.status(), body: res.status() === 204 ? null : await res.json().catch(() => null) };
}
