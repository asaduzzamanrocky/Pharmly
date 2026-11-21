import { expect, test } from "@playwright/test";
import { login } from "./helpers";

const API = `http://127.0.0.1:${process.env.E2E_API_PORT || "8010"}`;
const JSON_HEADERS = { Accept: "application/json" };

test("Content pages: edit About in English and in the Bangla fields, an Admin reviews it, and the public page shows the right text per language", async ({ page, request }) => {
  await login(page);
  await page.goto("/settings/pages");
  await expect(page.getByTestId("page-row-about")).toContainText("Template");
  await page.getByTestId("page-row-about").click();
  await expect(page.getByTestId("page-status")).toContainText("Template");
  await expect(page.getByTestId("review-button")).toBeDisabled();            // the template text cannot be reviewed

  await page.getByTestId("title-en").fill("About E2E Pharmacy");
  const body = page.getByTestId("body-en");
  await body.click();
  await body.press("Control+A");
  await body.pressSequentially("We are open every day and we are glad to help.");
  await page.getByTestId("title-bn").fill("BN-TITLE-MARK");
  const bn = page.getByTestId("body-bn");
  await bn.click();
  await bn.pressSequentially("BN-BODY-MARK");
  await page.getByRole("button", { name: "Save" }).click();
  await expect(page.getByText("Page saved")).toBeVisible();
  await expect(page.getByTestId("page-status")).toContainText("Edited");

  const list = await (await request.get(`${API}/api/store/pages`, { headers: JSON_HEADERS })).json();
  expect(list.find((p: { slug: string }) => p.slug === "about").indexable).toBe(false);   // not reviewed yet

  page.once("dialog", (d) => d.accept());
  await page.getByTestId("review-button").click();
  await expect(page.getByText("Marked as reviewed")).toBeVisible();
  await expect(page.getByTestId("page-status")).toContainText("Reviewed");

  const en = await (await request.get(`${API}/api/store/pages/about`, { headers: { ...JSON_HEADERS, "X-Language": "en" } })).json();
  expect(en.title).toBe("About E2E Pharmacy");
  expect(en.body).toContain("glad to help");
  const bnView = await (await request.get(`${API}/api/store/pages/about`, { headers: { ...JSON_HEADERS, "X-Language": "bn" } })).json();
  expect(bnView.title).toBe("BN-TITLE-MARK");
  expect(bnView.body).toContain("BN-BODY-MARK");

  // a later edit takes the review away
  await page.reload();
  await page.getByTestId("title-en").fill("About E2E Pharmacy 2");
  await page.getByRole("button", { name: "Save" }).click();
  await expect(page.getByTestId("page-status")).toContainText("Edited");
});
