import { readFileSync } from "node:fs";
import { expect, test } from "@playwright/test";

// The deployable package from dist\, running on spare ports with a throwaway demo database: the key flows still work.
const STORE = process.env.PKG_STORE_URL || "http://localhost:3922";
const ADMIN = process.env.PKG_ADMIN_URL || "http://localhost:3921";
const API = process.env.PKG_API_URL || "http://localhost:8921";
const logins = readFileSync(process.env.PKG_LOGINS as string, "utf8");
const adminPassword = /^admin@demo\.test\s+(\S+)/m.exec(logins)![1];
const customerPassword = /password:\s*(\S+)/.exec(logins)![1];

test("the API answers and the health check is ok", async ({ request }) => {
  const res = await request.get(`${API}/health`);
  expect(res.status()).toBe(200);
  expect((await res.json()).status).toBe("ok");
});

test("storefront: home, search popup, directory", async ({ page }) => {
  await page.goto("/");
  await expect(page.locator('[data-section="hero"]')).toBeVisible();
  await page.getByTestId("hero-search").fill("Paracetamol");
  await expect(page.getByTestId("hero-suggestions")).toBeVisible({ timeout: 30_000 });
  await page.getByTestId("hero-suggestion").first().click();
  await expect(page.getByTestId("quick-view")).toBeVisible();
  await expect(page.getByTestId("tab-details")).toBeVisible();
  await page.keyboard.press("Escape");

  await page.goto("/directory");
  await expect(page.getByTestId("dir-search")).toBeVisible();
  await page.goto("/products");
  await expect(page.getByTestId("product-card").first()).toBeVisible();
});

test("storefront: a customer signs in and orders for pickup", async ({ page }) => {
  await page.goto("/login");
  await page.getByLabel(/mobile number|phone/i).fill("01700000102");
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
});

test("admin: login, dashboard, POS, a receipt-font file and a PDF come from the package", async ({ page, request }) => {
  await page.goto(`${ADMIN}/login`);
  await page.getByPlaceholder("admin@pharmaflow.test").fill("admin@demo.test");
  await page.getByPlaceholder("Enter your password").fill(adminPassword);
  await page.getByRole("button", { name: /sign in/i }).click();
  await expect(page).toHaveURL(/\/dashboard/, { timeout: 45_000 });
  await page.goto(`${ADMIN}/sales/pos`);
  await expect(page).toHaveURL(/\/sales\/pos/);
  await page.goto(`${ADMIN}/inventory/batches`);
  await expect(page).toHaveURL(/\/inventory\/batches/);
  expect((await request.get(`${ADMIN}/fonts/HindSiliguri-Regular.ttf`)).status()).toBe(200);

  // a PDF made by the stripped vendor (mPDF / dompdf still work): the Excel and PDF exports and the online invoice
  const token = (await (await request.post(`${API}/api/auth/login`, { data: { email: "admin@demo.test", password: adminPassword }, headers: { Accept: "application/json" } })).json()).token as string;
  const auth = { Accept: "application/json", Authorization: `Bearer ${token}` };
  const orders = await (await request.get(`${API}/api/online-orders?per_page=1`, { headers: auth })).json();
  expect(orders.data.length).toBeGreaterThan(0);
  // the invoice (mPDF) of an online order and a report as Excel and as PDF (dompdf, openspout): made by the stripped vendor of the package
  const invoice = await request.get(`${API}/api/online-orders/${orders.data[0].id}/invoice`, { headers: { ...auth, Accept: "application/pdf" } });
  expect(invoice.status()).toBe(200);
  expect(invoice.headers()["content-type"]).toContain("pdf");
  expect((await invoice.body()).subarray(0, 4).toString()).toBe("%PDF");
  for (const format of ["pdf", "xlsx"]) {
    const report = await request.get(`${API}/api/reports/sales?format=${format}`, { headers: auth });
    expect(report.status(), `${format} report`).toBe(200);
  }
});
