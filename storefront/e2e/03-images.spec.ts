import { expect, test } from "@playwright/test";

// A medicine without a photo shows a drawing for its dosage form (never a broken or empty picture), in a box of a fixed shape.

test("the product list shows a placeholder drawing in a fixed 4:3 box for medicines that have no photo", async ({ page }) => {
  await page.goto("/products");
  const first = page.getByTestId("medicine-image").first();
  await expect(first).toBeVisible();
  await expect(first.locator("svg[data-placeholder]")).toBeVisible();
  await expect(page.locator("[data-testid=medicine-photo]")).toHaveCount(0);        // the demo data has no photos

  // every card has the same box shape, so the grid cannot jump around
  const boxes = await page.getByTestId("medicine-image").evaluateAll((els) => els.map((e) => Math.round((e.clientWidth / e.clientHeight) * 100) / 100));
  expect(boxes.length).toBeGreaterThan(2);
  for (const ratio of boxes) expect(ratio).toBeCloseTo(4 / 3, 1);
});

test("a product page shows the drawing for its form and no broken image", async ({ page }) => {
  await page.goto("/products");
  await page.getByRole("link", { name: /Napa/ }).first().click();
  await expect(page.getByTestId("medicine-image").first().locator("svg[data-placeholder]")).toBeVisible();   // the first box is the product itself (alternatives follow)
  const broken = await page.evaluate(() => [...document.images].filter((i) => i.complete && i.naturalWidth === 0).length);
  expect(broken).toBe(0);
});
