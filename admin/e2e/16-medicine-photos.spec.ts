import { expect, test } from "@playwright/test";
import { deflateSync } from "node:zlib";
import { login } from "./helpers";

/** A real PNG of the given size (solid colour), built here so no picture has to be stored in git. */
function png(size: number, rgb: [number, number, number]): Buffer {
  const table = Array.from({ length: 256 }, (_, n) => {
    let c = n;
    for (let k = 0; k < 8; k++) c = c & 1 ? 0xedb88320 ^ (c >>> 1) : c >>> 1;
    return c >>> 0;
  });
  const crc = (b: Buffer) => {
    let c = 0xffffffff;
    for (const x of b) c = table[(c ^ x) & 0xff] ^ (c >>> 8);
    return (c ^ 0xffffffff) >>> 0;
  };
  const chunk = (type: string, data: Buffer) => {
    const len = Buffer.alloc(4);
    len.writeUInt32BE(data.length);
    const td = Buffer.concat([Buffer.from(type), data]);
    const c = Buffer.alloc(4);
    c.writeUInt32BE(crc(td));
    return Buffer.concat([len, td, c]);
  };
  const ihdr = Buffer.alloc(13);
  ihdr.writeUInt32BE(size, 0);
  ihdr.writeUInt32BE(size, 4);
  ihdr[8] = 8;
  ihdr[9] = 2;
  const row = Buffer.concat([Buffer.from([0]), Buffer.from(Array.from({ length: size }, () => rgb).flat())]);
  const raw = Buffer.concat(Array.from({ length: size }, () => row));
  return Buffer.concat([Buffer.from([137, 80, 78, 71, 13, 10, 26, 10]), chunk("IHDR", ihdr), chunk("IDAT", deflateSync(raw)), chunk("IEND", Buffer.alloc(0))]);
}

test("Medicine photo: a file that is not a picture is refused, a real picture is shown after upload", async ({ page }) => {
  await login(page);
  await page.goto("/inventory/medicines");
  await page.getByPlaceholder(/Search by brand name/).fill("Napa");
  const row = page.getByRole("row").filter({ hasText: "Napa" }).first();
  await row.getByRole("button", { name: "Actions" }).click();
  await page.getByRole("button", { name: "Photo" }).click();
  await expect(page.getByTestId("photo-preview")).toContainText("No photo");

  await page.getByTestId("photo-file").setInputFiles({ name: "evil.png", mimeType: "image/png", buffer: Buffer.from("<?php echo 1; ?>") });
  await expect(page.getByTestId("photo-preview")).toContainText("No photo");

  await page.getByTestId("photo-file").setInputFiles({ name: "napa.png", mimeType: "image/png", buffer: png(240, [20, 120, 140]) });
  await expect(page.getByTestId("photo-preview").locator("img")).toBeVisible({ timeout: 20_000 });
});

test("Bulk photos: files named after a medicine are checked in a preview and nothing is saved until Attach", async ({ page }) => {
  await login(page);
  await page.goto("/inventory/images");
  await page.getByTestId("bulk-files").setInputFiles([
    { name: "napa-500mg.png", mimeType: "image/png", buffer: png(200, [200, 60, 60]) },
    { name: "no-such-medicine-xyz.png", mimeType: "image/png", buffer: png(200, [60, 60, 200]) },
  ]);
  await expect(page.getByTestId("bulk-preview")).toBeVisible({ timeout: 20_000 });
  await expect(page.getByTestId("bulk-row-no-such-medicine-xyz.png")).toContainText("No medicine found");
  await expect(page.getByTestId("bulk-row-napa-500mg.png")).toBeVisible();
  await expect(page.getByTestId("bulk-result")).toHaveCount(0);
});
