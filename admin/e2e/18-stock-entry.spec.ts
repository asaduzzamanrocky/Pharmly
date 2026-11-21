import { expect, test } from "@playwright/test";
import { api, login } from "./helpers";

test.describe.configure({ mode: "serial" });

const inAYear = () => new Date(Date.now() + 365 * 86400000).toISOString().slice(0, 10);

test("Receive Stock starts from the catalogue: the line is filled in with the pack sizes and the suggested price per unit, strip and box", async ({ page }) => {
  await login(page);
  await page.goto("/inventory/receive-stock");
  await page.getByTestId("catalogue-input").fill("Napa");
  await page.getByTestId("catalogue-result").filter({ hasText: "500 mg" }).first().click();
  await expect(page.getByTestId("price-fields")).toBeVisible();      // the line is filled in (the purchase price starts from the last one)

  await expect(page.getByTestId("pack-line")).toContainText("1 strip =");
  await expect(page.getByTestId("suggested-price")).toContainText("from catalogue");
  await expect(page.getByTestId("suggested-price")).toContainText("per strip");
  await expect(page.getByTestId("suggested-price")).toContainText("per box");
  await expect(page.getByTestId("use-suggested")).toHaveAttribute("aria-pressed", "true");     // the default

  await page.getByLabel(/Batch number/).fill("E2E-CAT-1");
  await page.getByLabel(/Expiry date/).fill(inAYear());
  await page.getByLabel(/Purchase price/).fill("0.80");
  await expect(page.getByTestId("margin")).toContainText("Margin");
  await page.getByLabel(/Quantity received/).fill("2");
  await page.getByRole("button", { name: "Receive stock" }).click();
  await expect(page.getByText(/Received .* of Napa/).first()).toBeVisible();

  const batch = (await api(page, "GET", "/api/batches?search=E2E-CAT-1")).body.data[0];
  expect(Number(batch.selling_price)).toBeGreaterThan(0);
  expect(Number(batch.mrp)).toBeGreaterThanOrEqual(Number(batch.selling_price));
});

test("a price below the purchase price is warned about; a price above the catalogue MRP needs a reason", async ({ page }) => {
  await login(page);
  await page.goto("/inventory/receive-stock");
  await page.getByTestId("catalogue-input").fill("Napa");
  await page.getByTestId("catalogue-result").filter({ hasText: "500 mg" }).first().click();
  await expect(page.getByTestId("price-fields")).toBeVisible();      // the line is filled in (the purchase price starts from the last one)
  await page.getByLabel(/Purchase price/).fill("5");
  await expect(page.getByTestId("below-cost")).toBeVisible();

  await page.getByLabel(/Purchase price/).fill("0.80");
  await page.getByTestId("selling-price").fill("9");
  await expect(page.getByTestId("above-mrp")).toBeVisible();
  await page.getByLabel(/Batch number/).fill("E2E-CAT-2");
  await page.getByLabel(/Expiry date/).fill(inAYear());
  await page.getByLabel(/Quantity received/).fill("1");
  await page.getByRole("button", { name: "Receive stock" }).click();
  await expect(page.getByText(/Give a reason/).first()).toBeVisible();                                  // refused without a reason
  expect((await api(page, "GET", "/api/batches?search=E2E-CAT-2")).body.total).toBe(0);

  await page.getByTestId("override-reason").fill("Supplier price rose");
  await page.getByRole("button", { name: "Receive stock" }).click();
  await expect(page.getByText(/Received .* of Napa/).first()).toBeVisible();
  expect(Number((await api(page, "GET", "/api/batches?search=E2E-CAT-2")).body.data[0].selling_price)).toBe(9);
});

test("a medicine that is not in the catalogue: duplicates are shown first, then the quick form adds it and the line is filled in", async ({ page }) => {
  await login(page);
  await page.goto("/inventory/receive-stock");

  // a close match of an existing medicine: shown before saving
  await page.getByTestId("catalogue-input").fill("Napa");
  await page.getByTestId("add-new-medicine").click();
  await page.getByTestId("nm-strength").fill("500 mg");
  await page.getByTestId("nm-mrp").fill("1.20");
  await page.getByTestId("save-medicine").click();
  await expect(page.getByTestId("duplicate-matches")).toContainText("Napa");
  await page.getByTestId("new-medicine").getByRole("button", { name: "Cancel" }).click();

  // a really new one
  await page.getByTestId("catalogue-input").fill("Zzqx Newmed");
  await page.getByTestId("add-new-medicine").click();
  await page.getByTestId("nm-name").fill("Zzqx Newmed");
  await page.getByTestId("nm-strength").fill("25 mg");
  await page.getByTestId("nm-mrp").fill("4.50");
  await page.getByLabel("Generic").fill("Zzqxcillin");
  await page.getByLabel("Manufacturer").fill("E2E Pharma");
  await page.getByTestId("save-medicine").click();
  await expect(page.getByTestId("suggested-price")).toContainText("4.50");

  const made = (await api(page, "GET", "/api/medicines?search=Zzqx&per_page=5")).body.data[0];
  expect(made.is_online).toBe(false);
  expect(made.is_controlled).toBe(false);
  expect(Number(made.mrp)).toBe(4.5);
  const audit = (await api(page, "GET", "/api/audit-logs?per_page=50")).body;
  expect(JSON.stringify(audit)).toContain("medicine.created");
});

test("the POS shows what is in stock before anything is typed, never the whole catalogue", async ({ page }) => {
  await login(page);
  await page.goto("/sales/pos");
  await expect(page.getByTestId("pos-suggested-title")).toBeVisible();
  await expect(page.getByText("Out of stock")).toHaveCount(0);

  // a catalogue medicine with no stock: shown once as out of stock, and it has no Add buttons
  await page.getByPlaceholder(/Search/).first().fill("Zzqx Newmed");
  await expect(page.getByText("Out of stock")).toHaveCount(1);
  await expect(page.getByRole("button", { name: "Similar products" })).toBeVisible();
});
