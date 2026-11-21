import { expect, test, type Page } from "@playwright/test";
import { api, login } from "./helpers";

test.describe.configure({ mode: "serial" });

const inAYear = () => {
  const d = new Date();
  d.setFullYear(d.getFullYear() + 1);
  return d.toISOString().slice(0, 10);
};

// Runs after 09-import-catalogue: "E2E Recv400" and "E2E Mild250" were imported with a single big pack, so they are marked "may be a box of strips".
// Same question, same server rule and same dialog as Goods Received, here on Batches > Receive Stock.

async function fillForm(page: Page, name: string, batch: string, qty = "3") {
  await page.goto("/inventory/receive-stock");
  await page.getByPlaceholder(/Search the catalogue/).fill(name);
  await page.getByRole("button", { name: new RegExp(name) }).first().click();
  await expect(page.getByTestId("price-fields")).toBeVisible();     // the line is filled in from the catalogue
  await page.getByLabel(/Batch number/).fill(batch);
  await page.getByLabel(/Expiry date/).fill(inAYear());
  await page.getByLabel(/Purchase price/).fill("1.5");
  await page.getByLabel(/Quantity received/).fill(qty);
}

const medicine = async (page: Page, name: string) => (await api(page, "GET", `/api/medicines?search=${encodeURIComponent(name)}&per_page=5`)).body.data[0];

test("Receive Stock: cancel the pack-size question, nothing is saved", async ({ page }) => {
  await login(page);
  const m = await medicine(page, "E2E Recv400");
  expect([m.units_per_strip, m.strips_per_box]).toEqual([400, 1]);

  await fillForm(page, "E2E Recv400", "E2E-RCV-1");
  await page.getByRole("button", { name: "Receive stock" }).click();
  const dialog = page.getByTestId("pack-confirm");
  await expect(dialog).toContainText("How many tablets (units) in a strip? How many strips in a box?");
  await expect(page.getByLabel("Units in a strip, E2E Recv400")).toHaveValue("400");
  await dialog.getByRole("button", { name: /Cancel/ }).click();
  await expect(dialog).toHaveCount(0);

  expect((await api(page, "GET", "/api/batches?search=E2E-RCV-1")).body.total).toBe(0);
  const after = await medicine(page, "E2E Recv400");
  expect([after.units_per_strip, after.strips_per_box]).toEqual([400, 1]);
});

test("Receive Stock: a very different correction shows the summary and the warning, Confirm once more saves with the typed count kept", async ({ page }) => {
  await login(page);
  const m = await medicine(page, "E2E Recv400");

  await fillForm(page, "E2E Recv400", "E2E-RCV-2");                    // 3 strips: 1,200 tablets with the sizes as they were
  await page.getByRole("button", { name: "Receive stock" }).click();
  await page.getByLabel("Units in a strip, E2E Recv400").fill("10");
  await page.getByLabel("Strips in a box, E2E Recv400").fill("20");
  await page.getByRole("button", { name: "Continue" }).click();

  await expect(page.getByTestId(`pack-summary-text-${m.id}`)).toHaveText("You are receiving 3 strips = 30 capsules (10 per strip)");
  const warning = page.getByTestId(`pack-very-different-${m.id}`);
  await expect(warning).toContainText("This is very different from before. Check the count.");
  await expect(warning).toContainText("Before: 3 strips = 1,200 capsules (400 per strip)");
  expect((await api(page, "GET", "/api/batches?search=E2E-RCV-2")).body.total).toBe(0);   // nothing is saved before the last Confirm

  await page.getByTestId("pack-final-confirm").click();
  await expect(page.getByText(/Received .* of E2E Recv400/).first()).toBeVisible();

  const fixed = await medicine(page, "E2E Recv400");
  expect([fixed.units_per_strip, fixed.strips_per_box]).toEqual([10, 20]);
  expect((await api(page, "GET", "/api/batches?search=E2E-RCV-2")).body.data[0].qty_available).toBe(30);   // 3 strips of the CONFIRMED size; the count was not retyped
  expect((await api(page, "POST", "/api/batches/pack-check", { medicine_ids: [m.id] })).body.needs_confirmation).toHaveLength(0);

  await fillForm(page, "E2E Recv400", "E2E-RCV-3");
  await page.getByRole("button", { name: "Receive stock" }).click();
  await expect(page.getByText(/Received .* of E2E Recv400/).first()).toBeVisible();
  await expect(page.getByTestId("pack-confirm")).toHaveCount(0);
});

test("Receive Stock: a small correction shows the summary in the normal colour and still needs the last Confirm", async ({ page }) => {
  await login(page);
  const m = await medicine(page, "E2E Mild250");

  await fillForm(page, "E2E Mild250", "E2E-MILD-1", "2");              // 2 strips = 500 tablets as they were
  await page.getByRole("button", { name: "Receive stock" }).click();
  await page.getByLabel("Units in a strip, E2E Mild250").fill("200");   // 500 -> 400: not very different
  await page.getByRole("button", { name: "Continue" }).click();

  await expect(page.getByTestId(`pack-summary-text-${m.id}`)).toHaveText("You are receiving 2 strips = 400 tablets (200 per strip)");
  await expect(page.getByTestId(`pack-very-different-${m.id}`)).toHaveCount(0);       // no warning
  await expect(page.getByTestId(`pack-summary-${m.id}`)).toContainText("Before: 2 strips = 500 tablets (250 per strip)");
  expect((await api(page, "GET", "/api/batches?search=E2E-MILD-1")).body.total).toBe(0);

  await page.getByTestId("pack-final-confirm").click();
  await expect(page.getByText(/Received .* of E2E Mild250/).first()).toBeVisible();
  expect((await api(page, "GET", "/api/batches?search=E2E-MILD-1")).body.data[0].qty_available).toBe(400);
});
