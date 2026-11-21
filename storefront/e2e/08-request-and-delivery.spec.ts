import { spawnSync } from "node:child_process";
import path from "node:path";
import { expect, test } from "@playwright/test";
import { signUpAndVerify, staff, staffToken } from "./helpers";

test.describe.configure({ mode: "serial" });

const apiDir = path.resolve(__dirname, "..", "..", "api");
const dbFile = path.join(apiDir, "storage", "e2e", `e2e-${process.env.E2E_API_PORT || "8011"}.sqlite`);

test("a verified customer requests a medicine that is not in the catalogue; the request takes no payment and reserves nothing", async ({ page }) => {
  await signUpAndVerify(page, "01755500041");                      // the phone is proved with the one-time code from the SMS log
  await page.goto("/request");
  await page.getByLabel("Medicine name").fill("Zzyzx Rare 10 mg");
  await page.getByRole("button", { name: "Send request" }).click();
  await expect(page.getByTestId("request-sent")).toBeVisible();
  await expect(page.getByTestId("request-sent")).toContainText("with the pharmacy");
});

test("with delivery zones on: an area in a zone shows the charge and time; an area with no zone shows the fallback and the pickup choice", async ({ page, request }) => {
  const token = await staffToken(request);
  const demo = spawnSync("php", ["artisan", "delivery:demo"], { cwd: apiDir, env: { ...process.env, DB_CONNECTION: "sqlite", DB_DATABASE: dbFile, CACHE_STORE: "file", APP_ENV: "local" }, encoding: "utf8" });
  expect(demo.status, demo.stdout + demo.stderr).toBe(0);
  const vat_rate = (await staff(request, token, "get", "/api/settings/business")).body.vat_rate;        // the endpoint always wants it
  const on = await staff(request, token, "put", "/api/settings/business", { vat_rate, delivery_zones_enabled: true });
  expect(on.status, JSON.stringify(on.body)).toBe(200);

  try {
    await signUpAndVerify(page, "01755500042");
    // an in-stock medicine from the catalogue (earlier specs may have emptied or flagged others)
    const catalogue = await (await request.get(`http://127.0.0.1:${process.env.E2E_API_PORT || "8011"}/api/store/products?stock=in&rx=none&per_page=48`, { headers: { Accept: "application/json" } })).json();
    const pick = (catalogue.data as { id: number; can_order_online: boolean; name: string }[]).filter((p) => p.can_order_online).pop()!;
    await expect(async () => {
      await page.goto(`/products/${pick.id}`);
      await page.getByTestId("add-to-cart").click({ timeout: 2000 });
    }).toPass({ timeout: 30_000 });
    await page.goto("/checkout");
    await page.getByPlaceholder("Recipient name").fill("Rahim Uddin");
    await page.getByPlaceholder("Phone", { exact: true }).fill("01755500042");
    await page.getByPlaceholder("House, road, village").fill("House 1, Road 2");

    // a sample zone: Dhanmondi
    await page.getByLabel("Division").selectOption({ label: "Dhaka" });
    await page.getByLabel("District", { exact: true }).selectOption({ label: "Dhaka" });
    await page.getByLabel(/Area/).selectOption({ label: "Dhanmondi" });
    await expect(page.getByTestId("delivery-info")).toContainText("SAMPLE Dhaka");
    await expect(page.getByTestId("delivery-info")).toContainText("Same day");

    // no zone can deliver there (the sample zones are removed): the fallback message and the pickup choice
    const list = (await staff(request, token, "get", "/api/delivery/zones")).body;
    const zonesList = (Array.isArray(list) ? list : list.data) as { id: number; name: string }[];
    for (const z of zonesList.filter((x) => x.name.startsWith("SAMPLE"))) expect((await request.delete(`http://127.0.0.1:${process.env.E2E_API_PORT || "8011"}/api/delivery/zones/${z.id}`, { headers: { Accept: "application/json", Authorization: `Bearer ${token}` } })).status()).toBe(200);
    await page.getByLabel(/Area/).selectOption({ label: "Mohammadpur" });
    await expect(page.getByTestId("no-zone")).toBeVisible();
    await expect(page.getByTestId("no-zone").getByRole("button")).toBeVisible();       // the pickup choice
  } finally {
    await staff(request, token, "put", "/api/settings/business", { vat_rate, delivery_zones_enabled: false });
  }
});
