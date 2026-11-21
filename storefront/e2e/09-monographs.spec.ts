import { expect, test, type APIRequestContext } from "@playwright/test";
import { API, staff, staffToken } from "./helpers";

test.describe.configure({ mode: "serial" });

async function napa(request: APIRequestContext) {
  const token = await staffToken(request);
  const found = await request.get(`${API}/api/store/products?search=Seclo&per_page=10`, { headers: { Accept: "application/json" } });
  const product = (await found.json()).data[0];
  const med = (await staff(request, token, "get", `/api/medicines/${product.id}`)).body;
  return { token, id: product.id as number, name: product.name as string, genericId: med.generic?.id as number };
}

const html = (t: string) => `<p>${t}</p>`;

test("a medicine without a reviewed description shows catalogue facts, the tabs for them and Ask the pharmacist, no description sections", async ({ page, request }) => {
  const m = await napa(request);
  expect(m.genericId).toBeTruthy();
  await expect(async () => {
    await page.goto(`/products/${m.id}`);
    await expect(page.getByTestId("product-tabs")).toBeVisible({ timeout: 1500 });
  }).toPass({ timeout: 30_000 });
  await expect(page.getByTestId("product-tabs")).toHaveAttribute("data-has-description", "no");
  await expect(page.getByTestId("ask-pharmacist")).toBeVisible();
  for (const tab of ["pack", "manufacturer", "brands"]) await expect(page.getByTestId(`tab-${tab}`)).toBeVisible();
  for (const tab of ["overview", "indications", "dosage", "warnings"]) await expect(page.getByTestId(`tab-${tab}`)).toHaveCount(0);
  await expect(page.getByTestId("mono-note")).toContainText("not a substitute for advice from a doctor or pharmacist");
});

test("once a pharmacist reviews the generic, the page has the drug-reference tabs; an edit takes the description off again", async ({ page, request }) => {
  const m = await napa(request);
  const put = await staff(request, m.token, "put", `/api/monographs/generic/${m.genericId}`, {
    sections: { overview: { en: html("E2E storefront overview.") }, indications: { en: html("E2E reflux treatment.") }, dosage: { en: html("E2E dose text."), bn: html("E2E-BN-DOSE") }, storage: { en: html("Keep dry.") } },
  });
  expect(put.status, JSON.stringify(put.body)).toBe(200);

  // still a draft: not shown
  await page.goto(`/products/${m.id}`);
  await expect(page.getByTestId("product-tabs")).toHaveAttribute("data-has-description", "no");

  expect((await staff(request, m.token, "post", `/api/monographs/generic/${m.genericId}/review`, {})).status).toBe(200);
  await expect(async () => {
    await page.goto(`/products/${m.id}`);
    await expect(page.getByTestId("product-tabs")).toHaveAttribute("data-has-description", "yes", { timeout: 1500 });
  }).toPass({ timeout: 30_000 });
  await expect(page.getByTestId("ask-pharmacist")).toHaveCount(0);
  for (const tab of ["overview", "indications", "dosage", "storage", "pack", "manufacturer", "brands"]) await expect(page.getByTestId(`tab-${tab}`)).toBeVisible();
  await expect(page.getByTestId("panel-overview")).toContainText("E2E storefront overview");

  // tabs: click and arrow keys
  await page.getByTestId("tab-indications").click();
  await expect(page.getByTestId("panel-indications")).toContainText("E2E reflux treatment");
  await expect(page.getByTestId("panel-overview")).toBeHidden();
  await page.getByTestId("tab-indications").press("ArrowRight");
  await expect(page.getByTestId("tab-dosage")).toHaveAttribute("aria-selected", "true");

  // the page keeps its structured data and gains the reviewed overview
  const ld = JSON.parse((await page.locator('script[type="application/ld+json"]').first().textContent()) ?? "{}");
  expect(ld["@type"]).toBe("Product");
  if (ld.description) expect(ld.description).toContain("E2E storefront overview");
  await expect(page.locator('meta[name="description"]')).toHaveAttribute("content", /E2E storefront overview/);

  // Bangla where it exists, English otherwise
  await page.context().addCookies([{ name: "lang", value: "bn", domain: "localhost", path: "/" }]);
  await expect(async () => {
    await page.goto(`/products/${m.id}`);
    await page.getByTestId("tab-dosage").click({ timeout: 1500 });
    await expect(page.getByTestId("panel-dosage")).toContainText("E2E-BN-DOSE", { timeout: 1500 });
  }).toPass({ timeout: 30_000 });
  await page.context().addCookies([{ name: "lang", value: "en", domain: "localhost", path: "/" }]);

  // an edit sets it back to draft: the description goes
  expect((await staff(request, m.token, "put", `/api/monographs/generic/${m.genericId}`, { sections: { overview: { en: html("E2E changed text.") } } })).status).toBe(200);
  await expect(async () => {
    await page.goto(`/products/${m.id}`);
    await expect(page.getByTestId("product-tabs")).toHaveAttribute("data-has-description", "no", { timeout: 1500 });
  }).toPass({ timeout: 30_000 });
});
