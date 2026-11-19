import { expect, test } from "@playwright/test";
import { api, login } from "./helpers";

// Runs after 09-import-catalogue: "E2E Big100" was imported with a single pack of 100, so it is marked "may be a box of strips".
test("pack sizes to review: correct a medicine through the CSV with a preview, then apply", async ({ page }) => {
  await login(page);
  const found = (await api(page, "GET", "/api/medicines?search=E2E Big100&per_page=5")).body.data[0];
  expect([found.units_per_strip, found.strips_per_box]).toEqual([100, 1]);

  await page.goto("/inventory/pack-review");
  await expect(page.getByTestId("pack-counts")).toContainText("May be a box of strips");

  const header = "id,name,strength,dosage_form,manufacturer,file_id,review,units_per_strip,strips_per_box,price_per_unit,price_per_strip_now,price_per_box_now,stock_in_smallest_unit,has_stock_movements";
  const row = `${found.id},E2E Big100,500 mg,Capsule,E2E Labs,9005,maybe_box,10,10,5.00,500.00,500.00,0,no`;
  await page.getByLabel("Corrected pack size file").setInputFiles({ name: "pack.csv", mimeType: "text/csv", buffer: Buffer.from(`${header}\n${row}\n`, "utf-8") });
  await page.getByRole("button", { name: "Preview" }).click();
  await expect(page.getByTestId("pack-preview")).toContainText("1 will change");
  await expect(page.getByTestId("pack-preview")).toContainText("100 x 1");
  expect((await api(page, "GET", `/api/medicines/${found.id}`)).body.units_per_strip).toBe(100);   // a preview saves nothing

  await page.getByRole("button", { name: "Apply" }).click();
  await expect(page.getByTestId("pack-done")).toContainText("1 changed");
  const after = (await api(page, "GET", `/api/medicines/${found.id}`)).body;
  expect([after.units_per_strip, after.strips_per_box, after.selling_price]).toEqual([10, 10, "5.00"]);
});
