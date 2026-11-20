import { expect, test } from "@playwright/test";
import { api, login } from "./helpers";

test("a Manager can change only the default reorder level; the discount cap is locked; both changes are audited", async ({ page, browser, request }) => {
  await login(page);
  const email = "e2e.manager@pharmaflow.test";
  const created = await api(page, "POST", "/api/staff", { name: "E2E Manager", email, password: "Start-pass-123", roles: ["Manager"] });
  expect(created.status).toBe(201);

  // Choose a real password first (a new account must), using a bearer token, then sign in through the real form.
  const base = `http://127.0.0.1:${process.env.E2E_API_PORT || "8010"}`;
  const tok = await request.post(`${base}/api/auth/login`, { data: { email, password: "Start-pass-123" }, headers: { Accept: "application/json" } });
  const token = (await tok.json()).token as string;
  const changed = await request.post(`${base}/api/auth/password`, {
    data: { current_password: "Start-pass-123", password: "Manager-pass-456", password_confirmation: "Manager-pass-456" },
    headers: { Accept: "application/json", Authorization: `Bearer ${token}` },
  });
  expect(changed.ok()).toBeTruthy();

  const ctx = await browser.newContext({ storageState: { cookies: [], origins: [] } });
  const m = await ctx.newPage();
  await m.goto("/login");
  await m.getByPlaceholder("admin@pharmaflow.test").fill(email);
  await m.getByPlaceholder("Enter your password").fill("Manager-pass-456");
  await m.getByRole("button", { name: /sign in/i }).click();
  await expect(m).toHaveURL(/dashboard/, { timeout: 30_000 });

  await m.goto("/settings/business");
  await expect(m.getByLabel("Largest discount without a manager (%)")).toBeDisabled();   // Admin only
  // the shop name, address, phone, BIN and licence moved to Shop identity: only a link is left, and it is Admin only
  await expect(m.getByLabel("Shop name")).toHaveCount(0);
  await expect(m.getByTestId("identity-moved")).toContainText("Moved to Shop identity");
  await m.goto("/settings/identity");
  await expect(m.getByText("Only an Admin can change the shop identity.")).toBeVisible();
  await m.goto("/settings/business");
  const reorder = m.getByLabel("Default reorder level");
  await expect(reorder).toBeEnabled();                                                   // Admin or Manager
  await expect(m.getByRole("button", { name: "Save Changes" })).toHaveCount(0);          // no form-wide save for a Manager
  await reorder.fill("33");
  await m.getByRole("button", { name: "Save", exact: true }).click();
  await expect(m.getByText("Default reorder level saved")).toBeVisible();
  await ctx.close();

  // The Admin sees the change in the audit log: who, old and new value.
  const log = await api(page, "GET", "/api/audit-logs?action=settings&per_page=5");
  const row = log.body.data.find((r: { meta: { changes?: Record<string, unknown> } }) => r.meta?.changes && "default_reorder_level" in r.meta.changes);
  expect(row).toBeTruthy();
  expect(row.who).toBe("E2E Manager");
  expect(row.meta.changes.default_reorder_level).toEqual({ old: "10", new: "33" });
});
