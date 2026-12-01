import { expect, test, type Page } from "@playwright/test";
import { signUpAndVerify } from "./helpers";

// A signed-in customer's cart follows them: a guest cart joins it at sign-in, signing out empties the browser, signing in again (or another
// device) brings it back.

const cartLines = (page: Page) => page.getByTestId("cart-line");

test("a guest cart is saved at sign-up, cleared on logout and brought back at the next login", async ({ page }) => {
  // a guest puts something in the cart
  await page.goto("/products");
  await page.getByRole("link", { name: /Napa/ }).first().click();
  await page.getByTestId("add-to-cart").click();
  await page.goto("/cart");
  await expect(cartLines(page)).toHaveCount(1);

  // signing up merges it into the saved cart
  const saved = page.waitForResponse((r) => r.url().endsWith("/api/store/me/cart/merge") && r.ok());
  await signUpAndVerify(page, "01700000555", "Cart Customer");
  await saved;

  // another "device": nothing in the browser, the saved cart comes back
  await page.evaluate(() => {
    localStorage.removeItem("pf_cart");
    localStorage.removeItem("pf_cart_meta");
  });
  await page.goto("/cart");
  await expect(cartLines(page)).toHaveCount(1, { timeout: 20_000 });

  // a change is saved
  const put = page.waitForResponse((r) => r.url().endsWith("/api/store/me/cart") && r.request().method() === "PUT" && r.ok());
  await page.getByRole("spinbutton").first().fill("2");
  await put;

  // logout empties this browser
  await page.getByText("Log out").first().click();
  await expect.poll(() => page.evaluate(() => JSON.parse(localStorage.getItem("pf_cart") ?? "[]").length)).toBe(0);
  await page.goto("/cart");
  await expect(cartLines(page)).toHaveCount(0);

  // logging in again brings it back with the changed quantity
  await page.goto("/login");
  await page.getByLabel(/mobile number|phone/i).fill("01700000555");
  await page.getByLabel("Password").fill("secret-pass-1");
  await page.getByRole("button", { name: /log in|sign in/i }).click();
  await expect(page.getByText("Log out").first()).toBeVisible({ timeout: 30_000 });
  await page.goto("/cart");
  await expect(cartLines(page)).toHaveCount(1, { timeout: 20_000 });
  await expect(page.getByRole("spinbutton").first()).toHaveValue("2");
});

test("something added while the saved cart is still on its way is not lost", async ({ page }) => {
  await signUpAndVerify(page, "01700000556", "Slow Network");

  // the next read of the saved cart is held back for a few seconds
  let release: () => void = () => {};
  const held = new Promise<void>((r) => (release = r));
  await page.route("**/api/store/me/cart", async (route) => {
    if (route.request().method() === "GET") await held;
    await route.continue();
  });

  await page.goto("/products");
  await page.getByRole("link", { name: /Napa/ }).first().click();
  const saved = page.waitForResponse((r) => r.url().endsWith("/api/store/me/cart") && r.request().method() === "PUT" && r.ok());
  await page.getByTestId("add-to-cart").click();
  await expect(page.getByTestId("cart-count")).toHaveText("1");
  release(); // the (empty) saved cart arrives after the customer added something
  await saved; // and what they added is saved
  await expect(page.getByTestId("cart-count")).toHaveText("1");
  await page.goto("/cart");
  await expect(cartLines(page)).toHaveCount(1, { timeout: 20_000 });
});

