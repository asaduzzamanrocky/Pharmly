import { expect, test } from "@playwright/test";
import { api, login } from "./helpers";

const API = `http://127.0.0.1:${process.env.E2E_API_PORT || "8010"}`;

test("Shop identity: edit the name and contact details, set two opening ranges that close after midnight, and the public settings show them; an overlap is refused", async ({ page, request }) => {
  await login(page);
  await page.goto("/settings/identity");
  await expect(page.getByRole("heading", { name: "Shop identity" })).toBeVisible();

  await page.getByLabel("Shop name (English)").fill("E2E Identity Pharmacy");
  await page.getByLabel("Shop name (Bangla)").fill("E2E BN NAME");
  await page.getByLabel("DGDA licence number").fill("DGDA-IDENT-1");
  await page.getByLabel("Phone", { exact: true }).fill("01711223344");
  await page.getByLabel("WhatsApp number").fill("01811223344");
  await page.getByLabel("Address", { exact: true }).fill("5 Test Road, Dhaka");

  // Monday: two ranges, the second closes after midnight
  const mon = page.getByTestId("hours-mon");
  await mon.getByRole("combobox").selectOption("hours");
  await mon.getByRole("button", { name: "+ Add a second range" }).click();
  await mon.locator('input[type="time"]').nth(0).fill("09:00");
  await mon.locator('input[type="time"]').nth(1).fill("13:00");
  await mon.locator('input[type="time"]').nth(2).fill("17:00");
  await mon.locator('input[type="time"]').nth(3).fill("02:00");
  await expect(mon).toContainText("closes after midnight");
  await page.getByRole("button", { name: "Save" }).click();
  await expect(page.getByText("Shop identity saved")).toBeVisible();

  const shop = await (await request.get(`${API}/api/store/settings`, { headers: { Accept: "application/json" } })).json();
  expect(shop.shop_name).toBe("E2E Identity Pharmacy");
  expect(shop.shop_name_bn).toBe("E2E BN NAME");
  expect(shop.licence_no).toBe("DGDA-IDENT-1");
  expect(shop.phone_tel).toBe("tel:+8801711223344");

  // an overlapping second range is refused, and the refused change is not saved
  await page.reload();
  const mon2 = page.getByTestId("hours-mon");
  await mon2.locator('input[type="time"]').nth(2).fill("12:00");
  await page.getByRole("button", { name: "Save" }).click();
  await expect(mon2.getByText(/overlap/i)).toBeVisible();
  const after = await api(page, "GET", "/api/settings/identity");
  expect(after.body.opening_hours.mon.ranges[1].open).toBe("17:00");
});
