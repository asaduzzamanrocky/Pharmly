import { expect, test } from "@playwright/test";
import { api, login } from "./helpers";

test.describe.configure({ mode: "serial" });

test("Medicine directory settings: safe defaults, the interim switch shows a warning, saving is audited, and the controlled-list banner explains the three states", async ({ page }) => {
  await login(page);
  await page.goto("/storefront/directory");
  await expect(page.getByRole("heading", { name: "Medicine directory", exact: true })).toBeVisible();

  // safe defaults
  for (const id of ["dir-enabled", "dir-prices", "dir-verified", "dir-interim"]) await expect(page.getByTestId(id)).not.toBeChecked();
  await expect(page.getByTestId("save-directory")).toBeDisabled();

  // the three states and the counts are in plain words
  await expect(page.getByTestId("state-directory")).toContainText("OFF");
  await expect(page.getByTestId("state-gate")).toContainText("Ordering gate");
  await expect(page.getByTestId("state-list")).toContainText("NOT official");
  await expect(page.getByTestId("count-visible")).toBeVisible();
  await expect(page.getByTestId("count-controlled")).toBeVisible();
  await expect(page.getByTestId("count-gate")).toBeVisible();

  // the warning next to the interim switch says it is not the official list
  await expect(page.getByTestId("interim-warning")).toContainText("NOT the official Bangladesh list");

  // change a text and two switches, save
  await page.getByTestId("dir-enabled").check();
  await page.getByTestId("dir-interim").check();
  await page.getByTestId("dir-title-en").fill("E2E medicine finder");
  await page.getByTestId("dir-sec-alternatives").uncheck();
  await page.getByTestId("save-directory").click();
  await expect(page.getByTestId("state-directory")).toContainText("ON but not marked verified");

  // persisted
  await page.reload();
  await expect(page.getByTestId("dir-enabled")).toBeChecked();
  await expect(page.getByTestId("dir-interim")).toBeChecked();
  await expect(page.getByTestId("dir-title-en")).toHaveValue("E2E medicine finder");
  await expect(page.getByTestId("dir-sec-alternatives")).not.toBeChecked();

  // audited with who, old and new
  const logs = await api(page, "GET", "/api/audit-logs?action=directory.settings.changed");
  expect(logs.status).toBe(200);
  const text = JSON.stringify(logs.body);
  expect(text).toContain("directory.settings.changed");
  expect(text).toContain("directory_interim_info_only");

  // the public API follows the switch (no login)
  const cfg = await page.request.get("/api/public/directory/config");
  expect((await cfg.json()).enabled).toBe(true);

  // the banner also sits on the controlled-list page
  await page.goto("/inventory/controlled-list");
  await expect(page.getByTestId("directory-banner")).toBeVisible();
  await expect(page.getByTestId("state-gate")).toBeVisible();

  // put everything back to the safe defaults
  await page.goto("/storefront/directory");
  await page.getByTestId("dir-enabled").uncheck();
  await page.getByTestId("dir-interim").uncheck();
  await page.getByTestId("dir-sec-alternatives").check();
  await page.getByTestId("dir-title-en").fill("Medicine directory");
  await page.getByTestId("save-directory").click();
  await expect(page.getByTestId("state-directory")).toContainText("OFF");
});
