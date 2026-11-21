import path from "node:path";
import { mkdirSync } from "node:fs";
import { expect, test } from "@playwright/test";

// Screenshots of the main pages at 360, 768 and 1280 px in English and Bangla, saved to docs/screenshots (not committed).
// Run:  SHOTS=1 npx playwright test e2e/screenshots.spec.ts
test.skip(!process.env.SHOTS, "set SHOTS=1 to take the screenshots");

const out = path.resolve(__dirname, "..", "..", "docs", "screenshots");
const PAGES: [string, string][] = [["home", "/"], ["list", "/products"], ["track", "/track"], ["login", "/login"], ["about", "/about"], ["notfound", "/no-such-page"], ["cart", "/cart"]];

for (const lang of ["en", "bn"]) {
  for (const width of [360, 768, 1280]) {
    test(`screenshots ${lang} ${width}px`, async ({ page }) => {
      mkdirSync(out, { recursive: true });
      await page.setViewportSize({ width, height: 900 });
      await page.context().addCookies([{ name: "lang", value: lang, domain: "localhost", path: "/" }]);
      const find = await page.request.get("http://127.0.0.1:8011/api/store/products?search=Napa&per_page=5", { headers: { Accept: "application/json" } });
      const id = (await find.json()).data[0]?.id;
      const pages = [...PAGES, ...(id ? ([["detail", `/products/${id}`]] as [string, string][]) : [])];
      for (const [name, url] of pages) {
        await page.goto(url);
        await page.waitForLoadState("networkidle");
        const sideways = await page.evaluate(() => document.documentElement.scrollWidth > document.documentElement.clientWidth + 1);
        expect(sideways, `${name} ${lang} ${width}px scrolls sideways`).toBe(false);
        await page.screenshot({ path: path.join(out, `${lang}-${width}-${name}.png`), fullPage: true });
      }
    });
  }
}
