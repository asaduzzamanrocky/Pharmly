import { expect, test } from "@playwright/test";
import { api, login } from "./helpers";

const API = `http://127.0.0.1:${process.env.E2E_API_PORT || "8010"}`;
const JSON_HEADERS = { Accept: "application/json" };

test.describe.configure({ mode: "serial" });

test("Storefront editor: edit the hero in English and Bangla, add a medicine row, reorder, preview, publish; the public config changes only after publishing", async ({ page, request }) => {
  await login(page);
  const before = await (await request.get(`${API}/api/store/config`, { headers: JSON_HEADERS })).json();
  expect(before.version.sample).toBe(true);

  await page.goto("/storefront");
  await expect(page.getByTestId("sample-warning")).toBeVisible();
  await page.getByTestId("card-home").click();
  await expect(page.getByTestId("section-list")).toBeVisible();

  // the hero: English and Bangla fields (ASCII marker text only)
  await page.getByRole("button", { name: /Hero banner/ }).click();
  await page.getByTestId("hero-title-en").fill("E2E headline");
  await page.getByTestId("hero-title-bn").fill("E2E-BN-HEADLINE");
  await expect(page.getByTestId("preview-hero")).toContainText("E2E headline");

  // a medicine row with a picked medicine
  await page.getByTestId("add-section").selectOption("medicine_row");
  await page.getByTestId("row-title-en").fill("E2E picks");
  await page.getByTestId("row-source").selectOption("manual");
  await page.getByTestId("picker-search").fill("Napa");
  await page.getByTestId("picker-results").getByRole("button", { name: "Add" }).first().click();
  await expect(page.getByTestId("picked-medicines")).toContainText("Napa");

  // reorder: move the new row up one place
  const row = page.getByTestId("section-medicine_row").last();       // the starter already has a row; the new one is added at the end
  const posBefore = Number(await row.getAttribute("data-position"));
  await row.getByTestId("move-up").click();
  await expect(row).toHaveAttribute("data-position", String(posBefore - 1));

  await page.getByTestId("save-draft").click();
  await expect(page.getByText("Draft saved")).toBeVisible();
  await expect(page.getByTestId("save-draft")).toBeDisabled();           // saved: nothing left to save

  // not public yet
  const stillOld = await (await request.get(`${API}/api/store/config`, { headers: JSON_HEADERS })).json();
  expect(stillOld.sections[0].slides[0].title).not.toBe("E2E headline");

  // preview opens the storefront with a draft token; the token shows the draft, the public config does not
  // (the storefront is not running in this suite, so the address Preview would open is captured instead of opened)
  await page.evaluate(() => {
    (window as unknown as { __opened: string }).__opened = "";
    window.open = ((u: string) => {
      (window as unknown as { __opened: string }).__opened = u;
      return null;
    }) as typeof window.open;
  });
  await page.getByTestId("preview-button").click();
  await expect.poll(() => page.evaluate(() => (window as unknown as { __opened: string }).__opened)).toMatch(/[?&]token=[a-z0-9]{40}/);
  const url = await page.evaluate(() => (window as unknown as { __opened: string }).__opened);
  const token = /token=([a-z0-9]+)/.exec(url)![1];
  const draftView = await (await request.get(`${API}/api/store/config?preview=${token}`, { headers: JSON_HEADERS })).json();
  expect(draftView.sections.find((s: { type: string }) => s.type === "hero").slides[0].title).toBe("E2E headline");

  // publish: the starter menus have no Bangla, so the warning list appears and the Admin publishes anyway
  await page.getByTestId("publish-button").click();
  await expect(page.getByTestId("publish-preview")).toBeVisible();                       // every publish starts with a preview popup
  await expect(page.getByTestId("publish-preview-frame")).toHaveAttribute("src", /\/preview\?token=[a-z0-9]{40}/);
  await page.getByTestId("publish-now").click();
  await expect(page.getByTestId("warnings-dialog")).toBeVisible();
  await page.getByTestId("publish-anyway").click();
  await expect(page.getByTestId("draft-status")).toContainText("same as what is live");

  const live = await (await request.get(`${API}/api/store/config`, { headers: JSON_HEADERS })).json();
  expect(live.version.sample).toBe(false);
  expect(live.sections.find((s: { type: string }) => s.type === "hero").slides[0].title).toBe("E2E headline");
  const rowLive = live.sections.find((s: { type: string; title?: string }) => s.type === "medicine_row" && s.title === "E2E picks");
  expect(rowLive).toBeTruthy();
  expect(rowLive.title).toBe("E2E picks");
  expect(rowLive.products.map((p: { name: string }) => p.name).join(" ")).toContain("Napa");
  const bn = await (await request.get(`${API}/api/store/config`, { headers: { ...JSON_HEADERS, "X-Language": "bn" } })).json();
  expect(bn.sections.find((s: { type: string }) => s.type === "hero").slides[0].title).toBe("E2E-BN-HEADLINE");

  // the earlier version is in the list and can be restored into the draft
  await page.goto("/storefront");
  await expect(page.getByTestId("versions")).toContainText("Live now");
  page.once("dialog", (d) => d.accept());
  await page.getByRole("button", { name: "Restore previous" }).first().click();
  await expect(page.getByText("Copied into the draft")).toBeVisible();
  // the live storefront did not change by restoring
  const afterRestore = await (await request.get(`${API}/api/store/config`, { headers: JSON_HEADERS })).json();
  expect(afterRestore.sections.find((s: { type: string }) => s.type === "hero").slides[0].title).toBe("E2E headline");
});

