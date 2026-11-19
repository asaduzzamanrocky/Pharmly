import { expect, test } from "@playwright/test";
import { login } from "./helpers";

// Every item in the sidebar menu (and the links in the header menu) must open a real page, never the 404 screen.
test("every menu item opens without a 404", async ({ page }) => {
  test.setTimeout(300_000);   // the dev server compiles each page on its first visit
  await login(page);
  const nav = page.locator("aside nav");
  await expect(nav).toBeVisible();
  // Open every group in turn (only one stays open at a time) and collect all the links.
  const found = new Set<string>();
  const collect = async () => {
    for (const h of await page.locator("aside a[href^='/']").evaluateAll((els) => els.map((e) => (e as HTMLAnchorElement).getAttribute("href") as string))) found.add(h);
  };
  await collect();
  const groups = nav.locator("button");
  const count = await groups.count();
  for (let i = 0; i < count; i++) {
    await groups.nth(i).click();
    await collect();
  }
  const hrefs = [...found].filter((h) => h !== "/dashboard" || true);
  expect(hrefs.length).toBeGreaterThan(20);

  // Parent menu entries open their first child, so they are links too. Open every group so all children are in the page.
  for (const href of hrefs) {
    const res = await page.goto(href, { timeout: 30_000 });
    expect(res?.status(), href).toBeLessThan(400);
    await expect(page.getByText(/this page could not be found|404/i), href).toHaveCount(0);
    await expect(page.locator("main, h1, h2").first(), href).toBeVisible();
  }

  // The header user menu: My Profile must work (it is how a user changes their own password).
  await page.goto("/profile");
  await expect(page.getByText("Change password").first()).toBeVisible();
});

test("the theme switch changes the page and is remembered after a reload", async ({ page }) => {
  await login(page);
  const html = page.locator("html");
  await expect(html).not.toHaveClass(/dark/);
  await page.getByLabel("Toggle theme").click();
  await expect(html).toHaveClass(/dark/);
  await page.reload();
  await expect(html).toHaveClass(/dark/);
  await page.getByLabel("Toggle theme").click();
  await expect(html).not.toHaveClass(/dark/);
});

test("the sidebar opens the group of the current page and lets you open another group", async ({ page }) => {
  await login(page);
  await page.goto("/sales/pos");
  await expect(page.locator("aside a[href='/sales/all']")).toBeVisible();          // Sales group open for this page
  await page.locator("aside nav button", { hasText: "Inventory" }).click();
  await expect(page.locator("aside a[href='/inventory/medicines']")).toBeVisible();
  await page.goto("/purchases/orders");
  await expect(page.locator("aside a[href='/purchases/suppliers']")).toBeVisible(); // follows the new page
});
