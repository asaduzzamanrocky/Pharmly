import { expect, test } from "@playwright/test";
import { login, loginWithForm } from "./helpers";

test.describe.configure({ mode: "serial" });

test.describe("login screen", () => {
  test.use({ storageState: { cookies: [], origins: [] } });

  test("a wrong password is refused and the right one opens the dashboard", async ({ page }) => {
    await page.goto("/login");
    await page.getByPlaceholder("admin@pharmaflow.test").fill("admin@pharmaflow.test");
    await page.getByPlaceholder("Enter your password").fill("not-the-password");
    await page.getByRole("button", { name: /sign in/i }).click();
    await expect(page).toHaveURL(/login/);
    await loginWithForm(page);
  });
});

test("a signed-in staff member sees the dashboard", async ({ page }) => {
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
  await expect(page.getByTestId("pos-suggested-title")).toHaveCount(0);      // the "often sold" list gives way to the search results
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
