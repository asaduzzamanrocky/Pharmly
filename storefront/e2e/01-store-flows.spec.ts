import { expect, test } from "@playwright/test";
import { PNG, signUpAndVerify, staff, staffToken } from "./helpers";

test.describe.configure({ mode: "serial" });

const PHONE = "01712345678";

test("home page, catalogue and the pharmacy licence in the footer", async ({ page }) => {
  await page.goto("/");
  await expect(page.getByRole("heading").first()).toBeVisible();
  await page.goto("/products");
  await expect(page.getByText("Napa").first()).toBeVisible();
  await expect(page.locator("footer")).toContainText(/licen/i);
});

test("an out-of-stock product shows level-1 alternatives only", async ({ page }) => {
  await page.goto("/products?search=Ace");
  const link = page.getByRole("link", { name: /Ace/ }).first();
  await link.click();
  await expect(page.getByText("Out of stock").first()).toBeVisible();
  await expect(page.getByText("Available alternatives")).toBeVisible();
  await expect(page.getByText(/Napa|Paracetamol/).first()).toBeVisible();
});

test("sign up, verify the phone with the code from the SMS log, then order cash on delivery", async ({ page, request }) => {
  await signUpAndVerify(page, PHONE);

  await page.goto("/products?search=Paracetamol");
  await page.getByRole("link", { name: /Paracetamol/ }).first().click();
  await page.getByRole("button", { name: "Add to cart" }).first().click();
  await page.goto("/cart");
  await expect(page.getByText(/Paracetamol/).first()).toBeVisible();
  await page.getByRole("link", { name: /Checkout/ }).first().click();

  await page.getByLabel("Recipient name").fill("Rahim Uddin");
  await page.getByLabel("Phone").first().fill(PHONE);
  await page.getByLabel("Delivery address").fill("House 12, Road 4, Mirpur");
  await page.getByLabel("Area / thana").fill("Mirpur");
  await page.getByRole("button", { name: "Place order" }).click();
  await expect(page).toHaveURL(/orders\/ON-/, { timeout: 30_000 });

  // The shop confirms: stock is taken only now.
  const token = await staffToken(request);
  const orderNo = page.url().split("/orders/")[1].split("?")[0];
  const list = await staff(request, token, "get", `/api/online-orders?search=${orderNo}`);
  const order = list.body.data[0];
  expect(order.status).toBe("pending");
  const confirmed = await staff(request, token, "post", `/api/online-orders/${order.id}/confirm`);
  expect(confirmed.status).toBe(200);
  await page.reload();
  await expect(page.getByText(/confirmed/i).first()).toBeVisible();
});

test("a prescription order stays on hold until the pharmacist verifies the uploaded prescription", async ({ page, request }) => {
  const token = await staffToken(request);
  expect((await staff(request, token, "put", "/api/settings/business", { online_rx_enabled: "1" })).status).toBe(200);

  await page.goto("/login");
  await page.getByLabel("Mobile number").fill(PHONE);
  await page.getByLabel("Password").fill("secret-pass-1");
  await page.getByRole("button", { name: /log in|sign in/i }).click();

  await page.goto("/products?search=Moxacil");
  await page.getByRole("link", { name: /Moxacil/ }).first().click();
  await expect(page.getByText("Prescription required")).toBeVisible();
  await page.getByRole("button", { name: "Add to cart" }).first().click();
  await page.goto("/checkout");
  await page.getByLabel("Recipient name").fill("Rahim Uddin");
  await page.getByLabel("Phone").first().fill(PHONE);
  await page.getByLabel("Delivery address").fill("House 12, Road 4, Mirpur");
  await page.getByLabel("Area / thana").fill("Mirpur");
  await page.locator('input[type="file"]').setInputFiles({ name: "rx.png", mimeType: "image/png", buffer: PNG });
  await page.getByRole("button", { name: "Place order" }).click();
  await expect(page).toHaveURL(/orders\/ON-/, { timeout: 30_000 });

  const orderNo = page.url().split("/orders/")[1].split("?")[0];
  const order = (await staff(request, token, "get", `/api/online-orders?search=${orderNo}`)).body.data[0];
  expect(order.status).toBe("on_hold");
  // Confirming is refused while the prescription is unverified.
  expect((await staff(request, token, "post", `/api/online-orders/${order.id}/confirm`)).status).toBe(422);

  const rx = (await staff(request, token, "get", "/api/prescriptions?status=pending")).body.data[0];
  expect(rx).toBeTruthy();
  expect((await staff(request, token, "post", `/api/prescriptions/${rx.id}/verify`, { doctor_name: "Dr. E2E", issued_date: new Date().toISOString().slice(0, 10) })).status).toBe(200);
  expect((await staff(request, token, "post", `/api/online-orders/${order.id}/confirm`)).status).toBe(200);
  await page.reload();
  await expect(page.getByText(/confirmed/i).first()).toBeVisible();
});