test("a Manager can edit the home page but not the theme or the shop identity", async ({ page, browser, request }) => {
  await login(page);
  const email = "e2e.storefront.manager@pharmaflow.test";
  expect((await api(page, "POST", "/api/staff", { name: "E2E Storefront Manager", email, password: "Start-pass-123", roles: ["Manager"] })).status).toBe(201);
  const tok = await request.post(`${API}/api/auth/login`, { data: { email, password: "Start-pass-123" }, headers: JSON_HEADERS });
  const token = (await tok.json()).token as string;
  const changed = await request.post(`${API}/api/auth/password`, {
    data: { current_password: "Start-pass-123", password: "Manager-pass-456", password_confirmation: "Manager-pass-456" },
    headers: { ...JSON_HEADERS, Authorization: `Bearer ${token}` },
  });
  expect(changed.ok()).toBeTruthy();

  // the API refuses theme and identity for a Manager
  const auth = { ...JSON_HEADERS, Authorization: `Bearer ${token}` };
  expect((await request.put(`${API}/api/storefront/draft`, { data: { theme: { brand_color: "#112233" } }, headers: auth })).status()).toBe(403);
  expect((await request.put(`${API}/api/settings/identity`, { data: { shop_name: "Hijack" }, headers: auth })).status()).toBe(403);

  const ctx = await browser.newContext({ storageState: { cookies: [], origins: [] } });
  const m = await ctx.newPage();
  await m.goto("/login");
  await m.getByPlaceholder("admin@pharmaflow.test").fill(email);
  await m.getByPlaceholder("Enter your password").fill("Manager-pass-456");
  await m.getByRole("button", { name: /sign in/i }).click();
  await expect(m).toHaveURL(/dashboard/, { timeout: 30_000 });

  await m.goto("/storefront");
  await expect(m.getByTestId("card-home")).toBeVisible();
  await expect(m.getByTestId("card-theme")).toHaveCount(0);
  await m.goto("/storefront/theme");
  await expect(m.getByText("Only an Admin can change the colours")).toBeVisible();
  await m.goto("/settings/identity");
  await expect(m.getByText("Only an Admin can change the shop identity.")).toBeVisible();

  // but the Manager edits a section and saves the draft
  await m.goto("/storefront/home");
  await m.getByRole("button", { name: /Delivery information strip/ }).click();
  await m.getByLabel("Text (English)").first().fill("Delivery by the Manager");
  await m.getByTestId("save-draft").click();
  await expect(m.getByTestId("draft-status")).toContainText("changes that are not live");
  await ctx.close();
});

test("the theme refuses a brand colour that makes the button text hard to read, and saves a good one", async ({ page }) => {
  await login(page);
  await page.goto("/storefront/theme");
  await page.getByTestId("brand_color").fill("#ffee00");
  await expect(page.getByTestId("brand_color-contrast")).toContainText("too low");
  await page.getByTestId("save-theme").click();
  await expect(page.getByText(/hard to read/).first()).toBeVisible();
  await page.getByTestId("brand_color").fill("#1a365d");
  await page.getByTestId("accent_color").fill("#bfe3ff");
  await expect(page.getByTestId("brand_color-contrast")).toContainText("OK");
  await page.getByTestId("save-theme").click();
  await expect(page.getByText("Draft saved")).toBeVisible();
});

test("the header has a button to the online store", async ({ page }) => {
  await login(page);
  const link = page.getByTestId("visit-store");
  await expect(link).toHaveAttribute("href", /^https?:\/\//);
  await expect(link).toHaveAttribute("target", "_blank");
});
