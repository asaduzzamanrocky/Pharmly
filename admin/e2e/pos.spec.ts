import { expect, test } from "@playwright/test";
import { login } from "./helpers";

test.describe.configure({ mode: "serial" });

test("a staff member can log in and sees the dashboard", async ({ page }) => {
  await login(page);
  await expect(page.getByText("Dashboard").first()).toBeVisible();
});

test("POS: open a shift, sell a strip and a tablet, pay cash, get a receipt", async ({ page }) => {
  await login(page);
  await page.goto("/sales/pos");

  // No sale without an open cash register shift.
  await expect(page.getByText("No open cash register shift")).toBeVisible();
  await page.getByLabel("Opening cash").fill("100");
  await page.getByRole("button", { name: /open shift/i }).click();
  await expect(page.getByText("Current Order")).toBeVisible();

  await page.getByPlaceholder(/Search brand, generic name/).fill("Napa");
  const card = page.locator("div").filter({ hasText: /^Napa 500 mg/ }).first();
  await expect(page.getByText("Napa").first()).toBeVisible();
  await page.getByRole("button", { name: /^Strip/ }).first().click();
  await page.getByRole("button", { name: /^Tablet/ }).first().click();
  void card;

  // 1 strip of 10 at 1.20 = 12.00, plus 1 tablet at 1.20 = 13.20
  await expect(page.getByText("Charge").first()).toContainText("13.20");
  await page.getByRole("button", { name: "Exact" }).click();
  await page.getByRole("button", { name: /^Charge/ }).click();
  await expect(page.getByRole("button", { name: /Print receipt/ })).toBeVisible();
  await expect(page.getByText("INV-").first()).toBeVisible();
});
