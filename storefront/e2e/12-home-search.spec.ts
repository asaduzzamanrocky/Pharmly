import { expect, test, type APIRequestContext } from "@playwright/test";
import { API, staff, staffToken } from "./helpers";

test.describe.configure({ mode: "serial" });

// The photo home page, and the home search: typing a medicine name suggests it, choosing it opens a popup with its reviewed description, uses,
// overdose text and details (no picture of the medicine).

const pair = (name: string, en: string) => ({ [`${name}_en`]: en, [`${name}_bn`]: "" });

async function publishHome(request: APIRequestContext) {
  const token = await staffToken(request);
  const sections = [
    { type: "hero", enabled: true, settings: { slides: [{ ...pair("title", "E2E photo home"), ...pair("subtext", "Order online."), ...pair("button", "Shop"), link: "/products", image: "brand:pharmacy-interior" }] } },
    { type: "form_tiles", enabled: true, settings: { ...pair("title", "Shop by form"), tiles: [{ form: "Tablet", ...pair("label", "Tablets"), image: "brand:pills-white-surface" }, { form: "Capsule", ...pair("label", "Capsules"), image: "brand:capsules-blister" }] } },
    { type: "promo_banner", enabled: true, settings: { ...pair("title", "E2E promo"), ...pair("text", "Text"), ...pair("button", "Go"), link: "/contact", image: "brand:pharmacy-shelves-tall", align: "right" } },
  ];
  expect((await staff(request, token, "put", "/api/storefront/draft", { sections })).status).toBe(200);
  expect((await staff(request, token, "post", "/api/storefront/publish", { confirm_warnings: true })).status).toBe(200);
}

async function seclo(request: APIRequestContext) {
  const token = await staffToken(request);
  const found = await request.get(`${API}/api/store/products?search=Seclo&per_page=10`, { headers: { Accept: "application/json" } });
  const product = (await found.json()).data[0];
  const med = (await staff(request, token, "get", `/api/medicines/${product.id}`)).body;
  return { token, id: product.id as number, genericId: med.generic?.id as number };
}

const html = (t: string) => `<p>${t}</p>`;

test("the home page is built from the photo library: hero photo, picture tiles, a banner photo that keeps its size", async ({ page, request }) => {
  await publishHome(request);
  await expect(async () => {
    await page.goto("/");
    await expect(page.getByText("E2E photo home")).toBeVisible({ timeout: 1500 });
  }).toPass({ timeout: 30_000 });

  await expect(page.locator('[data-section="hero"] img')).toBeVisible();
  const tiles = page.locator('[data-section="form_tiles"] img');
  await expect(tiles).toHaveCount(2);
  const promo = page.locator('[data-section="promo_banner"]');
  await promo.scrollIntoViewIfNeeded();
  const box = await promo.boundingBox();
  expect(box!.height, "a tall photo must not make a tall banner").toBeLessThan(520);
  expect(await page.evaluate(() => document.documentElement.scrollWidth - window.innerWidth)).toBeLessThanOrEqual(1);
});

test("typing a medicine name suggests it; choosing it opens a popup with details and Ask the pharmacist while no description is reviewed; Escape closes it", async ({ page, request }) => {
  await page.goto("/");
  await page.getByTestId("hero-search").fill("Seclo");
  await expect(page.getByTestId("hero-suggestions")).toBeVisible({ timeout: 20_000 });
  await page.getByTestId("hero-suggestion").first().click();

  const qv = page.getByTestId("quick-view");
  await expect(qv).toBeVisible();
  await expect(page.getByTestId("qv-title")).toContainText("Seclo");
  await expect(page.getByTestId("qv-ask")).toBeVisible();               // no reviewed description yet
  await expect(page.getByTestId("tab-details")).toBeVisible();
  await expect(page.getByTestId("qv-details")).toContainText("Capsule");
  await expect(qv.locator("img")).toHaveCount(0);                        // no picture of the medicine
  await expect(page.getByTestId("qv-open")).toHaveAttribute("href", /\/products\/\d+$/);

  await page.keyboard.press("Escape");
  await expect(qv).toBeHidden();
});

test("with a reviewed description the popup shows Description, Uses, Dosage and Overdose, and a draft is never shown", async ({ page, request }) => {
  const m = await seclo(request);
  expect(m.genericId).toBeTruthy();
  const sections = { overview: { en: html("E2E popup description.") }, indications: { en: html("E2E popup uses.") }, dosage: { en: html("E2E popup dose.") }, overdose: { en: html("E2E popup overdose text.") } };
  expect((await staff(request, m.token, "put", `/api/monographs/generic/${m.genericId}`, { sections })).status).toBe(200);

  // still a draft: not shown
  await page.goto("/");
  await page.getByTestId("hero-search").fill("Seclo");
  await page.getByTestId("hero-suggestion").first().click();
  await expect(page.getByTestId("qv-tabs")).toHaveAttribute("data-has-description", "no");
  await page.keyboard.press("Escape");

  expect((await staff(request, m.token, "post", `/api/monographs/generic/${m.genericId}/review`, {})).status).toBe(200);
  await expect(async () => {
    await page.goto("/");
    await page.getByTestId("hero-search").fill("Seclo");
    await page.getByTestId("hero-suggestion").first().click({ timeout: 4000 });
    await expect(page.getByTestId("qv-tabs")).toHaveAttribute("data-has-description", "yes", { timeout: 2500 });
  }).toPass({ timeout: 40_000 });

  await expect(page.getByTestId("qv-ask")).toHaveCount(0);
  await expect(page.getByTestId("tab-overview")).toHaveText("Description");
  await expect(page.getByTestId("tab-indications")).toHaveText("Uses");
  await expect(page.getByTestId("panel-overview")).toContainText("E2E popup description.");
  await page.getByTestId("tab-indications").click();
  await expect(page.getByTestId("panel-indications")).toContainText("E2E popup uses.");
  await page.getByTestId("tab-overdose").click();
  await expect(page.getByTestId("panel-overdose")).toContainText("E2E popup overdose text.");
  await page.getByTestId("tab-details").click();
  await expect(page.getByTestId("qv-details")).toBeVisible();
  await expect(page.getByTestId("quick-view").locator("img")).toHaveCount(0);
  await expect(page).toHaveURL(/localhost:\d+\/$/);                    // clicking a tab must never submit the search form

  // the close button works and the full page is one click away
  await expect(page.getByTestId("qv-open")).toBeVisible();
  await page.getByTestId("qv-close").click();
  await expect(page.getByTestId("quick-view")).toBeHidden();
});

test("on a phone the popup fits the screen", async ({ page }) => {
  await page.setViewportSize({ width: 360, height: 740 });
  await page.goto("/");
  await page.getByTestId("hero-search").fill("Seclo");
  await page.getByTestId("hero-suggestion").first().click();
  const box = await page.getByTestId("quick-view").boundingBox();
  expect(box!.width).toBeLessThanOrEqual(360);
  expect(await page.evaluate(() => document.documentElement.scrollWidth - window.innerWidth)).toBeLessThanOrEqual(1);
});
