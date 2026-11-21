import { expect, test } from "@playwright/test";
import { staff, staffToken } from "./helpers";

test("robots.txt keeps private pages out and points to the sitemap", async ({ request }) => {
  const txt = await (await request.get("/robots.txt")).text();
  for (const p of ["/cart", "/checkout", "/orders", "/account", "/track", "/request", "/api/"]) expect(txt).toContain(`Disallow: ${p}`);
  expect(txt).toMatch(/Sitemap: http:\/\/localhost:\d+\/sitemap\.xml/);
});

test("the sitemap lists product pages and only reviewed content pages, never private pages", async ({ request }) => {
  const token = await staffToken(request);
  const body = { body_en: "<p>Open every day.</p>" };
  expect((await staff(request, token, "put", "/api/content-pages/about", body)).status).toBe(200);
  expect((await staff(request, token, "post", "/api/content-pages/about/review")).status).toBe(200);

  // /sitemap.xml is the INDEX: it lists the main sitemap, and no directory file while the directory is off or unverified
  const index = await (await request.get("/sitemap.xml")).text();
  expect(index).toContain("<sitemapindex");
  expect(index).toMatch(/<loc>http:\/\/localhost:\d+\/sitemap-main\.xml<\/loc>/);
  expect(index).not.toContain("sitemap-directory");
  const xml = await (await request.get("/sitemap-main.xml")).text();
  expect(xml).toMatch(/<loc>http:\/\/localhost:\d+\/products<\/loc>/);
  expect(xml).toMatch(/<loc>http:\/\/localhost:\d+\/products\/\d+<\/loc>/);
  expect(xml).toMatch(/\/about<\/loc>/);          // reviewed
  expect(xml).not.toMatch(/\/terms<\/loc>/);      // still the template text
  for (const p of ["/cart", "/checkout", "/orders", "/account", "/track", "/request", "/login"]) expect(xml).not.toContain(`${p}<`);
});

test("a medicine that can be bought carries product data, a canonical link and a share image; the shop name is in the title", async ({ page }) => {
  await page.goto("/products");
  await page.getByRole("link", { name: /Napa/ }).first().click();
  const ld = JSON.parse((await page.locator('script[type="application/ld+json"]').first().textContent()) ?? "{}");
  expect(ld["@type"]).toBe("Product");
  expect(ld.offers.priceCurrency).toBe("BDT");
  expect(ld.offers.availability).toBe("https://schema.org/InStock");
  await expect(page.locator('link[rel="canonical"]')).toHaveAttribute("href", /\/products\/\d+$/);
  await expect(page.locator('meta[property="og:image"]')).toHaveCount(1);
  await expect(page).toHaveTitle(/\| /);
  const img = await page.request.get((await page.locator('meta[property="og:image"]').getAttribute("content")) as string);
  expect(img.headers()["content-type"]).toContain("image/png");
});
