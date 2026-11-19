import { expect, test, type Browser, type APIRequestContext } from "@playwright/test";
import { api, login } from "./helpers";

test.describe.configure({ mode: "serial" });

const BASE = () => `http://127.0.0.1:${process.env.E2E_API_PORT || "8010"}`;
const PASSWORD = "Owner-pass-456";

/** Creates a staff account, sets its own password (a new account must), and returns a page signed in through the real form. */
async function signedInAs(browser: Browser, request: APIRequestContext, adminPage: Parameters<typeof api>[0], role: "Manager" | "Cashier", email: string) {
  const created = await api(adminPage, "POST", "/api/staff", { name: `E2E ${role}`, email, password: "Start-pass-123", roles: [role] });
  expect(created.status).toBe(201);
  const tok = await request.post(`${BASE()}/api/auth/login`, { data: { email, password: "Start-pass-123" }, headers: { Accept: "application/json" } });
  const token = (await tok.json()).token as string;
  const changed = await request.post(`${BASE()}/api/auth/password`, {
    data: { current_password: "Start-pass-123", password: PASSWORD, password_confirmation: PASSWORD },
    headers: { Accept: "application/json", Authorization: `Bearer ${token}` },
  });
  expect(changed.ok()).toBeTruthy();

  const ctx = await browser.newContext({ storageState: { cookies: [], origins: [] } });
  const page = await ctx.newPage();
  await page.goto("/login");
  await page.getByPlaceholder("admin@pharmaflow.test").fill(email);
  await page.getByPlaceholder("Enter your password").fill(PASSWORD);
  await page.getByRole("button", { name: /sign in/i }).click();
  await expect(page).toHaveURL(/dashboard/, { timeout: 30_000 });
  return { page, ctx };
}

async function sellOnAccountInPos(page: import("@playwright/test").Page, phone: string) {
  await page.goto("/dashboard");
  await api(page, "POST", "/api/shifts/open", { opening_cash: 0 });   // fine if this person already has one open
  await page.goto("/sales/pos");
  await expect(page.getByText("Current Order")).toBeVisible();
  await page.getByPlaceholder(/Search brand, generic name/).fill("Seclo");
  await page.getByRole("button", { name: /^Strip/ }).first().click();                    // 10 capsules x 5.00 = 50.00
  await page.getByPlaceholder(/Customer \(optional\)/).fill(phone);
  await page.getByRole("button", { name: /Credit Customer/ }).first().click();
}

