import { expect, test } from "@playwright/test";

// The animations (GSAP). The rest of the suite runs with reduced motion; here motion is ON, and one test checks that reduced motion shows everything at once.

test.describe("motion on", () => {
  test.use({ reducedMotion: "no-preference" });

  test("the page animates without hiding content for good or moving the layout: reveals finish, the header shrinks, the height does not change", async ({ page }) => {
    await page.goto("/");
    await expect(page.locator('[data-section="hero"]')).toBeVisible();
    await page.waitForFunction(() => (window as unknown as { __sfMotion?: string }).__sfMotion === "ok", null, { timeout: 15_000 });
    const before = await page.evaluate(() => document.documentElement.scrollHeight);

    // scroll through the page: every section ends fully visible (opacity 1) and the page height never changes
    await page.evaluate(async () => {
      for (let y = 0; y < document.documentElement.scrollHeight; y += 300) {
        window.scrollTo(0, y);
        await new Promise((r) => setTimeout(r, 60));
      }
    });
    await expect(page.locator(".sf-header")).toHaveClass(/is-shrunk/);
    await expect(async () => {
      const faded = await page.evaluate(() => [...document.querySelectorAll<HTMLElement>("[data-reveal],[data-stagger] > *")].filter((el) => Number(getComputedStyle(el).opacity) < 0.99).length);
      expect(faded).toBe(0);
    }).toPass({ timeout: 10_000 });
    expect(await page.evaluate(() => document.documentElement.scrollHeight)).toBe(before);

    await page.evaluate(() => window.scrollTo(0, 0));
    await expect(page.locator(".sf-header")).not.toHaveClass(/is-shrunk/);
  });

  test("the mobile drawer opens and closes, keeps focus inside, closes with Escape and gives focus back", async ({ page }) => {
    await page.setViewportSize({ width: 375, height: 800 });
    await page.goto("/");
    const open = page.getByTestId("menu-open");
    await open.click();
    const drawer = page.getByTestId("mobile-drawer");
    await expect(drawer).toBeVisible();
    await expect(open).toHaveAttribute("aria-expanded", "true");
    // Tab many times: focus never leaves the drawer
    for (let i = 0; i < 14; i++) {
      await page.keyboard.press("Tab");
      expect(await page.evaluate(() => !!document.activeElement?.closest("#mobile-drawer"))).toBe(true);
    }
    await page.keyboard.press("Escape");
    await expect(drawer).toBeHidden();
    await expect(open).toBeFocused();
  });

  test("add to cart: the badge shows the count and the flying dot is gone afterwards", async ({ page }) => {
    await page.goto("/products");
    await page.getByTestId("product-card").first().click();
    await page.getByTestId("add-to-cart").click();
    await expect(page.getByTestId("cart-count")).toHaveText("1");
    await expect(page.locator("span[aria-hidden='true'][style*='position:fixed']")).toHaveCount(0, { timeout: 5000 });
  });
});

test.describe("reduced motion", () => {
  test.use({ reducedMotion: "reduce" });

  test("everything is shown at once: no inline opacity or transform is left on sections or cards", async ({ page }) => {
    await page.goto("/");
    await expect(page.locator('[data-section="hero"]')).toBeVisible();
    await page.waitForTimeout(1500);
    const touched = await page.evaluate(() => [...document.querySelectorAll<HTMLElement>("[data-reveal],[data-stagger] > *,[data-hero-item]")].filter((el) => el.style.opacity !== "" || el.style.transform !== "").length);
    expect(touched).toBe(0);
    await page.goto("/products");
    await expect(page.getByTestId("product-card").first()).toBeVisible();
    expect(await page.evaluate(() => [...document.querySelectorAll<HTMLElement>("[data-testid=product-card]")].filter((el) => el.style.opacity !== "").length)).toBe(0);
  });
});

test("calm pages carry no reveal attributes: cart, login and tracking", async ({ page }) => {
  for (const path of ["/cart", "/login", "/track"]) {
    await page.goto(path);
    await expect(page.locator("main")).toBeVisible();
    expect(await page.locator("[data-stagger]").count(), path).toBe(0);
  }
});
