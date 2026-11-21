import { expect, test } from "@playwright/test";
import { API, PNG, signUpAndVerify, staff, staffToken } from "./helpers";

test.describe.configure({ mode: "serial" });

const PHONE = "01712345678";

test("home page, catalogue and the pharmacy licence in the footer", async ({ page }) => {
  await page.goto("/");
  await expect(page.getByRole("heading").first()).toBeVisible();
  await page.goto("/products");
  await expect(page.getByText("Napa").first()).toBeVisible();
  await expect(page.locator("footer")).toContainText(/licen/i);
});

test("an out-of-stock product page shows level-1 alternatives only", async ({ page, request }) => {
  // Take Napa out of stock through the staff API (stock adjustments), then open its page.
  const token = await staffToken(request);
  const found = await request.get(`${API}/api/store/products?search=Napa&per_page=40`, { headers: { Accept: "application/json" } });
  const napa = (await found.json()).data.find((p: { name: string; strength: string }) => p.name === "Napa" && p.strength === "500 mg");
  expect(napa).toBeTruthy();
  const batches = (await staff(request, token, "get", "/api/batches?search=Napa&per_page=50")).body.data;
  for (const b of batches.filter((x: { medicine: { name: string; strength: string } }) => x.medicine.name === "Napa" && x.medicine.strength === "500 mg")) {
    await staff(request, token, "post", "/api/stock-adjustments", { batch_id: b.id, direction: "decrease", purchase_unit: "unit", quantity: b.qty_available, reason: "E2E: sell out" });
  }
  // (the product page is cached for up to 10 seconds by the storefront server: reload until it shows the new stock)
  await expect(async () => {
    await page.goto(`/products/${napa.id}`);
    await expect(page.getByText("Out of stock").first()).toBeVisible({ timeout: 1500 });
  }).toPass({ timeout: 30_000 });
  await expect(page.getByText("Available alternatives")).toBeVisible();
  await expect(page.getByText(/Paracetamol/).first()).toBeVisible();        // same generic, strength and form, in stock
});

test("sign up, verify the phone with the code from the SMS log, then order cash on delivery", async ({ page, request }) => {
  await signUpAndVerify(page, PHONE);

  await page.goto("/products?search=Seclo");
  await page.getByRole("link", { name: /Seclo/ }).first().click();
  await page.getByRole("button", { name: "Add to cart" }).first().click();
  await page.goto("/cart");
  await expect(page.locator("main").getByText(/Seclo/).first()).toBeVisible();
  await page.getByRole("link", { name: /Checkout/ }).first().click();

  await page.getByPlaceholder("Recipient name").fill("Rahim Uddin");
  await page.getByPlaceholder("Phone", { exact: true }).fill(PHONE);
  await page.getByPlaceholder("House, road, village").fill("House 12, Road 4, Mirpur");
  await page.getByPlaceholder("Area / thana").fill("Mirpur");
  await page.getByPlaceholder("City / district").fill("Dhaka");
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
  expect((await staff(request, token, "put", "/api/settings/business", { shop_name: "PharmaFlow Pharmacy", vat_rate: 0, online_rx_enabled: true })).status).toBe(200);

  await page.goto("/login");
  await page.getByLabel("Mobile number").fill(PHONE);
  await page.getByLabel("Password").fill("secret-pass-1");
  await page.getByRole("button", { name: /log in|sign in/i }).last().click();
  await expect(page.getByText("Log out").first()).toBeVisible();

  await page.goto("/products?search=Moxacil");
  await page.getByRole("link", { name: /Moxacil/ }).first().click();
  await expect(page.getByText("Prescription required")).toBeVisible();
  await page.getByRole("button", { name: "Add to cart" }).first().click();
  await page.goto("/checkout");
  await page.getByPlaceholder("Recipient name").fill("Rahim Uddin");
  await page.getByPlaceholder("Phone", { exact: true }).fill(PHONE);
  await page.getByPlaceholder("House, road, village").fill("House 12, Road 4, Mirpur");
  await page.getByPlaceholder("Area / thana").fill("Mirpur");
  await page.getByPlaceholder("City / district").fill("Dhaka");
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
