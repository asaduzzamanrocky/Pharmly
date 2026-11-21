import { deflateSync } from "node:zlib";
import { expect, test } from "@playwright/test";
import { api, login } from "./helpers";

test.describe.configure({ mode: "serial" });

const inAYear = () => new Date(Date.now() + 365 * 86400000).toISOString().slice(0, 10);

/** A real PNG built in the test (solid colour), so no picture has to be stored in git. */
function png(size: number): Buffer {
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
  const row = Buffer.concat([Buffer.from([0]), Buffer.from(Array.from({ length: size }, () => [20, 120, 140]).flat())]);
  return Buffer.concat([Buffer.from([137, 80, 78, 71, 13, 10, 26, 10]), chunk("IHDR", ihdr), chunk("IDAT", deflateSync(Buffer.concat(Array.from({ length: size }, () => row)))), chunk("IEND", Buffer.alloc(0))]);
}

test("receiving a medicine that has no photo offers an optional photo step (camera capture and file); a bad file never blocks receiving", async ({ page }) => {
  await login(page);
  await page.goto("/inventory/receive-stock");
  await page.getByTestId("catalogue-input").fill("Ibuprofen");
  await page.getByTestId("catalogue-result").first().click();
  await expect(page.getByTestId("price-fields")).toBeVisible();
  await expect(page.getByTestId("photo-step")).toBeVisible();
  await expect(page.getByTestId("photo-step-camera")).toHaveAttribute("capture", "environment");       // opens the phone camera

  // a file that is not a picture: refused with a message, the form is still usable and receiving works
  await page.getByTestId("photo-step-file").setInputFiles({ name: "bad.png", mimeType: "image/png", buffer: Buffer.from("<?php echo 1; ?>") });
  await expect(page.getByText(/receiving is not affected/)).toBeVisible();
  await expect(page.getByTestId("photo-step")).toBeVisible();
  await page.getByLabel(/Batch number/).fill("E2E-PH-1");
  await page.getByLabel(/Expiry date/).fill(inAYear());
  await page.getByLabel(/Purchase price/).fill("1");
  await page.getByLabel(/Quantity received/).fill("1");
  await page.getByRole("button", { name: "Receive stock" }).click();
  await expect(page.getByText(/Received .* of Ibuprofen/).first()).toBeVisible();

  // again, this time with a real picture
  await page.getByTestId("catalogue-input").fill("Ibuprofen");
  await page.getByTestId("catalogue-result").first().click();
  await expect(page.getByTestId("photo-step")).toBeVisible();
  await page.getByTestId("photo-step-camera").setInputFiles({ name: "shot.png", mimeType: "image/png", buffer: png(300) });
  await expect(page.getByTestId("photo-step")).toHaveCount(0);                                         // saved: the step goes away
  const m = (await api(page, "GET", "/api/medicines?search=Ibuprofen&per_page=1")).body.data[0];
  expect((await api(page, "GET", `/api/medicines/${m.id}/image`)).body.image).toBeTruthy();
});

test("Photos missing report: medicines without a photo, stocked first, with the bulk attach tool one click away; bulk attach needs a source note", async ({ page }) => {
  await login(page);
  await page.goto("/inventory/images/missing");
  await expect(page.getByTestId("missing-count")).toBeVisible();
  await expect(page.getByTestId("missing-table")).not.toContainText("Ibuprofen");                      // it has a photo now
  await page.getByTestId("to-bulk").click();
  await expect(page).toHaveURL(/inventory\/images$/);

  await page.getByTestId("bulk-files").setInputFiles([{ name: "napa-500mg.png", mimeType: "image/png", buffer: png(200) }]);
  await expect(page.getByTestId("bulk-preview")).toBeVisible({ timeout: 20_000 });
  await expect(page.getByTestId("bulk-apply")).toBeDisabled();                                         // no source note yet
  await page.getByTestId("source-note").fill("Photos taken in our shop");
  await expect(page.getByTestId("bulk-apply")).toBeEnabled();
});
