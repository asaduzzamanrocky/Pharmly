import { expect, test } from "@playwright/test";
import { api, login } from "./helpers";

test.describe.configure({ mode: "serial" });

const inAYear = () => {
  const d = new Date();
  d.setFullYear(d.getFullYear() + 1);
  return d.toISOString().slice(0, 10);
};

test("purchase order, then goods received against it: the order turns Received and the supplier is owed", async ({ page }) => {
  await login(page);
  const supplier = (await api(page, "POST", "/api/suppliers", { name: "E2E Distributors", phone: "01700000001", is_active: true })).body;
  const med = (await api(page, "GET", "/api/pos/search?q=Seclo")).body.data[0];
  const today = new Date().toISOString().slice(0, 10);
  const po = (await api(page, "POST", "/api/purchase-orders", {
    supplier_id: supplier.id, order_date: today,
    items: [{ medicine_id: med.id, purchase_unit: "box", quantity: 2, pack_cost: "100.00" }],
  })).body;
  expect((await api(page, "POST", `/api/purchase-orders/${po.id}/send`)).status).toBe(200);

  await page.goto("/purchases/orders");
  await page.getByText(po.po_no).first().click({ trial: true }).catch(() => {});
  await page.goto(`/purchases/goods-received?po=${po.id}`);
  await expect(page.getByText(`Receiving against ${po.po_no}`)).toBeVisible();
  await page.getByLabel("Batch no").fill("E2E-SEC-1");
  await page.getByLabel("Expiry date").fill(inAYear());
  await page.getByRole("button", { name: "Receive goods" }).click();
  await expect(page.getByText(/GRN-.* received/)).toBeVisible();

  expect((await api(page, "GET", `/api/purchase-orders/${po.id}`)).body.status).toBe("received");
  const dues = (await api(page, "GET", `/api/supplier-dues/${supplier.id}`)).body;
  expect(dues.balance).toBe("200.00");

  await page.goto("/purchases/dues");
  await expect(page.getByText("E2E Distributors").first()).toBeVisible();
});

test("receive stock without an order: a new batch appears in Batches", async ({ page }) => {
  await login(page);
  await page.goto("/purchases/goods-received");
  await page.locator("select").first().selectOption({ label: "E2E Distributors" });
  const input = page.getByPlaceholder(/Search medicine by name/);
  await input.fill("Ibuprofen");
  await page.getByRole("button", { name: /Ibuprofen/ }).first().click();
  await page.getByLabel("Batch no").fill("E2E-IBU-9");
  await page.getByLabel("Expiry date").fill(inAYear());
  await page.getByLabel("Cost per pack").fill("50");
  await page.getByRole("button", { name: "Receive goods" }).click();
  await expect(page.getByText(/GRN-.* received/)).toBeVisible();
  await page.goto("/inventory/batches");
  await page.getByPlaceholder(/Search/).last().fill("E2E-IBU-9");
  await expect(page.getByText("E2E-IBU-9").first()).toBeVisible();
});

test("sell on account (baki khata) at the POS, then take a part payment on the Customer Dues page", async ({ page }) => {
  await login(page);
  await api(page, "POST", "/api/shifts/open", { opening_cash: 0 });
  const customer = (await api(page, "POST", "/api/customers", { name: "Rahim Baki", phone: "01711223344" })).body;

  await page.goto("/sales/pos");
  await page.getByPlaceholder(/Search brand, generic name/).fill("Paracetamol");
  await page.getByRole("button", { name: /^Strip/ }).first().click();                 // 20.00
  await page.getByPlaceholder(/Customer \(optional\)/).fill("01711223344");
  await page.getByRole("button", { name: /Rahim Baki/ }).first().click();
  await page.getByRole("button", { name: "Due", exact: true }).click();
  await page.getByRole("button", { name: "Exact" }).click();
  await page.getByRole("button", { name: /^Charge/ }).click();
  await expect(page.getByRole("button", { name: /Print receipt/ })).toBeVisible();
  expect((await api(page, "GET", `/api/customers/${customer.id}/dues`)).body.balance).toBe("20.00");

  await page.goto("/customers/dues");
  await expect(page.getByText("Rahim Baki").first()).toBeVisible();
  await page.getByText("Rahim Baki").first().click();
  await page.getByPlaceholder(/amount/i).first().fill("5");
  await page.getByRole("button", { name: "Record payment" }).click();
  await expect.poll(async () => (await api(page, "GET", `/api/customers/${customer.id}/dues`)).body.balance).toBe("15.00");
});

test("agent inbox: a reorder proposal is approved by a person and creates only a draft purchase order", async ({ page }) => {
  await login(page);
  // Make a medicine that a supplier delivered earlier (Ibuprofen, in the test above) nearly out of stock.
  const batches = (await api(page, "GET", "/api/batches?search=Ibuprofen&per_page=50")).body.data;
  expect(batches.length).toBeGreaterThan(0);
  for (const b of batches) {
    await api(page, "POST", "/api/stock-adjustments", { batch_id: b.id, direction: "decrease", purchase_unit: "unit", quantity: b.qty_available - 1, reason: "E2E: make it low" });
  }
  const poCount = (await api(page, "GET", "/api/purchase-orders")).body.total;

  await page.goto("/agents/inbox");
  await page.getByRole("button", { name: /Run now/ }).first().click();
  await expect(page.getByText(/Ibuprofen/i).first()).toBeVisible();

  // The proposal that would draft a purchase order (the others are information only).
  const tasks = (await api(page, "GET", "/api/agent-tasks?status=proposed&agent=reorder&per_page=50")).body.data;
  const order = tasks.find((t: { type: string }) => t.type !== "info");
  expect(order).toBeTruthy();
  const card = page.getByText(order.title, { exact: false }).first().locator("xpath=ancestor::div[.//button[normalize-space()='Approve']][1]");
  await card.getByRole("button", { name: "Approve", exact: true }).click();
  await expect(page.getByText(/Approved and carried out/)).toBeVisible();

  const after = (await api(page, "GET", "/api/purchase-orders")).body;
  expect(after.total).toBe(poCount + 1);
  expect(after.data[0].status).toBe("draft");
});
