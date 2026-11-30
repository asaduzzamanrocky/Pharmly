import { expect, test, type APIRequestContext, type Page } from "@playwright/test";
import { API, staff, staffToken } from "./helpers";
import { patternPng, zipOf } from "./pictures";

// Approved pictures on the product page: the credit a CC licence asks for, the label of a generic illustration, and the drawing again after undo.

async function importZip(request: APIRequestContext, token: string, files: Record<string, Buffer | string>, items: (rows: { key: string; name: string }[]) => { key: string; medicine_id: number }[], approveAll: boolean) {
  const res = await request.post(`${API}/api/medicine-images/zip/preview`, {
    headers: { Accept: "application/json", Authorization: `Bearer ${token}` },
    multipart: {
      zip: { name: "p.zip", mimeType: "application/zip", buffer: zipOf(files) },
      source_name: "Wikimedia Commons",
      permission_note: "Openly licensed pictures chosen for the e2e test",
      licence_note: "See the manifest",
    },
  });
  expect(res.status(), await res.text()).toBe(201);
  const batch = (await res.json()).batch;
  const applied = await staff(request, token, "post", `/api/medicine-images/zip/${batch.id}/apply`, { items: items(batch.report.filter((r: { key: string | null }) => r.key)), approve_all: approveAll });
  expect(applied.status, JSON.stringify(applied.body)).toBe(200);
  return batch.id as number;
}

/** The product page is cached for up to ten seconds: reload until the change shows. */
async function until(page: Page, check: () => Promise<void>) {
  await expect(async () => {
    await page.reload();
    await check();
  }).toPass({ timeout: 45_000, intervals: [2_000, 5_000] });
}

test("an approved CC BY-SA photo shows its credit; a generic illustration is labelled; undo brings the drawing back", async ({ page, request }) => {
  const token = await staffToken(request);
  expect((await staff(request, token, "put", "/api/medicine-images/settings", { allow_cc_by_sa: true })).status).toBe(200);
  const found = await staff(request, token, "get", "/api/store/products?search=Napa");
  const napa = found.body.data.find((p: { name: string; strength: string }) => p.name === "Napa" && p.strength === "500 mg");
  expect(napa, "Napa 500 mg in the demo data").toBeTruthy();

  await page.goto(`/products/${napa.id}`);
  const box = page.getByTestId("product-detail").getByTestId("medicine-image").first();
  await expect(box.locator("svg[data-placeholder=tablet]")).toBeVisible();

  const manifest = `file,medicine_id,source_name,source_url,permission_or_licence,author\nown.png,${napa.id},Wikimedia Commons,https://commons.wikimedia.org/wiki/File:Example,CC BY-SA 4.0,Jane Doe\n`;
  const batch = await importZip(request, token, { "own.png": patternPng(31), "manifest.csv": manifest }, (rows) => [{ key: rows[0].key, medicine_id: napa.id }], true);

  await until(page, async () => {
    await expect(page.getByTestId("photo-credit")).toContainText("Jane Doe, CC BY-SA 4.0", { timeout: 2_000 });
  });
  const photo = box.getByTestId("medicine-photo");
  await expect(photo).toBeVisible();
  await expect.poll(() => photo.evaluate((i: HTMLImageElement) => i.naturalWidth)).toBeGreaterThan(0);
  await expect(page.getByTestId("photo-credit").getByRole("link", { name: "Source" })).toHaveAttribute("href", "https://commons.wikimedia.org/wiki/File:Example");

  // the same picture as an illustration of the generic instead: labelled, never as this medicine's own photo
  const approved = await staff(request, token, "get", `/api/medicine-images/review?status=approved&batch_id=${batch}`);
  const image = approved.body.data[0];
  expect((await staff(request, token, "post", `/api/medicine-images/${image.id}/rematch`, { generic_id: image.medicine.generic_id, form: "tablet" })).status).toBe(200);
  expect((await staff(request, token, "post", `/api/medicine-images/${image.id}/approve`, { form: "tablet" })).status).toBe(200);
  await until(page, async () => {
    await expect(page.getByTestId("illustrative-note").first()).toContainText("Illustrative picture", { timeout: 2_000 });
  });
  // lists never show an illustration
  await page.goto("/products?q=Napa");
  await expect(page.getByTestId("product-card").first()).toBeVisible();
  await expect(page.locator("[data-testid=product-card] [data-testid=medicine-photo]")).toHaveCount(0);

  await page.goto(`/products/${napa.id}`);
  expect((await staff(request, token, "post", `/api/medicine-images/batches/${batch}/undo`)).status).toBe(200);
  await until(page, async () => {
    await expect(box.locator("svg[data-placeholder=tablet]")).toBeVisible({ timeout: 2_000 });
  });
});
