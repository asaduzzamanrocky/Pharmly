// npm run template : writes image-sheet-template.xlsx (the columns, one example row, and how to fill them).
import path from "node:path";
import { fileURLToPath } from "node:url";
import writeExcelFile from "write-excel-file/node";
import { COLUMNS } from "../lib/sheet.mjs";

const here = path.dirname(fileURLToPath(import.meta.url));
const text = (v) => ({ value: v, type: String });
const bold = (v) => ({ value: v, type: String, fontWeight: "bold" });

const sheet = [
  COLUMNS.map(bold),
  ["", "8941100000000", "", "", "", "https://images.maker.example/pictures/pack.jpg", "Maker Ltd.", "Written permission from Maker Ltd. by e-mail on 2026-11-20", "", ""].map(text),
];
const help = [
  [bold("Column"), bold("What to write")],
  ...[
    ["medicine_id", "The PharmaFlow medicine id. Or leave empty and use barcode, or brand + strength + form."],
    ["barcode", "The barcode (format the column as Text so Excel keeps all the digits)."],
    ["brand / strength / form", "For example Napa / 500 mg / Tablet. All three are needed when there is no id or barcode."],
    ["image_url", "The direct address of the picture file (https). Its host must be listed in allowed-hosts.txt."],
    ["source_name", "Who the picture comes from."],
    ["permission_or_licence", 'Required. For example "Written permission from X on 2026-11-20" or "CC0, Wikimedia Commons". Never NC, ND, all rights reserved or fair use.'],
    ["author", "The photographer or owner; required for CC BY and CC BY-SA."],
    ["source_url", "Optional: the page that describes the picture and its licence."],
    ["", "DELETE the example row before you run the sheet. Only use pictures you have permission to use."],
  ].map((r) => r.map(text)),
];

await writeExcelFile([
  { data: sheet, sheet: "images", columns: COLUMNS.map((c) => ({ width: c === "image_url" ? 50 : c === "permission_or_licence" ? 45 : 16 })) },
  { data: help, sheet: "how to fill", columns: [{ width: 24 }, { width: 100 }] },
]).toFile(path.join(here, "..", "image-sheet-template.xlsx"));
console.log("image-sheet-template.xlsx written");
