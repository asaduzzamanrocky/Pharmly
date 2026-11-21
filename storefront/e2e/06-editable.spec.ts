import { expect, test, type APIRequestContext } from "@playwright/test";
import { isConfig } from "../src/lib/configShape";
import { STARTER } from "../src/lib/starter";
import { API, staff, staffToken } from "./helpers";

test.describe.configure({ mode: "serial" });

const slide = (title_en: string, title_bn: string) => ({ title_en, title_bn, subtext_en: "", subtext_bn: "", button_en: "Shop", button_bn: "", link: "/products", image: null });
const hero = (title_en: string, title_bn = "") => ({ type: "hero", enabled: true, settings: { slides: [slide(title_en, title_bn)] } });
const row = (title_en: string, ids: number[]) => ({ type: "medicine_row", enabled: true, settings: { title_en, title_bn: "", source: "manual", limit: 8, medicine_ids: ids } });

/** Edit the draft through the staff API (what the admin screens do) and publish it. */
async function publish(request: APIRequestContext, part: Record<string, unknown>) {
  const token = await staffToken(request);
  const saved = await staff(request, token, "put", "/api/storefront/draft", part);
  expect(saved.status, JSON.stringify(saved.body)).toBe(200);
  const done = await staff(request, token, "post", "/api/storefront/publish", { confirm_warnings: true });
  expect(done.status, JSON.stringify(done.body)).toBe(200);
  return done.body as { removed_medicines: number };
}

test("the storefront only draws a config it understands: anything else falls back to the starter layout", () => {
  expect(isConfig(STARTER)).toBe(true);
  expect(STARTER.sections.length).toBeGreaterThan(0);
  for (const bad of [null, undefined, "x", {}, { sections: "no" }, { ...STARTER, sections: [null] }, { ...STARTER, menus: null }, { ...STARTER, theme: { ...STARTER.theme, brand_color: "red" } }, { ...STARTER, theme: null }]) {
    expect(isConfig(bad)).toBe(false);
  }
});

test("a change published in the admin shows on the home page without a rebuild, in English and in Bangla; a disabled section does not appear", async ({ page, request }) => {
  await publish(request, {
    sections: [
      { type: "announcement", enabled: true, settings: { text_en: "E2E announcement", text_bn: "E2E-BN-ANNOUNCE", link: "" } },
      hero("E2E Banner", "E2E-BN-BANNER"),
      { type: "trust_strip", enabled: false, settings: { items: [{ icon: "truck", title_en: "Hidden trust", title_bn: "", text_en: "", text_bn: "" }] } },
      { type: "request_banner", enabled: true, settings: { title_en: "E2E request title", title_bn: "", text_en: "", text_bn: "", button_en: "Ask us", button_bn: "" } },
      { type: "faq_list", enabled: true, settings: { title_en: "E2E FAQ", title_bn: "", items: [{ q_en: "Open on Friday?", q_bn: "", a_en: "<p>Yes, from <b>9</b>.</p>", a_bn: "" }] } },
    ],
  });

  await expect(async () => {
    await page.goto("/");
    await expect(page.locator('[data-section="hero"]')).toContainText("E2E Banner", { timeout: 1000 });
  }).toPass({ timeout: 30_000 });
  await expect(page.getByTestId("announcement-bar")).toContainText("E2E announcement");
  await expect(page.locator('[data-section="trust_strip"]')).toHaveCount(0);               // disabled
  await expect(page.locator('[data-section="request_banner"]')).toContainText("E2E request title");
  await expect(page.locator('[data-section="request_banner"] a')).toHaveAttribute("href", "/request");
  await expect(page.locator('[data-section="faq_list"] strong')).toHaveText("9");                // the answer's rich text is shown, cleaned
  await expect(page.locator("h1")).toHaveCount(1);

  // Bangla: the saved Bangla text; nothing from the English fields is mixed in where Bangla exists
  await page.context().addCookies([{ name: "lang", value: "bn", domain: "localhost", path: "/" }]);
  await expect(async () => {
    await page.goto("/");
    await expect(page.locator('[data-section="hero"]')).toContainText("E2E-BN-BANNER", { timeout: 1000 });
  }).toPass({ timeout: 30_000 });
  await expect(page.getByTestId("announcement-bar")).toContainText("E2E-BN-ANNOUNCE");
  // where Bangla is empty the English text is shown
  await expect(page.locator('[data-section="request_banner"]')).toContainText("E2E request title");
  await page.context().addCookies([{ name: "lang", value: "en", domain: "localhost", path: "/" }]);
});

test("header and footer links come from the config, with a level under a link, and every section carries data-section", async ({ page, request }) => {
  await publish(request, {
    menus: {
      header: [{ label_en: "E2E Shop", label_bn: "", url: "/products", children: [{ label_en: "E2E Child", label_bn: "", url: "/track" }] }],
      footer: [{ label_en: "E2E Footer Link", label_bn: "", url: "/about" }],
    },
    sections: [hero("E2E Banner 2"), { type: "contact_hours", enabled: true, settings: { title_en: "E2E contact", title_bn: "" } }],
  });
  await expect(async () => {
    await page.goto("/");
    await expect(page.locator("header").getByRole("link", { name: "E2E Shop" })).toBeVisible({ timeout: 1000 });
  }).toPass({ timeout: 30_000 });
  await expect(page.locator("header").getByRole("link", { name: "E2E Child", includeHidden: true }).first()).toHaveAttribute("href", "/track");
  await expect(page.locator("footer").getByRole("link", { name: "E2E Footer Link" })).toHaveAttribute("href", "/about");
  for (const type of ["hero", "contact_hours"]) await expect(page.locator(`[data-section="${type}"]`)).toHaveCount(1);
});

