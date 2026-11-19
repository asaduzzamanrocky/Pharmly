import { expect, test } from "@playwright/test";
import { api, login } from "./helpers";

test.describe.configure({ mode: "serial" });

const inAYear = () => {
  const d = new Date();
  d.setFullYear(d.getFullYear() + 1);
  return d.toISOString().slice(0, 10);
};

// Runs after 09-import-catalogue: "E2E Recv400" was imported with a single pack of 400, so it is marked "may be a box of strips".
// Same question, same server rule and same dialog as Goods Received, here on Batches > Receive Stock.

async function fillForm(page: import("@playwright/test").Page, batch: string) {
  await page.goto("/inventory/receive-stock");
  await page.getByPlaceholder(/Search by brand name/).fill("E2E Recv400");
  await page.getByRole("button", { name: /E2E Recv400/ }).first().click();
  await page.getByLabel(/Batch number/).fill(batch);
  await page.getByLabel(/Expiry date/).fill(inAYear());
  await page.getByLabel(/Purchase price/).fill("1.5");
  await page.getByLabel(/Quantity received/).fill("3");
}

const medicine = async (page: import("@playwright/test").Page) => (await api(page, "GET", "/api/medicines?search=E2E%20Recv400&per_page=5")).body.data[0];

test("Receive Stock: cancel the pack-size question, nothing is saved", async ({ page }) => {
  await login(page);
  const m = await medicine(page);
  expect([m.units_per_strip, m.strips_per_box]).toEqual([400, 1]);

  await fillForm(page, "E2E-RCV-1");
  await page.getByRole("button", { name: "Receive stock" }).click();
  const dialog = page.getByTestId("pack-confirm");
  await expect(dialog).toContainText("How many tablets (units) in a strip? How many strips in a box?");
  await expect(page.getByLabel("Units in a strip, E2E Recv400")).toHaveValue("400");
  await dialog.getByRole("button", { name: /Cancel/ }).click();
  await expect(dialog).toHaveCount(0);

  expect((await api(page, "GET", "/api/batches?search=E2E-RCV-1")).body.total).toBe(0);
  const after = await medicine(page);
  expect([after.units_per_strip, after.strips_per_box]).toEqual([400, 1]);
});

test("Receive Stock: correct the pack size, the batch is saved with the corrected quantity, and nobody is asked again", async ({ page }) => {
  await login(page);
  const m = await medicine(page);

  await fillForm(page, "E2E-RCV-2");                                   // the biggest pack is a "strip" (400 as the sizes were): the receiver means 3 strips
  await page.getByRole("button", { name: "Receive stock" }).click();
  await page.getByLabel("Units in a strip, E2E Recv400").fill("10");
  await page.getByLabel("Strips in a box, E2E Recv400").fill("20");
  await page.getByRole("button", { name: "Confirm and receive" }).click();
  await expect(page.getByText(/Received .* of E2E Recv400/).first()).toBeVisible();

  const fixed = await medicine(page);
  expect([fixed.units_per_strip, fixed.strips_per_box]).toEqual([10, 20]);
  const batch = (await api(page, "GET", "/api/batches?search=E2E-RCV-2")).body.data[0];
  expect(batch.qty_available).toBe(3 * 10);                             // 3 strips of the CONFIRMED size (10 units), not of the old 400

  const check = (await api(page, "POST", "/api/batches/pack-check", { medicine_ids: [m.id] })).body;
  expect(check.needs_confirmation).toHaveLength(0);                     // the marker is cleared

  await fillForm(page, "E2E-RCV-3");
  await page.getByRole("button", { name: "Receive stock" }).click();
  await expect(page.getByText(/Received .* of E2E Recv400/).first()).toBeVisible();
  await expect(page.getByTestId("pack-confirm")).toHaveCount(0);
});
