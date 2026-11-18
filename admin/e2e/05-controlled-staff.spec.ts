import { expect, test } from "@playwright/test";
import { api, login } from "./helpers";

test.describe.configure({ mode: "serial" });

const inAYear = () => {
  const d = new Date();
  d.setFullYear(d.getFullYear() + 1);
  return d.toISOString().slice(0, 10);
};

test("a controlled medicine is sold only with the pharmacist's confirmation, patient and doctor, and lands in the register", async ({ page }) => {
  await login(page);
  await api(page, "POST", "/api/shifts/open", { opening_cash: 0 });
  const unit = (await api(page, "GET", "/api/units")).body.data?.[0] ?? (await api(page, "GET", "/api/units")).body[0];
  const med = (await api(page, "POST", "/api/medicines", {
    name: "Calmex", strength: "5 mg", dosage_form: "Tablet", unit_id: unit.id, selling_price: "3.00", mrp: "3.00", tax_rate: 0,
    reorder_level: 10, units_per_strip: 10, strips_per_box: 10, requires_prescription: true, is_controlled: true, is_active: true, is_online: false,
  })).body;
  expect(med.id).toBeTruthy();
  const supplier = (await api(page, "POST", "/api/suppliers", { name: "Controlled Supplies", is_active: true })).body;
  const grn = await api(page, "POST", "/api/goods-receipts", {
    supplier_id: supplier.id, received_date: new Date().toISOString().slice(0, 10),
    items: [{ medicine_id: med.id, batch_no: "CALM-1", expiry_date: inAYear(), purchase_unit: "strip", quantity: 5, pack_cost: "20" }],
  });
  expect(grn.status).toBe(201);
  await api(page, "POST", "/api/doctors", { name: "Dr. E2E Rahman", registration_no: "A-90001", phone: "01755555555", speciality: "Medicine" });

  await page.goto("/sales/pos");
  await page.getByPlaceholder(/Search brand, generic name/).fill("Calmex");
  await page.getByRole("button", { name: /^Strip/ }).first().click();                    // 10 tablets x 3.00 = 30.00
  const charge = page.getByRole("button", { name: /^Charge/ });
  await expect(charge).toBeDisabled();                                                    // nothing confirmed yet

  await page.getByRole("checkbox").first().check();                                       // pharmacist confirmed the prescription
  await expect(charge).toBeDisabled();                                                    // patient and doctor are still missing
  await page.getByLabel("Patient name").fill("Karim Uddin");
  await page.getByLabel("Patient phone").fill("01711000111");
  await page.getByLabel("Find doctor").fill("Rahman");
  await page.getByRole("button", { name: /Dr\. E2E Rahman/ }).first().click();
  await page.getByRole("button", { name: "Exact" }).click();
  await expect(charge).toBeEnabled();
  await charge.click();
  await expect(page.getByRole("button", { name: /Print receipt/ })).toBeVisible();

  const reg = (await api(page, "GET", "/api/controlled-register")).body;
  expect(reg.data[0].patient_name).toBe("Karim Uddin");
  expect(reg.data[0].doctor_name).toContain("Rahman");
  expect(reg.data[0].quantity).toBe(10);

  await page.goto("/inventory/controlled-register");
  await expect(page.getByText("Karim Uddin").first()).toBeVisible();
});

test("staff: an Admin creates a cashier who must change the password at the first login; switching off blocks the login", async ({ page, browser }) => {
  await login(page);
  const created = await api(page, "POST", "/api/staff", { name: "E2E Cashier", email: "e2e.cashier@pharmaflow.test", password: "Start-pass-123", roles: ["Cashier"] });
  expect(created.status).toBe(201);

  const ctx = await browser.newContext({ storageState: { cookies: [], origins: [] } });
  const other = await ctx.newPage();
  await other.goto("/login");
  await other.getByPlaceholder("admin@pharmaflow.test").fill("e2e.cashier@pharmaflow.test");
  await other.getByPlaceholder("Enter your password").fill("Start-pass-123");
  await other.getByRole("button", { name: /sign in/i }).click();
  await expect(other.getByText(/change your password|new password/i).first()).toBeVisible({ timeout: 30_000 });
  await ctx.close();

  const id = created.body.id;
  const off = await api(page, "PUT", `/api/staff/${id}`, { name: "E2E Cashier", email: "e2e.cashier@pharmaflow.test", roles: ["Cashier"], is_active: false });
  expect(off.status).toBe(200);
  const ctx2 = await browser.newContext({ storageState: { cookies: [], origins: [] } });
  const blocked = await ctx2.newPage();
  await blocked.goto("/login");
  await blocked.getByPlaceholder("admin@pharmaflow.test").fill("e2e.cashier@pharmaflow.test");
  await blocked.getByPlaceholder("Enter your password").fill("Start-pass-123");
  await blocked.getByRole("button", { name: /sign in/i }).click();
  await expect(blocked).toHaveURL(/login/);
  await expect(blocked.getByText(/switched off|deactivated|disabled|inactive|not active/i).first()).toBeVisible();
  await ctx2.close();
});