test("credit limits: a Cashier is blocked, a Manager allows one sale with a reason, the audit log keeps it, and the settings are read-only for a Manager", async ({ page, browser, request }) => {
  await login(page);
  // The Admin switches limits on and gives the customer a limit of 60.
  const settings = await api(page, "PUT", "/api/settings/business", { shop_name: "PharmaFlow Pharmacy", vat_rate: 0, credit_limit_enabled: true, default_credit_limit: 0 });
  expect(settings.status).toBe(200);
  const customer = (await api(page, "POST", "/api/customers", { name: "Credit Customer", phone: "01755001122", credit_limit: 60 })).body;
  expect(customer.credit.effective_limit).toBe("60.00");

  // A Cashier: 50 on account is fine, the next 50 is over the limit and cannot be overridden.
  const cashier = await signedInAs(browser, request, page, "Cashier", "e2e.cashier2@pharmaflow.test");
  await sellOnAccountInPos(cashier.page, "01755001122");
  await expect(cashier.page.getByTestId("credit-line")).toContainText("left ৳60");
  await cashier.page.getByRole("button", { name: "Due", exact: true }).click();
  await cashier.page.getByRole("button", { name: "Exact" }).click();
  await cashier.page.getByRole("button", { name: /^Charge/ }).click();
  await expect(cashier.page.getByRole("button", { name: /Print receipt/ })).toBeVisible();
  await cashier.page.getByRole("button", { name: "New sale" }).click();

  await sellOnAccountInPos(cashier.page, "01755001122");
  await expect(cashier.page.getByTestId("credit-line")).toContainText("left ৳10");
  await cashier.page.getByRole("button", { name: "Due", exact: true }).click();
  await cashier.page.getByRole("button", { name: "Exact" }).click();
  await cashier.page.getByRole("button", { name: /^Charge/ }).click();
  await expect(cashier.page.getByText(/Credit limit reached/).first()).toBeVisible();     // told why
  await expect(cashier.page.getByText("Over the credit limit")).toHaveCount(0);            // and no way to override
  await cashier.ctx.close();

  // A Manager gets the override dialog and must give a reason.
  const manager = await signedInAs(browser, request, page, "Manager", "e2e.manager2@pharmaflow.test");
  await sellOnAccountInPos(manager.page, "01755001122");
  await manager.page.getByRole("button", { name: "Due", exact: true }).click();
  await manager.page.getByRole("button", { name: "Exact" }).click();
  await manager.page.getByRole("button", { name: /^Charge/ }).click();
  await expect(manager.page.getByText("Over the credit limit")).toBeVisible();
  const allow = manager.page.getByRole("button", { name: "Allow and charge" });
  await expect(allow).toBeDisabled();                                                      // no reason yet
  await manager.page.getByLabel("Credit override reason").fill("Regular customer, pays on Friday");
  await allow.click();
  await expect(manager.page.getByRole("button", { name: /Print receipt/ })).toBeVisible();

  // The settings are visible but read-only for a Manager.
  await manager.page.goto("/settings/business");
  await expect(manager.page.getByLabel("Limit how much a customer may owe")).toBeDisabled();
  await expect(manager.page.getByLabel("Default credit limit (৳)")).toBeDisabled();
  await expect(manager.page.getByLabel("Remove personal text after (days)")).toBeDisabled();
  await expect(manager.page.getByLabel("Customer chat messages: blank the text after (days)")).toBeDisabled();
  await expect(manager.page.getByLabel("Closed AI tasks: blank notes after (days)")).toBeDisabled();
  await manager.ctx.close();

  // The override is in the audit log: who, which customer, how much, why.
  const log = await api(page, "GET", "/api/audit-logs?action=sale&per_page=10");
  const row = log.body.data.find((r: { action: string }) => r.action === "sale.credit_override");
  expect(row).toBeTruthy();
  expect(row.who).toBe("E2E Manager");
  expect(row.meta.customer_id).toBe(customer.id);
  expect(row.meta.reason).toBe("Regular customer, pays on Friday");
  expect(row.meta.amount).toBe("50.00");
});

test("cash paid to a supplier shows as its own line in the shift summary when the Admin switched it on", async ({ page }) => {
  await login(page);
  await api(page, "POST", "/api/shifts/open", { opening_cash: 100 });                      // fine if one is already open
  const supplier = (await api(page, "POST", "/api/suppliers", { name: "Drawer Test Supplier", is_active: true })).body;
  const med = (await api(page, "GET", "/api/pos/search?q=Ibuprofen")).body.data[0];
  const inAYear = new Date(Date.now() + 365 * 86400000).toISOString().slice(0, 10);
  const today = new Date().toISOString().slice(0, 10);
  const grn = await api(page, "POST", "/api/goods-receipts", { supplier_id: supplier.id, received_date: today, items: [{ medicine_id: med.id, batch_no: "DRAWER-1", expiry_date: inAYear, purchase_unit: "unit", quantity: 100, pack_cost: "2" }] });
  expect(grn.status).toBe(201);

  const before = Number((await api(page, "GET", "/api/shifts/current")).body.shift.expected_cash);
  expect((await api(page, "PUT", "/api/settings/business", { shop_name: "PharmaFlow Pharmacy", vat_rate: 0, cash_paid_affects_shift: true })).status).toBe(200);
  expect((await api(page, "POST", "/api/supplier-payments", { supplier_id: supplier.id, amount: 40, method: "cash", paid_date: today })).status).toBe(201);
  expect((await api(page, "POST", "/api/supplier-payments", { supplier_id: supplier.id, amount: 30, method: "bkash", reference: "E2E-BK-DRAWER", paid_date: today })).status).toBe(201);
  const after = (await api(page, "GET", "/api/shifts/current")).body.shift;
  expect(Number(after.expected_cash)).toBeCloseTo(before - 40, 2);                          // only the cash payment
  expect(after.cash_supplier_payments).toBe("40.00");

  await page.goto("/finance/cash-register");
  await expect(page.getByText("Cash paid to suppliers").first()).toBeVisible();
  await expect(page.getByText("Cash paid for expenses").first()).toBeVisible();

  const log = await api(page, "GET", "/api/audit-logs?action=settings&per_page=10");
  const row = log.body.data.find((r: { meta: { changes?: Record<string, unknown> } }) => r.meta?.changes && "cash_paid_affects_shift" in r.meta.changes);
  expect(row.meta.changes.cash_paid_affects_shift).toEqual({ old: "0", new: "1" });
});
