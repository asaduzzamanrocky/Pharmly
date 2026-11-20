import { expect, test } from "@playwright/test";
import { signUpAndVerify, staff, staffToken } from "./helpers";

test.describe.configure({ mode: "serial" });

const PHONE = "01755500002";
let orderNo = "";

test("Call and WhatsApp buttons from the shop identity are on the medicine page and at checkout, with Open now / Closed now", async ({ page, request }) => {
  const token = await staffToken(request);
  const day = { mode: "hours", ranges: [{ open: "00:00", close: "23:59" }] };
  const saved = await staff(request, token, "put", "/api/settings/identity", {
    shop_name: "E2E Pharmacy", shop_phone: "01711223344", whatsapp: "01811223344", shop_address: "1 Test Road, Dhaka", licence_no: "DGDA-E2E",
    opening_hours: { sat: day, sun: day, mon: day, tue: day, wed: day, thu: day, fri: day },
  });
  expect(saved.status, JSON.stringify(saved.body)).toBe(200);

  await page.goto("/products");
  await page.getByRole("link", { name: /Napa/ }).first().click();
  const help = page.getByTestId("product-help");
  await expect(help).toBeVisible();
  await expect(help.getByTestId("call-button")).toHaveAttribute("href", "tel:+8801711223344");
  await expect(help.getByTestId("whatsapp-button")).toHaveAttribute("href", "https://wa.me/8801811223344");
  await expect(help.getByTestId("whatsapp-button")).toHaveAttribute("rel", /noopener/);
  await expect(help.getByTestId("open-status")).toHaveAttribute("data-open", "yes");          // open 00:00 to 23:59 every day

  // the footer has them too, with the hours
  // (the footer is drawn by the server, which refreshes the shop settings every 10 seconds)
  await expect(async () => {
    await page.reload();
    await expect(page.locator("footer").getByTestId("call-button")).toBeVisible({ timeout: 1000 });
  }).toPass({ timeout: 30_000 });
  await expect(page.locator("footer").getByTestId("opening-hours")).toContainText("12:00 AM");

  // at checkout
  await signUpAndVerify(page, PHONE);
  await page.goto("/products?search=Napa");
  await page.getByRole("link", { name: /Napa/ }).first().click();
  await page.getByRole("button", { name: "Add to cart" }).first().click();
  await page.goto("/checkout");
  const co = page.getByTestId("checkout-help");
  await expect(co.getByTestId("call-button")).toHaveAttribute("href", "tel:+8801711223344");
  await expect(co.getByTestId("whatsapp-button")).toBeVisible();

  // place the order for the tracking test
  await page.getByPlaceholder("Recipient name").fill("Rahim Uddin");
  await page.getByPlaceholder("Phone", { exact: true }).fill(PHONE);
  await page.getByPlaceholder("House, road, village").fill("House 12, Road 4, Secret Lane");
  await page.getByPlaceholder("Area / thana").fill("Mirpur");
  await page.getByPlaceholder("City / district").fill("Dhaka");
  await page.getByRole("button", { name: "Place order" }).click();
  await expect(page).toHaveURL(/orders\/ON-/, { timeout: 30_000 });
  orderNo = page.url().split("/orders/")[1].split("?")[0];
});

test("a shop with no WhatsApp number shows only the Call button", async ({ page, request }) => {
  const token = await staffToken(request);
  expect((await staff(request, token, "put", "/api/settings/identity", { shop_name: "E2E Pharmacy", whatsapp: "" })).status).toBe(200);
  await expect(async () => {
    await page.goto("/");
    await expect(page.locator("footer").getByTestId("call-button")).toBeVisible({ timeout: 1000 });
    await expect(page.locator("footer").getByTestId("whatsapp-button")).toHaveCount(0, { timeout: 1000 });
  }).toPass({ timeout: 30_000 });
  expect((await staff(request, token, "put", "/api/settings/identity", { shop_name: "E2E Pharmacy", whatsapp: "01811223344" })).status).toBe(200);
});

test("order tracking: no login; a wrong pair shows the same message; the right pair shows the status, the area (not the street) and the invoice link", async ({ page }) => {
  expect(orderNo).toMatch(/^ON-/);
  await page.context().clearCookies();
  await page.goto("/track");
  await page.evaluate(() => localStorage.clear());
  await page.reload();
  await expect(page.getByTestId("track-page")).toBeVisible();

  // a wrong phone, and an unknown order number: one and the same message
  await page.getByTestId("track-order-no").fill(orderNo);
  await page.getByTestId("track-phone").fill("01999999999");
  await page.getByTestId("track-submit").click();
  const wrong = await page.getByTestId("track-error").innerText();
  expect(wrong).toContain("could not find an order");
  await page.getByTestId("track-order-no").fill("ON-20990101-999999");
  await page.getByTestId("track-phone").fill(PHONE);
  await page.getByTestId("track-submit").click();
  await expect(page.getByTestId("track-error")).toHaveText(wrong);
  await expect(page.getByTestId("track-result")).toHaveCount(0);

  // the right pair
  await page.getByTestId("track-order-no").fill(orderNo.toLowerCase());
  await page.getByTestId("track-phone").fill("+880 1755-500002");
  await page.getByTestId("track-submit").click();
  const result = page.getByTestId("track-result");
  await expect(result).toBeVisible();
  await expect(page.getByTestId("track-status")).toHaveText("Order received");
  await expect(result).toContainText("Napa");
  await expect(result).toContainText("Mirpur");
  await expect(result).not.toContainText("Secret Lane");                                    // the street is not shown
  const invoice = page.getByTestId("track-invoice");
  await expect(invoice).toHaveAttribute("href", /^\/api\/store\/track\/invoice\/\d+\?.*signature=/);
  const pdf = await page.request.get((await invoice.getAttribute("href")) as string);
  expect(pdf.status()).toBe(200);
  expect(pdf.headers()["content-type"]).toContain("application/pdf");
});

test("tracking is limited: the eleventh try from one address in a minute is refused with a clear message", async ({ page }) => {
  await page.goto("/track");
  for (let i = 0; i < 12; i++) {
    await page.getByTestId("track-order-no").fill(`ON-LIMIT-${i}`);
    await page.getByTestId("track-phone").fill("01700000000");
    await page.getByTestId("track-submit").click();
    await expect(page.getByTestId("track-error")).toBeVisible();
  }
  await expect(page.getByTestId("track-error")).toContainText("Too many tries");
});
