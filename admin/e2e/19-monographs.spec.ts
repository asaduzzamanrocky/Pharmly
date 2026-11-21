import { expect, test } from "@playwright/test";
import { login } from "./helpers";

test.describe.configure({ mode: "serial" });

// The openFDA draft button is NOT clicked here: tests make no network call (the importer has fixture-based backend tests).

test("medicine descriptions: write a text for a generic, it is a draft, a pharmacist marks it reviewed, any later edit sets it back to draft", async ({ page }) => {
  await login(page);
  await page.goto("/inventory/monographs");
  await expect(page.getByTestId("coverage")).toBeVisible();
  await expect(page.getByTestId("gate-explain")).toBeVisible();                       // an Admin is told why imported medicines are not visible online yet

  await page.getByPlaceholder("Search a generic").fill("Paracetamol");
  await page.getByTestId("mono-row-Paracetamol").getByRole("link", { name: "Paracetamol" }).click();
  await expect(page.getByTestId("mono-status")).toContainText("No text yet");

  const box = page.getByTestId("overview-en");
  await box.click();
  await box.pressSequentially("E2E overview of paracetamol.");
  await page.getByTestId("mono-save").click();
  await expect(page.getByText("Saved").first()).toBeVisible();
  await expect(page.getByTestId("mono-status")).toContainText("Draft");

  page.once("dialog", (d) => d.accept());
  await page.getByTestId("mono-review").click();
  await expect(page.getByTestId("mono-status")).toContainText("Reviewed");

  // any later edit sets it back to draft
  const again = page.getByTestId("overview-en");
  await again.click();
  await again.pressSequentially(" More.");
  await page.getByTestId("mono-save").click();
  await expect(page.getByTestId("mono-status")).toContainText("Draft");

  // review it again for the next tests
  page.once("dialog", (d) => d.accept());
  await page.getByTestId("mono-review").click();
  await expect(page.getByTestId("mono-status")).toContainText("Reviewed");

  // the queue shows it as reviewed, with who and when
  await page.goto("/inventory/monographs");
  await page.getByLabel(/Best-selling and stocked first/).uncheck();      // that list leaves out generics that already have a reviewed text
  await page.getByTestId("status-filter").selectOption("reviewed");
  await expect(page.getByTestId("mono-row-Paracetamol")).toContainText("Reviewed");
});

test("the POS shows the reviewed description to the pharmacist and only the state for a generic without one", async ({ page }) => {
  await login(page);
  await page.goto("/sales/pos");
  if (await page.getByText("No open cash register shift").isVisible().catch(() => false)) {
    await page.getByLabel("Opening cash").fill("100");
    await page.getByRole("button", { name: /open shift/i }).click();
    await expect(page.getByText("Current Order")).toBeVisible();
  }
  await page.getByPlaceholder(/Search brand, generic name/).fill("Napa");
  await page.getByTestId("pos-info").first().click();
  await expect(page.getByTestId("pos-description")).toContainText("E2E overview of paracetamol");
  await page.keyboard.press("Escape");

  await page.getByPlaceholder(/Search brand, generic name/).fill("Ibuprofen");
  await expect(page.getByText("Napa")).toHaveCount(0);                   // the new results have replaced the old ones
  await page.getByTestId("pos-info").first().click();
  await expect(page.getByTestId("pos-description-none")).toBeVisible();
});
