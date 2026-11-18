import { test as setup } from "@playwright/test";
import { loginWithForm } from "./helpers";

setup("log in as the admin and save the session", async ({ page }) => {
  await loginWithForm(page);
  await page.context().storageState({ path: "e2e/.auth/admin.json" });
});
