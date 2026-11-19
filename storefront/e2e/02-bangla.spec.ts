import { expect, test } from "@playwright/test";

test.describe.configure({ mode: "serial" });

// The language switch in the storefront header: the page changes, the choice is remembered (cookie), medicine names stay as in the catalogue.

test("switch the storefront to Bangla, it stays after a reload and on other pages, and back to English", async ({ page }) => {
  await page.goto("/products");
  await expect(page.getByText("Napa").first()).toBeVisible();
  const english = await page.locator("header").innerText();

  await page.getByRole("button", { name: "Switch language" }).click();
  await expect(page.locator("header")).toContainText("ঔষধ");                      // nav.home, reviewed Bangla
  expect(await page.locator("header").innerText()).not.toBe(english);
  await expect(page.getByText("Napa").first()).toBeVisible();                       // the medicine name is never translated
  expect((await page.context().cookies()).find((c) => c.name === "lang")?.value).toBe("bn");

  await page.reload();
  await expect(page.locator("header")).toContainText("ঔষধ");                      // remembered
  await page.goto("/cart");
  await expect(page.locator("header")).toContainText("ঔষধ");                      // and on another page
  await expect(page.locator("html")).toHaveAttribute("lang", "bn");

  await page.getByRole("button", { name: "ভাষা পরিবর্তন" }).or(page.getByRole("button", { name: "Switch language" })).first().click();
  await expect(page.locator("html")).toHaveAttribute("lang", "en");
  await expect(page.locator("header")).toContainText("Medicines");
});

test("in Bangla nothing is cut off: no sideways scrolling and no clipped buttons, on a phone and on a desktop", async ({ page }) => {
  await page.context().addCookies([{ name: "lang", value: "bn", url: "http://localhost:3011" }]).catch(() => {});
  for (const size of [{ width: 375, height: 800 }, { width: 1280, height: 800 }]) {
    await page.setViewportSize(size);
    for (const path of ["/", "/products", "/cart", "/login"]) {
      await page.goto(path);
      await page.getByRole("button", { name: /Switch language|ভাষা পরিবর্তন/ }).first().waitFor();
      if ((await page.locator("html").getAttribute("lang")) !== "bn") await page.getByRole("button", { name: /Switch language|ভাষা পরিবর্তন/ }).first().click();
      const bad = await page.evaluate(() => {
        const wide = document.documentElement.scrollWidth > document.documentElement.clientWidth + 1;
        const clipped = [...document.querySelectorAll<HTMLElement>("button, a.btn, .btn")].filter((el) => el.offsetParent !== null && el.scrollWidth > el.clientWidth + 1).map((el) => el.textContent?.trim());
        return { wide, clipped };
      });
      expect(bad, `${path} at ${size.width}px`).toEqual({ wide: false, clipped: [] });
    }
  }
});