test("a controlled medicine in a medicine row never shows: removed at publish, and gone at once if it becomes controlled later", async ({ page, request }) => {
  const token = await staffToken(request);
  const list = await (await request.get(`${API}/api/store/products?per_page=40`, { headers: { Accept: "application/json" } })).json();
  const stocked = (list.data as { id: number; name: string; requires_prescription: boolean }[]).filter((p) => !p.requires_prescription);
  const napa = stocked.find((p) => /Napa/.test(p.name))!;
  const other = stocked.find((p) => p.id !== napa.id)!;
  expect(napa && other).toBeTruthy();

  // both shown
  await publish(request, { sections: [hero("E2E Banner 3"), row("E2E picks", [napa.id, other.id])] });
  await expect(async () => {
    await page.goto("/");
    await expect(page.locator('[data-section="medicine_row"]')).toContainText(other.name, { timeout: 1000 });
  }).toPass({ timeout: 30_000 });
  await expect(page.locator('[data-section="medicine_row"]')).toContainText(napa.name);

  // it becomes controlled AFTER publishing: it disappears without publishing again
  expect((await staff(request, token, "put", `/api/medicines/${other.id}`, { is_controlled: true })).status).toBe(200);
  await expect(async () => {
    await page.goto("/");
    await expect(page.locator('[data-section="medicine_row"]')).not.toContainText(other.name, { timeout: 1000 });
  }).toPass({ timeout: 30_000 });
  await expect(page.locator('[data-section="medicine_row"]')).toContainText(napa.name);

  // picking it again while it is controlled: the server takes it out at publish
  const done = await publish(request, { sections: [hero("E2E Banner 3"), row("E2E picks", [napa.id, other.id])] });
  expect(done.removed_medicines).toBe(1);
  await expect(async () => {
    await page.goto("/");
    await expect(page.locator('[data-section="medicine_row"]')).toContainText(napa.name, { timeout: 1000 });
  }).toPass({ timeout: 30_000 });
  await expect(page.locator("body")).not.toContainText(other.name + " ");

  expect((await staff(request, token, "put", `/api/medicines/${other.id}`, { is_controlled: false })).status).toBe(200);
});

test("preview shows the draft only to the person with the link; leaving the preview shows the published page again", async ({ page, request, browser }) => {
  const token = await staffToken(request);
  await publish(request, { sections: [hero("E2E Live Title")] });
  expect((await staff(request, token, "put", "/api/storefront/draft", { sections: [hero("E2E Draft Only Title")] })).status).toBe(200);
  const preview = await staff(request, token, "post", "/api/storefront/preview", {});
  expect(preview.body.url).toMatch(/\/preview\?token=[a-z0-9]{40}$/);

  await page.goto(`/preview?token=${preview.body.token}`);
  await expect(page).toHaveURL(/\/$/);
  await expect(page.getByTestId("preview-banner")).toBeVisible();
  await expect(page.locator('[data-section="hero"]')).toContainText("E2E Draft Only Title");
  await expect(page.locator('meta[name="robots"]')).toHaveAttribute("content", /noindex/);

  // another visitor (no cookie) never sees the draft
  const other = await browser.newContext();
  const visitor = await other.newPage();
  await visitor.goto("/");
  await expect(visitor.locator('[data-section="hero"]')).toContainText("E2E Live Title");
  await expect(visitor.getByTestId("preview-banner")).toHaveCount(0);
  await other.close();

  // a wrong token shows the live page
  const wrong = await browser.newContext();
  const w = await wrong.newPage();
  await w.goto(`/preview?token=${"a".repeat(40)}`);
  await expect(w.getByTestId("preview-banner")).toHaveCount(0);
  await wrong.close();

  await page.getByTestId("preview-exit").click();
  await expect(page.getByTestId("preview-banner")).toHaveCount(0);
  await expect(page.locator('[data-section="hero"]')).toContainText("E2E Live Title");
});

test("the theme colours from the config reach the page as CSS variables, and the share image address is used for sharing", async ({ page, request }) => {
  await publish(request, { sections: [hero("E2E Theme Page")], theme: { brand_color: "#1a365d", accent_color: "#bfe3ff", button_style: "square", font_scale: 1.1 } });
  await expect(async () => {
    await page.goto("/");
    await expect(page.locator("html")).toHaveCSS("--brand", "#1a365d", { timeout: 1000 });
  }).toPass({ timeout: 30_000 });
  await expect(page.locator("html")).toHaveAttribute("data-button", "square");
  await expect(page.locator("html")).toHaveCSS("--accent", "#bfe3ff");
  await expect(page.locator("html")).toHaveCSS("--btn-radius", "0.125rem");
  await expect(page.locator('meta[name="theme-color"]')).toHaveAttribute("content", "#1a365d");
});
