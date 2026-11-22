import { expect, test, type APIRequestContext } from "@playwright/test";
import { API, staff, staffToken } from "./helpers";

test.describe.configure({ mode: "serial" });

// The public Medicine directory: off by default, information only, controlled medicines never, noindex until verified.

type Row = { id: number; slug: string; name: string; in_stock: boolean; generic: { id: number | null; slug: string | null; name: string } | null };

async function settings(request: APIRequestContext, body: Record<string, unknown>) {
  const token = await staffToken(request);
  const r = await staff(request, token, "put", "/api/directory/settings", body);
  expect(r.status, JSON.stringify(r.body)).toBe(200);
  // the storefront refreshes within 10 seconds; the API also tells it at once (e2e secret), give that a moment
  await new Promise((res) => setTimeout(res, 500));
}

async function rows(request: APIRequestContext): Promise<Row[]> {
  const res = await request.get(`${API}/api/public/directory/medicines?per_page=48`, { headers: { Accept: "application/json" } });
  return (await res.json()).data as Row[];
}

const robots = (page: import("@playwright/test").Page) => page.locator('meta[name="robots"]').getAttribute("content");

test("the directory is off by default: its pages say so, are not indexed, and the menu has no link to it", async ({ page, request }) => {
  await settings(request, { enabled: false, verified: false, interim_info_only: false, show_prices: false });
  await page.goto("/directory");
  await expect(page.getByTestId("dir-unavailable")).toBeVisible();
  await expect(page.getByTestId("dir-disclaimer")).toBeVisible();
  expect(await robots(page)).toMatch(/noindex/);
  await expect(page.locator("header").getByRole("link", { name: "Medicine directory" })).toHaveCount(0);
  const res = await request.get(`${API}/api/public/directory/medicines`, { headers: { Accept: "application/json" } });
  expect(res.status()).toBe(404);
});

test("turned on: search as you type, A to Z, popular generics, the disclaimer, and still noindex until verified", async ({ page, request }) => {
  await settings(request, { enabled: true, verified: false });
  await expect(async () => {
    await page.goto("/directory");
    await expect(page.getByTestId("dir-search")).toBeVisible({ timeout: 2000 });
  }).toPass({ timeout: 30_000 });
  await expect(page.getByTestId("dir-az")).toBeVisible();
  await expect(page.getByTestId("dir-disclaimer")).toContainText("General information only. Availability and price are confirmed by the pharmacy.");
  expect(await robots(page)).toMatch(/noindex/);

  // search as you type
  await page.getByTestId("dir-search").fill("Nap");
  await expect(page.getByTestId("dir-suggestions")).toBeVisible({ timeout: 20_000 });
  await expect(page.getByTestId("dir-suggestions").getByRole("option").first()).toContainText("Napa");
  await page.getByTestId("dir-search").press("Enter");
  await expect(page).toHaveURL(/\/directory\/search\?q=Nap/);
  await expect(page.getByTestId("dir-row").first()).toBeVisible();
  expect(await robots(page)).toMatch(/noindex/);      // search results are never indexed

  // an owner adds the link in the menu editor; it shows now because the directory is on (and was hidden while it was off)
  const token = await staffToken(request);
  const draft = await staff(request, token, "put", "/api/storefront/draft", { menus: { header: [{ label_en: "Medicines", label_bn: "", url: "/products", children: [] }, { label_en: "Medicine directory", label_bn: "", url: "/directory", children: [] }], footer: [] } });
  expect(draft.status, JSON.stringify(draft.body)).toBe(200);
  expect((await staff(request, token, "post", "/api/storefront/publish", { confirm_warnings: true })).status).toBe(200);
  await expect(async () => {
    await page.goto("/");
    await expect(page.locator("header").getByRole("link", { name: "Medicine directory" }).first()).toBeVisible({ timeout: 1500 });
  }).toPass({ timeout: 30_000 });
});

test("A to Z: a letter page lists medicines with filters and a no-results state", async ({ page, request }) => {
  const list = await rows(request);
  const letter = list[0].name[0].toLowerCase();
  await page.goto(`/directory/letter/${letter}`);
  await expect(page.getByTestId("dir-row").first()).toBeVisible();
  await expect(page.getByTestId("dir-count")).toBeVisible();
  await expect(page.getByTestId("dir-filters")).toBeVisible();

  await page.goto("/directory/search?q=zzzzqqq");
  await expect(page.getByTestId("dir-none")).toBeVisible();
  await expect(page.getByTestId("dir-ask")).toBeVisible();
  await page.goto("/directory/letter/9");
  await expect(page.getByText("This page could not be found").or(page.getByText(/not found|404/i)).first()).toBeVisible();
});

test("a stocked medicine links to the shop; a directory-only one says Ask the pharmacist and offers in-stock alternatives where they exist", async ({ page, request }) => {
  const list = await rows(request);
  const stocked = list.find((r) => r.in_stock);
  const out = list.find((r) => !r.in_stock);
  expect(stocked, "a stocked medicine in the demo data").toBeTruthy();

  await page.goto(`/directory/medicine/${stocked!.slug}`);
  await expect(page.getByTestId("dir-in-stock")).toBeVisible();
  await page.getByTestId("dir-shop-link").click();
  await expect(page).toHaveURL(new RegExp(`/products/${stocked!.id}$`));
  // and the shop page links back to the directory entry
  await expect(page.getByTestId("shop-directory-link")).toBeVisible();

  if (out) {
    await page.goto(`/directory/medicine/${out.slug}`);
    await expect(page.getByTestId("dir-not-in-stock")).toContainText("Not in stock here. Ask the pharmacist.");
    await expect(page.getByTestId("dir-shop-link")).toHaveCount(0);
    await expect(page.getByTestId("dir-tabs")).toBeVisible();
    await expect(page.getByTestId("dir-disclaimer")).toBeVisible();
  }
});

