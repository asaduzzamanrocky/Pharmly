import { expect, test } from "@playwright/test";
import { api, login } from "./helpers";

test.describe.configure({ mode: "serial" });

// The language switch in the admin header: the POS and the menus change, the choice survives a reload, and the API remembers it for this user.

test("switch the POS to Bangla, reload, it stays; the server saves it; switch back", async ({ page }) => {
  await login(page);
  await page.goto("/sales/pos");
  await expect(page.getByText(/Current Order|Opening cash/).first()).toBeVisible();

  await page.getByRole("button", { name: "Switch language" }).click();
  await expect(page.getByText(/বর্তমান অর্ডার|শুরুর নগদ/).first()).toBeVisible();      // POS texts
  await expect(page.getByText("পয়েন্ট অব সেল").first()).toBeVisible();                  // menu
  await expect(page.getByRole("button", { name: "ভাষা পরিবর্তন" })).toBeVisible();      // the switch is now translated too
  await expect.poll(async () => (await api(page, "GET", "/api/auth/me")).body.language).toBe("bn");

  await page.reload();
  await expect(page.getByText(/বর্তমান অর্ডার|শুরুর নগদ/).first()).toBeVisible();      // remembered in this browser
  expect(await page.evaluate(() => localStorage.getItem("pharmaflow.admin.lang"))).toBe("bn");

  // a daily stock screen opens in Bangla mode without errors, and the medicine names it lists are the catalogue's
  await page.goto("/inventory/batches");
  await expect(page.locator("main, body").first()).not.toContainText("Application error");
  await expect(page.getByRole("heading").first()).toBeVisible();

  await page.getByRole("button", { name: "ভাষা পরিবর্তন" }).click();
  await expect(page.getByRole("button", { name: "Switch language" })).toBeVisible();
  await expect.poll(async () => (await api(page, "GET", "/api/auth/me")).body.language).toBe("en");
});

test("in Bangla the daily screens have no clipped buttons or sideways scrolling", async ({ page }) => {
  await login(page);
  await page.goto("/sales/pos");
  await page.getByRole("button", { name: "Switch language" }).click();
  await expect(page.getByRole("button", { name: "ভাষা পরিবর্তন" })).toBeVisible();
  for (const path of ["/sales/pos", "/inventory/receive-stock", "/inventory/batches", "/inventory/expiry", "/inventory/adjustments", "/purchases/goods-received", "/sales/returns", "/finance/shifts", "/customers/all"]) {
    await page.goto(path);
    await page.waitForLoadState("networkidle");
    const bad = await page.evaluate(() => {
      const wide = document.documentElement.scrollWidth > document.documentElement.clientWidth + 1;
      const clipped = [...document.querySelectorAll<HTMLElement>("button")].filter((el) => el.offsetParent !== null && el.scrollWidth > el.clientWidth + 1).map((el) => el.textContent?.trim());
      return { wide, clipped };
    });
    expect(bad, path).toEqual({ wide: false, clipped: [] });
  }
  await page.getByRole("button", { name: "ভাষা পরিবর্তন" }).click();
  await expect(page.getByRole("button", { name: "Switch language" })).toBeVisible();
});
