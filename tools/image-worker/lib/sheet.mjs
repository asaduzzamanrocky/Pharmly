import fs from "node:fs";
import path from "node:path";
import { createHash } from "node:crypto";
import { readSheet } from "read-excel-file/node";
import { checkAddress } from "./hosts.mjs";

/** The columns (case-insensitive, spaces or dashes may be used instead of "_"). */
export const COLUMNS = ["medicine_id", "barcode", "brand", "strength", "form", "image_url", "source_name", "permission_or_licence", "author", "source_url"];
const ALIASES = { dosage_form: "form", permission: "permission_or_licence", licence: "permission_or_licence", url: "image_url", source_page_url: "source_url", id: "medicine_id" };
const NEVER_LICENCE = /\bcc[\s-]*by[\s-]*(sa[\s-]*)?(nc|nd)\b|non[\s-]*commercial|no[\s-]*deriv|all rights reserved|fair use/i;

export function parseCsv(text) {
  const rows = [];
  let row = [];
  let cell = "";
  let quoted = false;
  const s = text.replace(/^﻿/, "");
  for (let i = 0; i < s.length; i++) {
    const c = s[i];
    if (quoted) {
      if (c === '"' && s[i + 1] === '"') {
        cell += '"';
        i++;
      } else if (c === '"') quoted = false;
      else cell += c;
    } else if (c === '"') quoted = true;
    else if (c === ",") {
      row.push(cell);
      cell = "";
    } else if (c === "\n" || c === "\r") {
      if (c === "\r" && s[i + 1] === "\n") i++;
      row.push(cell);
      rows.push(row);
      row = [];
      cell = "";
    } else cell += c;
  }
  if (cell !== "" || row.length) {
    row.push(cell);
    rows.push(row);
  }
  return rows;
}

export async function readRows(file) {
  const ext = path.extname(file).toLowerCase();
  if (ext === ".csv") return parseCsv(fs.readFileSync(file, "utf8"));
  if (ext === ".xlsx") return readSheet(file); // the first sheet
  throw new Error("The sheet must be .xlsx or .csv");
}

export const fileHash = (file) => createHash("sha256").update(fs.readFileSync(file)).digest("hex");

/**
 * Checks the whole sheet before anything is downloaded.
 * @returns {{rows: Array<{line:number, data:object, status:"valid"|"invalid"|"blocked"|"duplicate_url", reason:string}>, summary:object}}
 */
export function validate(table, allowed) {
  const header = (table[0] ?? []).map((h) => {
    const k = String(h ?? "").trim().toLowerCase().replace(/[\s-]+/g, "_");
    return ALIASES[k] ?? k;
  });
  const missing = ["image_url", "source_name", "permission_or_licence"].filter((c) => !header.includes(c));
  if (missing.length) throw new Error(`The sheet is missing the column(s): ${missing.join(", ")}`);
  if (!header.includes("medicine_id") && !header.includes("barcode") && !header.includes("brand")) throw new Error("The sheet needs a medicine_id, barcode, or brand (+ strength + form) column.");

  const seenUrls = new Map();
  const rows = [];
  for (let i = 1; i < table.length; i++) {
    const cells = table[i] ?? [];
    if (cells.every((c) => c === null || c === undefined || String(c).trim() === "")) continue;
    const data = Object.fromEntries(COLUMNS.map((c) => [c, ""]));
    header.forEach((h, j) => {
      if (COLUMNS.includes(h)) data[h] = String(cells[j] ?? "").trim();
    });
    const push = (status, reason) => rows.push({ line: i + 1, data, status, reason });

    const why = [];
    if (data.medicine_id && !/^\d+$/.test(data.medicine_id)) why.push("medicine_id must be a whole number");
    if (!data.medicine_id && !data.barcode && !(data.brand && data.strength && data.form)) why.push("no medicine identifier (medicine_id, barcode, or brand + strength + form)");
    if (!data.image_url) why.push("image_url is empty");
    if (!data.source_name) why.push("source_name is empty");
    if (!data.permission_or_licence) why.push("permission_or_licence is empty (write who gave permission and when, or the open licence)");
    else if (NEVER_LICENCE.test(data.permission_or_licence)) why.push("this licence is never accepted (non-commercial, no-derivatives, all rights reserved or fair use)");
    if (why.length) {
      push("invalid", why.join("; "));
      continue;
    }
    const address = checkAddress(data.image_url, allowed);
    if (!address.ok) {
      push("blocked", address.reason);
      continue;
    }
    if (seenUrls.has(data.image_url)) {
      push("duplicate_url", `the same image_url as line ${seenUrls.get(data.image_url)}`);
      continue;
    }
    seenUrls.set(data.image_url, i + 1);
    push("valid", "");
  }
  const count = (s) => rows.filter((r) => r.status === s).length;
  return { rows, summary: { total: rows.length, valid: count("valid"), invalid: count("invalid"), blocked_host: count("blocked"), duplicate_url: count("duplicate_url") } };
}