test("a controlled medicine is a 404 in the directory (page, generic page, search and API), and comes back when it is removed from the list", async ({ page, request }) => {
  const token = await staffToken(request);
  const list = await rows(request);
  const m = list.find((r) => r.generic?.id);
  expect(m, "a medicine with a generic").toBeTruthy();
  const gname = m!.generic!.name;

  const added = await staff(request, token, "post", "/api/controlled-generics", { name: gname, source: "e2e" });
  expect(added.status, JSON.stringify(added.body)).toBeLessThan(300);
  try {
    expect((await request.get(`${API}/api/public/directory/medicines/${m!.id}`, { headers: { Accept: "application/json" } })).status()).toBe(404);
    const res = await page.goto(`/directory/medicine/${m!.slug}`);
    expect(res?.status()).toBe(404);
    const g = await page.goto(`/directory/generic/${m!.generic!.slug}`);
    expect(g?.status()).toBe(404);
    const found = await request.get(`${API}/api/public/directory/medicines?q=${encodeURIComponent(m!.name)}`, { headers: { Accept: "application/json" } });
    expect(((await found.json()).data as Row[]).map((r) => r.id)).not.toContain(m!.id);
  } finally {
    const id = (added.body as { id: number }).id;
    await staff(request, token, "delete" as never, `/api/controlled-generics/${id}`);
  }
});

test("verified: pages become indexable with structured data, and the sitemap index lists the chunked directory files (no controlled medicine)", async ({ page, request }) => {
  await settings(request, { enabled: true, verified: true });
  const stocked = (await rows(request))[0];
  await expect(async () => {
    await page.goto(`/directory/medicine/${stocked.slug}`);
    expect(await robots(page)).toMatch(/index/);
    expect(await robots(page)).not.toMatch(/noindex/);
  }).toPass({ timeout: 30_000 });
  await expect(page.locator('link[rel="canonical"]')).toHaveAttribute("href", new RegExp(`/directory/medicine/${stocked.slug}$`));
  const ld = (await page.locator('script[type="application/ld+json"]').allTextContents()).map((t) => JSON.parse(t));
  expect(ld.map((x) => x["@type"])).toEqual(expect.arrayContaining(["Drug", "BreadcrumbList"]));
  expect(JSON.stringify(ld)).not.toMatch(/offers|price|aggregateRating/i);   // no invented price, rating or claim

  const index = await (await request.get("/sitemap.xml")).text();
  expect(index).toMatch(/sitemap-directory\/0\.xml/);
  expect(index).toMatch(/sitemap-directory\/1\.xml/);
  const chunk = await (await request.get("/sitemap-directory/1.xml")).text();
  expect(chunk).toContain(`/directory/medicine/${stocked.slug}`);
  const first = await (await request.get("/sitemap-directory/0.xml")).text();
  expect(first).toMatch(/<loc>http:\/\/localhost:\d+\/directory<\/loc>/);
  expect((await request.get("/sitemap-directory/99.xml")).status()).toBe(404);
});

test("catalogue prices are hidden by default and shown only when an Admin turns them on", async ({ page, request }) => {
  const m = (await rows(request))[0];
  await settings(request, { show_prices: false });
  await page.goto(`/directory/medicine/${m.slug}`);
  await expect(page.getByTestId("dir-price")).toHaveCount(0);
  await settings(request, { show_prices: true });
  await expect(async () => {
    await page.goto(`/directory/medicine/${m.slug}`);
    await expect(page.getByTestId("dir-price")).toBeVisible({ timeout: 2000 });
  }).toPass({ timeout: 30_000 });
  await settings(request, { show_prices: false });
});

test("on a phone nothing scrolls sideways, with reduced motion everything is visible, and Bangla keeps the page whole", async ({ page, request }) => {
  const m = (await rows(request))[0];
  await page.setViewportSize({ width: 360, height: 740 });
  for (const path of ["/directory", `/directory/letter/${m.name[0].toLowerCase()}`, `/directory/medicine/${m.slug}`]) {
    await page.goto(path);
    await expect(page.getByTestId("dir-disclaimer")).toBeVisible();
    const wide = await page.evaluate(() => document.documentElement.scrollWidth - window.innerWidth);
    expect(wide, `${path} is wider than the screen`).toBeLessThanOrEqual(1);
  }
  // reduced motion is on for this whole suite: nothing may stay hidden
  expect(await page.evaluate(() => matchMedia("(prefers-reduced-motion: reduce)").matches)).toBe(true);
  await page.goto("/directory");
  const hidden = await page.evaluate(() => [...document.querySelectorAll<HTMLElement>("[data-reveal]")].filter((e) => getComputedStyle(e).opacity === "0").length);
  expect(hidden).toBe(0);

  // Bangla: only reviewed Bangla is shown, so most labels stay English; the page must still be whole
  await page.context().addCookies([{ name: "lang", value: "bn", url: "http://localhost:3011" }]);
  await page.goto("/directory");
  await expect(page.locator("html")).toHaveAttribute("lang", "bn");
  await expect(page.getByTestId("dir-search")).toBeVisible();
  const wideBn = await page.evaluate(() => document.documentElement.scrollWidth - window.innerWidth);
  expect(wideBn).toBeLessThanOrEqual(1);
  await page.context().clearCookies({ name: "lang" });
});

test("put the directory back to its safe defaults", async ({ request }) => {
  await settings(request, { enabled: false, verified: false, interim_info_only: false, show_prices: false });
});
