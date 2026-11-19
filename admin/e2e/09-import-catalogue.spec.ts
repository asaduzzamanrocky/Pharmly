import { expect, test } from "@playwright/test";
import { api, login } from "./helpers";

const CSV = [
  "brand id,brand name,type,slug,dosage form,generic,strength,manufacturer,package container,Package Size",
  "9001,E2E Cold,allopathic,e2e-cold,Syrup,Bromhexine,4 mg/5 ml,E2E Labs,100 ml bottle: ৳ 40.12,",
  "9002,E2E Napa,allopathic,e2e-napa,Tablet,Paracetamol,500 mg,E2E Labs,\"Unit Price: ৳ 1.20,(10's pack: ৳ 12.00),\",\"(10's pack: ৳ 12.00)\"",
  "9003,E2E Split,allopathic,e2e-split,Syrup,Cetirizine,,E2E Labs,\"100 ml bottle: ৳ 60.00,450 ml bottle: ৳ 200.00\",",
  "9004,E2E NoPrice,allopathic,e2e-np,Capsule,Probiotic,2 billion,E2E Labs,Price Unavailable,",
  "9006,E2E Box200,allopathic,e2e-box,Tablet,Cefalexin,250 mg,E2E Labs,\"Unit Price: ৳ 3.00,(200's pack: ৳ 600.00),\",",
  "9008,E2E Recv400,allopathic,e2e-rcv,Capsule,Amoxicillin,125 mg,E2E Labs,\"Unit Price: ৳ 1.50,(400's pack: ৳ 600.00),\",",
  "9009,E2E Mild250,allopathic,e2e-mild,Tablet,Cefixime,200 mg,E2E Labs,\"Unit Price: ৳ 4.00,(250's pack: ৳ 1,000.00),\",",
  "9010,E2E Same300,allopathic,e2e-same,Tablet,Cefpodoxime,100 mg,E2E Labs,\"Unit Price: ৳ 2.00,(300's pack: ৳ 600.00),\",",
  "9005,E2E Big100,allopathic,e2e-big,Capsule,Amoxicillin,500 mg,E2E Labs,\"Unit Price: ৳ 5.00,(100's pack: ৳ 500.00),\",",
].join("\n");

test("import a small catalogue file: upload, confirm the mapping, dry run changes nothing, apply creates the catalogue only", async ({ page }) => {
  await login(page);
  const stockBefore = (await api(page, "GET", "/api/batches?per_page=1")).body;

  await page.goto("/inventory/import");
  await page.getByLabel("Catalogue file").setInputFiles({ name: "e2e-catalogue.csv", mimeType: "text/csv", buffer: Buffer.from(CSV, "utf-8") });
  await expect(page.getByTestId("file-info")).toContainText("9 data rows");
  await expect(page.getByLabel("Brand name (required)", { exact: true })).toHaveValue("brand name");   // recognised by name, shown for confirmation
  await expect(page.getByLabel("Category", { exact: true })).toHaveValue("");                           // the file has no category: type is not used for it

  const before = (await api(page, "GET", "/api/medicines?search=E2E&per_page=50")).body.total;
  await page.getByRole("button", { name: "Dry run (changes nothing)" }).click();
  await expect(page.getByTestId("import-report")).toContainText("Dry run result");
  await expect(page.getByTestId("import-report")).toContainText("Would create");
  await expect(page.getByTestId("import-report")).toContainText("No price in the file");
  expect((await api(page, "GET", "/api/medicines?search=E2E&per_page=50")).body.total).toBe(before);   // a dry run saved nothing

  page.once("dialog", (d) => d.accept());
  await page.getByRole("button", { name: "Apply the import" }).click();
  await expect(page.getByTestId("import-report")).toContainText("Result (imported)");

  const found = (await api(page, "GET", "/api/medicines?search=E2E&per_page=50")).body;
  const names = found.data.map((m: { name: string }) => m.name).sort();
  expect(names).toEqual(["E2E Big100", "E2E Box200", "E2E Cold", "E2E Mild250", "E2E Napa", "E2E Recv400", "E2E Same300", "E2E Split (100 ml bottle)", "E2E Split (450 ml bottle)"]);
  const napa = found.data.find((m: { name: string }) => m.name === "E2E Napa");
  expect([napa.units_per_strip, napa.strips_per_box, napa.selling_price]).toEqual([10, 1, "1.20"]);
  expect(found.data.every((m: { is_online: boolean }) => m.is_online === false)).toBe(true);

  // the catalogue only: no stock was created by the import
  const stockAfter = (await api(page, "GET", "/api/batches?per_page=1")).body;
  expect(stockAfter.total).toBe(stockBefore.total);

  // the gate: imported medicines are held back from the store and the screens say so
  await expect(page.getByTestId("catalogue-review")).toBeVisible();
  await page.goto("/inventory/medicines");
  await expect(page.getByTestId("catalogue-review")).toBeVisible();
  await page.goto("/dashboard");
  await expect(page.getByTestId("catalogue-review")).toBeVisible();
  await expect(page.getByTestId("controlled-warning")).toBeVisible();
  await page.goto("/inventory/import");
  await expect(page.getByTestId("import-report")).toHaveCount(0);   // a fresh visit starts clean; the log has the import
  await expect(page.getByRole("cell", { name: "e2e-catalogue.csv" })).toBeVisible();
});
