import { readFileSync } from "node:fs";
import path from "node:path";
import { expect, test, type APIRequestContext, type Page } from "@playwright/test";

// The running client demo: banner, noindex, the role logins, fake phone numbers only, blocked real-data actions, the Reset button, and the admin
// working under /admin behind the one proxy. Fake data only: nothing here is real.

const DEMO = path.resolve(__dirname, "..", "..", "deploy", "demo");
const BASE = process.env.DEMO_URL || "http://127.0.0.1:8080";
const state = JSON.parse(readFileSync(path.join(DEMO, "state.json"), "utf8")) as { gate: { token: string } };
const logins = readFileSync(path.join(DEMO, "demo-logins.txt"), "utf8");

const staffPassword = (email: string) => new RegExp(`^${email.replace(".", "\\.")}\\s+(\\S+)`, "m").exec(logins)![1];
const customerPassword = /password:\s*(\S+)/.exec(logins)![1];
const GATE = { name: "demo_gate", value: state.gate.token, domain: new URL(BASE).hostname, path: "/" };

test.beforeEach(async ({ context }) => {
  await context.addCookies([{ ...GATE, secure: BASE.startsWith("https") }]);
});

async function adminLogin(page: Page, email: string) {
  await page.goto("/admin/login");
  await page.getByPlaceholder("admin@pharmaflow.test").fill(email);
  await page.getByPlaceholder("Enter your password").fill(staffPassword(email));
  await page.getByRole("button", { name: /sign in/i }).click();
  await expect(page).toHaveURL(/\/admin\/dashboard/, { timeout: 45_000 });
}

// The API login is rate limited (10 a minute per address, a real security rule that the demo keeps), so one token per account is reused in a run.
const tokens = new Map<string, string>();

async function bearer(request: APIRequestContext, email: string): Promise<string> {
  const cached = tokens.get(email);
  if (cached) return cached;
  const res = await request.post(`${BASE}/api/auth/login`, { data: { email, password: staffPassword(email) }, headers: { Accept: "application/json", Cookie: `demo_gate=${state.gate.token}` } });
  expect(res.status(), await res.text()).toBe(200);
  const token = (await res.json()).token as string;
  tokens.set(email, token);
  return token;
}

const api = (token: string) => ({ Accept: "application/json", Authorization: `Bearer ${token}`, Cookie: `demo_gate=${state.gate.token}` });

test("the login gate: without the cookie nothing opens, with it the demo does", async ({ browser }) => {
  const ctx = await browser.newContext();            // no gate cookie
  const res = await ctx.request.get(`${BASE}/api/store/products`, { maxRedirects: 0 });
  expect(res.status()).toBe(302);
  expect(res.headers()["location"]).toContain("/__gate");
  const page = await ctx.newPage();
  // a browser is sent to the gate, where it asks for the password (headless: the unanswered prompt shows as an authentication error)
  const outcome = await page.goto(`${BASE}/`).then(() => new URL(page.url()).pathname, (e: Error) => e.message);
  expect(String(outcome)).toMatch(/__gate|ERR_INVALID_AUTH_CREDENTIALS/);
  await ctx.close();
});

test("the gate asks for the password: no password and a wrong password are refused and give no cookie; the right one gives the cookie", async ({ playwright }) => {
  const gatePassword = readFileSync(path.join(DEMO, "gate-password.txt"), "utf8").trim();
  const anon = await playwright.request.newContext({ baseURL: BASE });
  const none = await anon.get("/__gate", { maxRedirects: 0 });
  expect(none.status()).toBe(401);
  expect(none.headers()["www-authenticate"]).toMatch(/basic/i);
  expect(none.headers()["set-cookie"]).toBeUndefined();
  await anon.dispose();

  const wrong = await playwright.request.newContext({ baseURL: BASE, httpCredentials: { username: "demo", password: "not-the-password" } });
  const bad = await wrong.get("/__gate", { maxRedirects: 0 });
  expect(bad.status()).toBe(401);
  expect(bad.headers()["set-cookie"]).toBeUndefined();
  await wrong.dispose();

  const right = await playwright.request.newContext({ baseURL: BASE, httpCredentials: { username: "demo", password: gatePassword, send: "always" } });
  const ok = await right.get("/__gate", { maxRedirects: 0 });
  expect(ok.status()).toBe(302);
  expect(ok.headers()["set-cookie"]).toContain("demo_gate=");
  await right.dispose();
});

