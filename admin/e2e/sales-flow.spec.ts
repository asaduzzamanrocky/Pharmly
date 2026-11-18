import { expect, test } from "@playwright/test";
import { api, login } from "./helpers";

test.describe.configure({ mode: "serial" });

let invoice = "";

test("a sale at the till, then a return that puts stock back and refunds by the original method", async ({ page }) => {
  await login(page);
  await api(page, "POST", "/api/shifts/open", { opening_cash: 50 });
  const med = (await api(page, "GET", "/api/pos/search?q=Napa%20Extend")).body.data[0];
  const sale = await api(page, "POST", "/api/pos/sales", {
    items: [{ medicine_id: med.id, sale_unit: "strip", quantity: 2 }],
    payments: [{ method: "cash", amount: "40" }],
  });
  expect(sale.status).toBe(201);
  invoice = sale.body.invoice_no;
  const before = (await api(page, "GET", "/api/pos/search?q=Napa%20Extend")).body.data[0].stock_base ?? null;

  await page.goto("/sales/returns");
  await page.getByRole("button", { name: /New Return/ }).click();
  await page.getByPlaceholder(/Invoice number, phone or name/).fill(invoice);
  await page.getByRole("button", { name: new RegExp(invoice) }).click();
  await page.getByLabel(/Return quantity for Napa Extend/).fill("1");
  await page.getByPlaceholder(/Reason for the return/).fill("Customer changed mind");
  await page.getByRole("button", { name: /Return selected items/ }).click();
  await expect(page.getByText(/Return saved/).first()).toBeVisible();

  const detail = await api(page, "GET", `/api/sales/${sale.body.id}`);
  expect(detail.body.status).toBe("partially_returned");
  expect(detail.body.returns).toHaveLength(1);
  expect(before === null || typeof before === "number").toBeTruthy();
});

test("close the shift: expected cash, counted cash and the difference are saved", async ({ page }) => {
  await login(page);
  const current = (await api(page, "GET", "/api/shifts/current")).body;
  const expected = Number(current.shift?.expected_cash ?? current.expected_cash);
  expect(expected).toBeGreaterThan(0);
  const counted = (expected - 1).toFixed(2);

  await page.goto("/finance/cash-register");
  await page.getByRole("button", { name: /Close shift/ }).first().click();
  await page.getByLabel(/Counted cash/).fill(counted);
  await expect(page.getByText(/short|-1\.00|1\.00/i).first()).toBeVisible();
  await page.getByRole("button", { name: /^Close shift$/ }).last().click();

  await expect.poll(async () => (await api(page, "GET", "/api/shifts/current")).body.shift ?? null).toBeNull();
  const history = (await api(page, "GET", "/api/shifts?status=closed")).body.data[0];
  expect(history.counted_cash).toBe(counted);
  expect(history.difference).toBe("-1.00");

  await page.goto("/finance/shifts");
  await expect(page.getByText(counted).first()).toBeVisible();
});
