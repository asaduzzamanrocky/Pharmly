import { expect, test } from "@playwright/test";
import { api, login } from "./helpers";

test.describe.configure({ mode: "serial" });

test.beforeEach(async ({ page }) => {
  await login(page);
  // A shift is needed to sell (opened through the API here; the first spec covers the screen).
  await api(page, "POST", "/api/shifts/open", { opening_cash: 0 });
});

test("POS: sell a box with a bill discount and a split payment (cash + bKash)", async ({ page }) => {
  await page.goto("/sales/pos");
  await page.getByPlaceholder(/Search brand, generic name/).fill("Napa Extend");
  await page.getByRole("button", { name: /^Box/ }).first().click();           // 100 tablets x 2.00 = 200.00
  await expect(page.getByRole("button", { name: /^Charge/ })).toContainText("200.00");

  await page.getByPlaceholder("0", { exact: true }).fill("10");                  // the discount box, 10 taka off
  await expect(page.getByRole("button", { name: /^Charge/ })).toContainText("190.00");

  await page.getByText("Split payment").click();
  const amounts = page.getByLabel("Payment amount");
  await amounts.nth(0).fill("90");                                               // cash
  await page.getByRole("button", { name: "bKash" }).last().click();
  await amounts.nth(1).fill("100");
  await page.getByLabel("Payment reference").fill("E2E-BK-1001");
  await page.getByRole("button", { name: /^Charge/ }).click();
  await expect(page.getByRole("button", { name: /Print receipt/ })).toBeVisible();

  const sales = await api(page, "GET", "/api/sales?per_page=1");
  const id = sales.body.data[0].id;
  const sale = await api(page, "GET", `/api/sales/${id}`);
  expect(sale.body.total).toBe("190.00");
  expect(sale.body.payments.map((p: { method: string }) => p.method).sort()).toEqual(["bkash", "cash"]);
});

test("POS: an out-of-stock medicine offers in-stock alternatives, never expired stock", async ({ page }) => {
  await page.goto("/sales/pos");
  await page.getByPlaceholder(/Search brand, generic name/).fill("Ace");
  await expect(page.getByText("Out of stock").first()).toBeVisible();
  await page.getByRole("button", { name: /Similar products/ }).first().click();
  const dialog = page.getByRole("dialog");
  await expect(dialog.getByText("Same generic, same strength and form")).toBeVisible();   // level 1
  await expect(dialog.getByText("Napa Extend")).toBeVisible();                            // level 2 (other strength): warned
  await expect(dialog.getByText("Check the strength and form before selling.")).toBeVisible();
  await expect(dialog.getByText("Reset")).toHaveCount(0);                                 // its only batch is expired
});

test("POS: a prescription medicine needs the pharmacist's confirmation", async ({ page }) => {
  await page.goto("/sales/pos");
  await page.getByPlaceholder(/Search brand, generic name/).fill("Moxacil");
  await page.getByRole("button", { name: /^Strip/ }).first().click();
  await expect(page.getByText(/pharmacist/i).first()).toBeVisible();
  await expect(page.getByRole("button", { name: /^Charge/ })).toBeDisabled();
});
