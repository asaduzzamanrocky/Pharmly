import { expect, test, type Page } from "@playwright/test";
import { api, login } from "./helpers";

test.describe.configure({ mode: "serial" });

const inAYear = () => {
  const d = new Date();
  d.setFullYear(d.getFullYear() + 1);
  return d.toISOString().slice(0, 10);
};

// Runs after 09-import-catalogue: "E2E Box200" and "E2E Same300" were imported with a single big pack, so they are marked "may be a box of strips".
// Goods Received: the pack-size question, then (for a correction) the summary line and one more Confirm.

async function addLine(page: Page, name: string, batch: string) {
  await page.goto("/purchases/goods-received");
  await page.locator("select").first().selectOption({ label: "E2E Distributors" });
  await page.getByPlaceholder(/Search medicine by name/).fill(name);
  await page.getByRole("button", { name: new RegExp(name) }).first().click();
  await page.getByLabel("Batch no").fill(batch);
  await page.getByLabel("Expiry date").fill(inAYear());
  await page.getByLabel("Cost per pack").fill("100");
}

const medicine = async (page: Page, name: string) => (await api(page, "GET", `/api/medicines?search=${encodeURIComponent(name)}&per_page=5`)).body.data[0];

test("cancel the pack-size question: nothing is received and the medicine stays marked", async ({ page }) => {
  await login(page);
  const m = await medicine(page, "E2E Box200");
  expect([m.units_per_strip, m.strips_per_box]).toEqual([200, 1]);

  await addLine(page, "E2E Box200", "E2E-BOX-1");
  await page.getByRole("button", { name: "Receive goods" }).click();
  const dialog = page.getByTestId("pack-confirm");
  await expect(dialog).toContainText("How many tablets (units) in a strip? How many strips in a box?");
  await expect(page.getByLabel("Units in a strip, E2E Box200")).toHaveValue("200");   // prefilled with the current values
  await expect(page.getByLabel("Strips in a box, E2E Box200")).toHaveValue("1");

  await dialog.getByRole("button", { name: /Cancel/ }).click();
  await expect(dialog).toHaveCount(0);
  expect((await api(page, "GET", "/api/batches?search=E2E-BOX-1")).body.total).toBe(0);   // no batch was saved
  const after = await medicine(page, "E2E Box200");
  expect([after.units_per_strip, after.strips_per_box]).toEqual([200, 1]);
});

test("correct the pack size: the summary line and the warning appear, Confirm once more saves, nobody is asked again", async ({ page }) => {
  await login(page);
  const m = await medicine(page, "E2E Box200");

  await addLine(page, "E2E Box200", "E2E-BOX-2");                                          // 1 strip (the default) = 200 tablets with the sizes as they were
  await page.getByRole("button", { name: "Receive goods" }).click();
  await page.getByLabel("Units in a strip, E2E Box200").fill("10");
  await page.getByLabel("Strips in a box, E2E Box200").fill("20");
  await page.getByRole("button", { name: "Continue" }).click();

  // the summary step: nothing is saved yet
  await expect(page.getByTestId(`pack-summary-text-${m.id}`)).toHaveText("You are receiving 1 strip = 10 tablets (10 per strip)");
  const warning = page.getByTestId(`pack-very-different-${m.id}`);                          // 200 -> 10 is a twentieth: very different
  await expect(warning).toContainText("This is very different from before. Check the count.");
  await expect(warning).toContainText("Before: 1 strip = 200 tablets (200 per strip)");
  expect((await api(page, "GET", "/api/batches?search=E2E-BOX-2")).body.total).toBe(0);
  await page.getByRole("button", { name: "Back" }).click();                                 // back to the answer: nothing was lost
  await expect(page.getByLabel("Units in a strip, E2E Box200")).toHaveValue("10");
  await page.getByRole("button", { name: "Continue" }).click();

  await page.getByTestId("pack-final-confirm").click();                                     // Confirm once more
  await expect(page.getByText(/GRN-.* received/)).toBeVisible();

  const fixed = await medicine(page, "E2E Box200");
  expect([fixed.units_per_strip, fixed.strips_per_box]).toEqual([10, 20]);
  const batch = (await api(page, "GET", "/api/batches?search=E2E-BOX-2")).body.data[0];
  expect(batch.qty_available).toBe(10);                                                    // the count the receiver typed (1 strip) is kept, with the confirmed size
  expect((await api(page, "POST", "/api/goods-receipts/pack-check", { medicine_ids: [m.id] })).body.needs_confirmation).toHaveLength(0);

  // the next receipt of the same medicine does not ask
  await addLine(page, "E2E Box200", "E2E-BOX-3");
  await page.getByRole("button", { name: "Receive goods" }).click();
  await expect(page.getByText(/GRN-.* received/)).toBeVisible();
  await expect(page.getByTestId("pack-confirm")).toHaveCount(0);
});

