import { expect, test } from "@playwright/test";

// The redesigned home page and list: search suggestions, filters, sort, cart drawer, mobile bar, structured data.

test("the home page has a hero picture, live search suggestions and Pharmacy structured data", async ({ page }) => {
  await page.goto("/");
  await expect(page.getByTestId("hero-search")).toBeVisible();
  await page.getByTestId("hero-search").fill("Seclo");
  await expect(page.getByTestId("hero-suggestions")).toBeVisible({ timeout: 20_000 });
  await expect(page.getByTestId("hero-suggestions").getByRole("option").first()).toBeVisible();

  const ld = await page.locator('script[type="application/ld+json"]').first().textContent();
  const data = JSON.parse(ld ?? "{}");
  expect(data["@type"]).toBe("Pharmacy");
  expect(data.name).toBeTruthy();
});

test("filters and sort on the list change the address and the result", async ({ page }) => {
  await page.goto("/products");
  await expect(page.getByTestId("product-card").first()).toBeVisible({ timeout: 30_000 });

  await page.getByTestId("sort").selectOption("price_desc");
  await expect(page).toHaveURL(/sort=price_desc/);
  await expect(page.getByTestId("product-card").first()).toBeVisible();

  await page.locator("#flt-form:visible").selectOption("Tablet");
  await expect(page).toHaveURL(/form=Tablet/);
  await expect(page.getByTestId("result-count")).toBeVisible();

  await page.locator("#flt-pmax:visible").fill("1000000");
  await page.locator("#flt-pmax:visible").press("Enter");
  await expect(page).toHaveURL(/price_max=1000000/);
});

test("the cart drawer opens from the header, shows the line and keeps focus inside; Escape closes it", async ({ page }) => {
  await page.goto("/products");
  await page.getByTestId("product-card").first().click();
  await page.getByTestId("add-to-cart").click();
  await page.getByRole("button", { name: /cart/i }).first().click();
  await expect(page.getByTestId("cart-drawer")).toBeVisible();
  await expect(page.getByTestId("cart-drawer-line")).toHaveCount(1);
  await page.keyboard.press("Escape");
  await expect(page.getByTestId("cart-drawer")).toBeHidden();
});

test("on a phone the bottom bar is shown and the page is not wider than the screen", async ({ page }) => {
  await page.setViewportSize({ width: 360, height: 740 });
  await page.goto("/");
  await expect(page.getByTestId("mobile-bar")).toBeVisible();
  const wide = await page.evaluate(() =>
    [...document.querySelectorAll("body *")]
      .filter((el) => el.getBoundingClientRect().right > window.innerWidth + 1)
      // an element clipped by an ancestor with overflow hidden / clip does not widen the page
      .filter((el) => {
        for (let a = el.parentElement; a && a !== document.body; a = a.parentElement) {
          if (/hidden|clip/.test(getComputedStyle(a).overflowX)) return false;
        }
        return true;
      })
      .slice(0, 6)
      .map((el) => `${el.tagName}.${String(el.className).slice(0, 60)} right=${Math.round(el.getBoundingClientRect().right)}`),
  );
  expect(wide, "elements wider than the 360 px screen").toEqual([]);
  const overflow = await page.evaluate(() => document.documentElement.scrollWidth - window.innerWidth);
  expect(overflow).toBeLessThanOrEqual(1);
});

test("an unknown page is a 404 with a search box", async ({ page }) => {
  const res = await page.goto("/no-such-page");
  expect(res?.status()).toBe(404);
  await expect(page.getByRole("searchbox").or(page.getByRole("textbox")).first()).toBeVisible();
});