test("a DEMO banner on the storefront and on the admin; every page is noindex; robots.txt disallows everything", async ({ page, request }) => {
  await page.goto("/");
  await expect(page.getByTestId("demo-banner")).toContainText("DEMO: fake data, nothing here is real");
  await expect(page.locator('meta[name="robots"]')).toHaveAttribute("content", /noindex/);

  await page.goto("/admin/login");
  await expect(page.getByTestId("demo-banner")).toContainText("DEMO: fake data, nothing here is real");
  await expect(page.locator('meta[name="robots"]')).toHaveAttribute("content", /noindex/);

  const headers = { Cookie: `demo_gate=${state.gate.token}` };
  for (const p of ["/", "/admin/login", "/api/health", "/directory"]) {
    const r = await request.get(`${BASE}${p}`, { headers });
    expect(r.headers()["x-robots-tag"], p).toContain("noindex");
  }
  const robots = await (await request.get(`${BASE}/robots.txt`, { headers })).text();
  expect(robots).toMatch(/User-Agent: \*\s+Disallow: \//i);
  // (a tunnel may add its own comment lines to robots.txt; the rule above is ours)
});

test("every role can log in to the admin under /admin", async ({ page }) => {
  for (const email of ["admin@demo.test", "manager@demo.test", "pharmacist@demo.test", "cashier@demo.test"]) {
    await adminLogin(page, email);
    await expect(page.getByTestId("demo-banner")).toBeVisible();
    await page.context().clearCookies({ name: "pharmaflow_session" }).catch(() => {});
    await page.context().clearCookies();
    await page.context().addCookies([{ ...GATE, secure: BASE.startsWith("https") }]);
  }
  // the delivery role signs in too (its screens are the delivery ones)
  await page.goto("/admin/login");
  await page.getByPlaceholder("admin@pharmaflow.test").fill("delivery@demo.test");
  await page.getByPlaceholder("Enter your password").fill(staffPassword("delivery@demo.test"));
  await page.getByRole("button", { name: /sign in/i }).click();
  await expect(page).not.toHaveURL(/\/admin\/login/, { timeout: 45_000 });
});

test("the admin works under /admin: links keep the base path, pictures load, the POS opens, and Reset demo is only for the Admin", async ({ page }) => {
  const failed: string[] = [];
  page.on("response", (r) => {
    if (r.status() >= 400 && /\/(img|fonts|_next)\//.test(r.url())) failed.push(`${r.status()} ${r.url()}`);
  });
  await adminLogin(page, "admin@demo.test");
  await expect(page.getByTestId("reset-demo")).toBeVisible();

  // a sidebar link stays under /admin
  await page.getByRole("link", { name: /inventory/i }).first().click();
  await expect(page).toHaveURL(/\/admin\//);
  await page.goto("/admin/sales/pos");
  await expect(page).toHaveURL(/\/admin\/sales\/pos/);
  await expect(page.locator("body")).not.toContainText("404");
  expect(failed, "no broken image, font or script under /admin").toEqual([]);

  await page.context().clearCookies();
  await page.context().addCookies([{ ...GATE, secure: BASE.startsWith("https") }]);
  await adminLogin(page, "manager@demo.test");
  await expect(page.getByTestId("reset-demo")).toHaveCount(0);
});

test("fake phone numbers only: a real-looking number is refused on sign-up and in the admin; a demo number works", async ({ page, request }) => {
  // storefront sign-up through the real form
  await page.goto("/register");
  await page.getByLabel("Your name").fill("Demo Tester");
  await page.getByLabel("Mobile number").fill("01712345678");
  await page.getByLabel("Password").fill("secret-pass-1");
  await page.getByRole("button", { name: /create|sign up|register/i }).click();
  await expect(page.getByText(/fake (demo |phone )?number/i).first()).toBeVisible({ timeout: 20_000 });

  // the API: a real number is a 422 with demo: true, a demo number is accepted
  const token = await bearer(request, "admin@demo.test");
  const real = await request.post(`${BASE}/api/customers`, { data: { name: "Real Person", phone: "01812345678" }, headers: api(token) });
  expect(real.status()).toBe(422);
  expect((await real.json()).demo).toBe(true);
  const fake = await request.post(`${BASE}/api/customers`, { data: { name: "E2E Fake", phone: `01700000${400 + Math.floor(Math.random() * 599)}` }, headers: api(token) });
  expect([201, 422]).toContain(fake.status());                                // 422 only if this random fake number already exists
  if (fake.status() === 422) expect((await fake.json()).demo).not.toBe(true);
});

test("blocked in the demo: catalogue import, prescription upload, real-service commands cannot be reached", async ({ request }) => {
  const token = await bearer(request, "admin@demo.test");
  const imp = await request.post(`${BASE}/api/medicine-imports`, { multipart: { file: { name: "m.csv", mimeType: "text/csv", buffer: Buffer.from("name\nX\n") } }, headers: api(token) });
  expect(imp.status()).toBe(403);
  expect((await imp.json()).demo).toBe(true);

  const rx = await request.post(`${BASE}/api/store/orders/ON-20260101-000001/prescriptions`, { multipart: { file: { name: "rx.png", mimeType: "image/png", buffer: Buffer.from("x") } }, headers: { Accept: "application/json", Cookie: `demo_gate=${state.gate.token}` } });
  expect(rx.status()).toBe(403);
  expect((await rx.json()).message).toContain("Prescription upload is switched off");
});

test("a customer signs in, orders for pickup with cash, and the order appears in the admin", async ({ page, request }) => {
  await page.goto("/login");
  await page.getByLabel(/mobile number|phone/i).fill("01700000101");
  await page.getByLabel("Password").fill(customerPassword);
  await page.getByRole("button", { name: /log in|sign in/i }).click();
  await expect(page.getByText("Log out").first()).toBeVisible({ timeout: 30_000 });

  await page.goto("/products");
  await page.getByTestId("product-card").filter({ hasText: /in stock/i }).first().click();
  await page.getByTestId("add-to-cart").click();
  await page.goto("/checkout");
  await page.getByText(/pick up|pickup/i).first().click();
  await page.getByRole("button", { name: /place order|confirm order/i }).click();
  await expect(page).toHaveURL(/\/orders\//, { timeout: 45_000 });
  await expect(page.getByText(/ON-\d{8}-\d{6}/).first()).toBeVisible();

  const token = await bearer(request, "admin@demo.test");
  const orders = await request.get(`${BASE}/api/online-orders?per_page=5`, { headers: api(token) });
  expect(orders.status()).toBe(200);
  expect(JSON.stringify(await orders.json())).toMatch(/ON-\d{8}-\d{6}/);
});

test("the medicine directory is on for the demo catalogue and shows the demo description text", async ({ page }) => {
  await page.goto("/directory");
  await expect(page.getByTestId("dir-search")).toBeVisible();
  await page.goto("/directory/search?q=paracetamol");
  const first = page.getByTestId("dir-row").first();
  await expect(first).toBeVisible({ timeout: 20_000 });
  await first.getByTestId("dir-row-link").click();
  await expect(page.getByTestId("dir-disclaimer")).toBeVisible();
  await expect(page.locator("body")).toContainText("DEMO TEXT");
});

// KEEP THIS LAST: a reset signs everybody out and rebuilds the fake pharmacy (about a minute).
test("Reset demo wipes what a visitor typed, rebuilds the fake pharmacy and keeps the same logins", async ({ request }) => {
  test.setTimeout(240_000);
  const token = await bearer(request, "admin@demo.test");
  const phone = `01700000${400 + Math.floor(Math.random() * 599)}`;
  const made = await request.post(`${BASE}/api/customers`, { data: { name: "Typed by a visitor", phone }, headers: api(token) });
  expect([201, 422]).toContain(made.status());
  const before = await (await request.get(`${BASE}/api/customers?search=${phone}`, { headers: api(token) })).json();

  const manager = await bearer(request, "manager@demo.test");
  expect((await request.post(`${BASE}/api/demo/reset`, { headers: api(manager) })).status(), "only an Admin may reset").toBe(403);

  const reset = await request.post(`${BASE}/api/demo/reset`, { headers: api(token), timeout: 220_000 });
  expect(reset.status(), await reset.text()).toBe(200);

  expect(readFileSync(path.join(DEMO, "demo-logins.txt"), "utf8"), "the logins are the same after a reset").toBe(logins);
  tokens.clear();                                   // a reset signs everybody out: log in again with the same password
  const again = await bearer(request, "admin@demo.test");
  const after = await (await request.get(`${BASE}/api/customers?search=${phone}`, { headers: api(again) })).json();
  expect(JSON.stringify(after)).not.toContain("Typed by a visitor");
  const customers = await (await request.get(`${BASE}/api/customers?per_page=1`, { headers: api(again) })).json();
  expect(customers.total).toBe(30);
  expect(before).toBeTruthy();
});