test("confirming the sizes unchanged goes straight to saving: no summary step", async ({ page }) => {
  await login(page);
  await addLine(page, "E2E Same300", "E2E-SAME-1");
  await page.getByRole("button", { name: "Receive goods" }).click();
  await expect(page.getByLabel("Units in a strip, E2E Same300")).toHaveValue("300");
  await page.getByRole("button", { name: "Confirm and save" }).click();
  await expect(page.getByText(/GRN-.* received/)).toBeVisible();
  const same = await medicine(page, "E2E Same300");
  expect([same.units_per_strip, same.strips_per_box]).toEqual([300, 1]);
  expect((await api(page, "GET", "/api/batches?search=E2E-SAME-1")).body.data[0].qty_available).toBe(300);
});

test("a medicine that already has stock shows the warning and the recalculated display, a change needs a tick and then the summary Confirm", async ({ page }) => {
  await login(page);
  // A hand-made medicine that already has stock (a normal receipt) ...
  const units = (await api(page, "GET", "/api/units?all=1")).body;
  const brand = (await api(page, "GET", "/api/brands?search=E2E%20Labs&all=1")).body[0];
  const made = await api(page, "POST", "/api/medicines", {
    name: "E2E Stocked300", dosage_form: "Tablet", strength: "250 mg", unit_id: units[0].id, brand_id: brand.id, mrp: 2, selling_price: 2, tax_rate: 0, reorder_level: 10, is_active: true,
  });
  expect(made.status).toBe(201);
  const m = made.body;
  expect((await api(page, "POST", "/api/batches", { medicine_id: m.id, batch_no: "E2E-STK-0", expiry_date: inAYear(), purchase_price: 2, qty: 650 })).status).toBe(201);

  // ... is then matched by a catalogue import with one pack of 300, which marks it "may be a box of strips" while it already has stock.
  const csv = [
    "brand id,brand name,type,slug,dosage form,generic,strength,manufacturer,package container,Package Size",
    "9007,E2E Stocked300,allopathic,e2e-stk,Tablet,Cefradine,250 mg,E2E Labs,\"Unit Price: ৳ 2.00,(300's pack: ৳ 600.00),\",",
  ].join("\n");
  await page.goto("/inventory/import");
  await page.getByLabel("Catalogue file").setInputFiles({ name: "stocked.csv", mimeType: "text/csv", buffer: Buffer.from(csv, "utf-8") });
  await page.getByRole("button", { name: "Dry run (changes nothing)" }).click();
  await expect(page.getByTestId("import-report")).toContainText("Dry run result");
  page.once("dialog", (d) => d.accept());
  await page.getByRole("button", { name: "Apply the import" }).click();
  await expect(page.getByTestId("import-report")).toContainText("Result (imported)");
  expect((await api(page, "POST", "/api/goods-receipts/pack-check", { medicine_ids: [m.id] })).body.needs_confirmation).toHaveLength(1);

  await addLine(page, "E2E Stocked300", "E2E-STK-1");
  await page.getByRole("button", { name: "Receive goods" }).click();

  const warning = page.getByTestId(`pack-warning-${m.id}`);
  await expect(warning).toContainText("already has stock");
  await expect(warning).toContainText("650");
  await expect(warning).toContainText("2 strips, 50 units");                            // 650 = 2 x 300 + 50 with the current sizes
  await page.getByLabel("Units in a strip, E2E Stocked300").fill("10");
  await page.getByLabel("Strips in a box, E2E Stocked300").fill("10");
  await expect(page.getByTestId(`pack-after-${m.id}`)).toHaveText("6 boxes, 5 strips");   // 650 = 6 x 100 + 5 x 10
  await expect(page.getByRole("button", { name: "Continue" })).toBeDisabled();            // a change on a medicine with stock needs the tick
  await warning.getByRole("checkbox").check();
  await page.getByRole("button", { name: "Continue" }).click();
  await expect(page.getByTestId(`pack-summary-text-${m.id}`)).toHaveText("You are receiving 1 strip = 10 tablets (10 per strip)");
  await expect(page.getByTestId(`pack-very-different-${m.id}`)).toContainText("This is very different from before. Check the count.");
  await page.getByTestId("pack-final-confirm").click();
  await expect(page.getByText(/GRN-.* received/)).toBeVisible();

  const fixed = await medicine(page, "E2E Stocked300");
  expect([fixed.units_per_strip, fixed.strips_per_box]).toEqual([10, 10]);
  const total = (await api(page, "GET", `/api/batches?search=E2E-STK&per_page=20`)).body.data.reduce((n: number, b: { qty_available: number }) => n + b.qty_available, 0);
  expect(total).toBe(650 + 10);   // the old stock is untouched (650); the new line is 1 strip of the CONFIRMED size (10 units)
});
