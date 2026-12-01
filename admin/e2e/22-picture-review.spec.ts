import { expect, test } from "@playwright/test";
import { api, login } from "./helpers";
import { patternPng, zipOf } from "./pictures";

// "Import images (ZIP)" with a preview, pairing by hand, the review queue (approve and reject) and one-click undo. Pictures are made here.

test("ZIP import: preview, pair by hand, review (approve and reject), then undo the whole batch", async ({ page }) => {
  await login(page);
  await page.goto("/inventory/images/zip");
  await expect(page.getByTestId("zip-check")).toBeDisabled();
  await page.getByTestId("zip-source_name").fill("Acme Distributors");
  await page.getByTestId("zip-permission_note").fill("Written permission by e-mail on 20 November 2026");
  await page.getByTestId("zip-licence_note").fill("Written permission");
  await page.getByTestId("zip-file").setInputFiles({
    name: "pictures.zip",
    mimeType: "application/zip",
    buffer: zipOf({ "napa-500mg.png": patternPng(11), "who-is-this.png": patternPng(12), "tiny.png": patternPng(13, 120, 120), "notes.png": "not a picture" }),
  });
  await page.getByTestId("zip-check").click();
  await expect(page.getByTestId("zip-preview")).toBeVisible({ timeout: 30_000 });
  await expect(page.getByTestId("zip-row-tiny.png")).toContainText("Too small");
  await expect(page.getByTestId("zip-row-notes.png")).toContainText("Wrong type");
  const unmatched = page.getByTestId("zip-row-who-is-this.png");
  await expect(unmatched).toContainText("pair by hand");
  const napa = page.getByTestId("zip-row-napa-500mg.png");
  // the demo data may hold more than one Napa 500: choose one if the preview asks
  if (await napa.getByTestId("zip-chosen").count() === 0) await napa.getByRole("button", { name: /Napa 500/ }).first().click();
  await unmatched.getByTestId("zip-pair").fill("Seclo");
  await unmatched.getByTestId("zip-pair-option").first().click();
  await page.getByTestId("zip-apply").click();
  await expect(page.getByTestId("zip-result")).toContainText("Stored: 2", { timeout: 30_000 });
  await expect(page.getByTestId("zip-result")).toContainText("approved: 0");

  // both wait in the queue: approve the one matched exactly (bulk), reject the one paired by hand
  await page.goto("/inventory/images/review");
  await expect(page.getByTestId("review-card")).toHaveCount(2, { timeout: 30_000 });
  const paired = page.getByTestId("review-card").filter({ hasText: "Seclo" });
  await paired.getByTestId("review-reject").click();
  await expect(page.getByTestId("review-card")).toHaveCount(1);
  const first = page.getByTestId("review-card").first();
  await expect(first.getByTestId("review-medicine")).toContainText("Napa");
  await first.getByTestId("review-approve").click();
  await expect(page.getByTestId("queue-empty")).toBeVisible();
  await page.getByTestId("tab-approved").click();
  // earlier specs may have approved their own Napa photos: look for the one from this import
  await expect(page.getByTestId("review-card").filter({ hasText: "Napa" }).filter({ hasText: "ZIP import" })).toHaveCount(1);
  await page.getByTestId("tab-rejected").click();
  await expect(page.getByTestId("review-card").filter({ hasText: "Seclo" })).toHaveCount(1);

  // undo: the batch's pictures are gone
  page.on("dialog", (d) => d.accept());
  await page.getByTestId("batch-row").first().getByTestId("batch-undo").click();
  await expect(page.getByTestId("batch-undone").first()).toBeVisible({ timeout: 20_000 });
  const left = await api(page, "GET", "/api/medicine-images/review?status=approved&source=zip_import");
  expect(left.body.data).toHaveLength(0);
});

test("the dashboard shows photo coverage, and nothing is fetched until a contact is entered", async ({ page }) => {
  await login(page);
  await expect(page.getByTestId("photo-coverage")).toBeVisible({ timeout: 30_000 });
  await page.goto("/inventory/images/review");
  await expect(page.getByTestId("fetch-panel")).toBeVisible();
  await expect(page.getByTestId("fetch-dry")).toBeDisabled();
});
