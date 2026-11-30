import fs from "node:fs";
import path from "node:path";
import { zipSync } from "fflate";
import writeExcelFile from "write-excel-file/node";

/** Exactly the columns the PharmaFlow "Import images (ZIP)" reads (plus two hashes it ignores). */
export const MANIFEST_COLUMNS = ["file", "medicine_id", "barcode", "brand", "strength", "form", "source_name", "source_url", "permission_or_licence", "author", "retrieved_at", "sha256", "perceptual_hash"];

const csvCell = (v) => (/[",\r\n]/.test(String(v ?? "")) ? `"${String(v).replace(/"/g, '""')}"` : String(v ?? ""));

export const manifestCsv = (records) => [MANIFEST_COLUMNS.join(","), ...records.map((r) => MANIFEST_COLUMNS.map((c) => csvCell(r[c])).join(","))].join("\r\n") + "\r\n";

/** manifest.csv, report.xlsx and import-<stamp>.zip (one WebP per row plus the manifest) in the run's outbox folder. */
export async function writeOutputs(outbox, stamp, records, report) {
  fs.mkdirSync(path.join(outbox, "images"), { recursive: true });
  const manifest = manifestCsv(records);
  fs.writeFileSync(path.join(outbox, "manifest.csv"), manifest);

  const zipName = `import-${stamp}.zip`;
  const files = { "manifest.csv": new TextEncoder().encode(manifest) };
  for (const r of records) files[`images/${r.file}`] = [new Uint8Array(fs.readFileSync(path.join(outbox, "images", r.import_file))), { level: 0 }];
  fs.writeFileSync(path.join(outbox, zipName), zipSync(files));

  const head = ["line", "status", "reason", "medicine_id", "barcode", "brand", "strength", "form", "source_name", "permission_or_licence", "image_url"].map((v) => ({ value: v, fontWeight: "bold" }));
  const body = report.map((r) => [r.line, r.status, r.reason, r.data.medicine_id, r.data.barcode, r.data.brand, r.data.strength, r.data.form, r.data.source_name, r.data.permission_or_licence, r.data.image_url].map((v) => ({ value: String(v ?? ""), type: String })));
  await writeExcelFile([head, ...body]).toFile(path.join(outbox, "report.xlsx"));

  return zipName;
}
