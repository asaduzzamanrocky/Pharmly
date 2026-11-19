// Bangla review pack: reads every UI string from the source files, and writes reviewed Bangla back.
// No dependencies (Node 20+). Nothing here ever invents or changes Bangla text: it only moves what a person typed in the CSV.
import fs from "node:fs";
import path from "node:path";

export const DRAFT_COLUMN = "Bangla draft (machine, unreviewed)";
export const HEADER = ["key", "English", "Bangla", "where it appears", "medical/financial term", DRAFT_COLUMN, "category", "section", "stored in"];

/**
 * Machine drafts (tools/bangla/drafts/*.json: key -> draft; an admin key may be written without its "admin:" prefix).
 * They exist only to help a reviewer: they are shown in their own CSV column, are never read by the import, and never reach a screen.
 */
export function loadDrafts(dir) {
  const out = {};
  if (!fs.existsSync(dir)) return out;
  for (const f of fs.readdirSync(dir).filter((x) => x.endsWith(".json")).sort()) Object.assign(out, JSON.parse(fs.readFileSync(path.join(dir, f), "utf8")));
  return out;
}

// ---------------------------------------------------------------- small helpers
const read = (root, rel) => fs.readFileSync(path.join(root, rel), "utf8");
const exists = (root, rel) => fs.existsSync(path.join(root, rel));
export const norm = (s) => String(s).replace(/\s+/g, " ").trim();
const unq = (s) => JSON.parse(`"${s}"`); // a double-quoted source literal -> its text
const q = (s) => JSON.stringify(s); // text -> a double-quoted source literal (Bangla stays as typed)

function walk(dir, exts, skip = /(^|[\\/])(node_modules|\.next|\.next-e2e|e2e|vendor|\.git|test-results)([\\/]|$)/) {
  const out = [];
  if (!fs.existsSync(dir)) return out;
  for (const e of fs.readdirSync(dir, { withFileTypes: true })) {
    const p = path.join(dir, e.name);
    if (skip.test(p)) continue;
    if (e.isDirectory()) out.push(...walk(p, exts, skip));
    else if (exts.some((x) => e.name.endsWith(x))) out.push(p);
  }
  return out;
}

/** The block of lines between `startRe` (a line) and the next line that is exactly `endLine`; returns [firstLineIndex, endLineIndex] over `lines`. */
function block(lines, startRe, endLine = "};") {
  const s = lines.findIndex((l) => startRe.test(l));
  if (s < 0) return null;
  let e = s + 1;
  while (e < lines.length && lines[e].trimEnd() !== endLine) e++;
  return [s, e];
}

const ENTRY = /^(\s*)(?:"((?:[^"\\]|\\.)*)"|([A-Za-z_$][\w$]*))\s*:\s*"((?:[^"\\]|\\.)*)",?\s*$/;
function entries(lines, [s, e]) {
  const out = [];
  for (let i = s + 1; i < e; i++) {
    const m = ENTRY.exec(lines[i]);
    if (m) out.push({ i, key: m[2] !== undefined ? unq(m[2]) : m[3], value: unq(m[4]), indent: m[1] });
  }
  return out;
}

// ---------------------------------------------------------------- placeholders
/** :name  {count}  %s  %d  %1$s  - the tokens a translation must keep exactly. */
export function placeholders(text) {
  const out = [];
  for (const m of String(text).matchAll(/(?<![\w:]):[a-zA-Z_][a-zA-Z0-9_]*|\{[a-zA-Z_][\w.]*\}|%(?:\d+\$)?[sdif]/g)) out.push(m[0]);
  return out.sort();
}
export const samePlaceholders = (a, b) => JSON.stringify(placeholders(a)) === JSON.stringify(placeholders(b));

// ---------------------------------------------------------------- medical / financial terms
const CATS = [
  ["controlled", /controlled|narcotic|schedule\b/i],
  ["prescription", /prescription|\brx\b|doctor|patient|pharmacist|dgda|licen[cs]e/i],
  ["expiry", /expir|\bmfg\b|shelf life|write.?off|date of manufacture/i],
  ["dosage", /\bdos(e|age)\b|\bmg\b|\bml\b|strength|tablet|capsule|syrup|injection|\bstrips?\b|\bboxe?s?\b|pack size|per (day|strip|box|unit|tablet)|units? in a|dosing|\bunits?\b|\bpcs?\b/i],
  ["medicine", /medicine|drug|generic|brand|batch|stock|inventory|catalogue|refill|pharmacy|alternative|substitut|reorder/i],
  ["refund", /refund|return|cancel/i],
  ["vat", /\bvat\b|\btax\b|\bbin\b|\bgst\b/i],
  ["cash", /cash|payment|\bpaid\b|\bpay\b|change|drawer|shift|bkash|nagad|\bcard\b|\bdue\b|dues|credit|price|total|amount|\bbdt\b|৳|discount|invoice|receipt|expense|income|profit|loss|balance|register|\bcost\b|\bmrp\b|baki|otp/i],
];
export function categoriesOf(...texts) {
  const hay = texts.join(" ");
  return CATS.filter(([, re]) => re.test(hay)).map(([n]) => n);
}

// ---------------------------------------------------------------- source readers
// Each reader returns rows { key, english, bangla|null, where:[...], importable:bool, store, apply?:(...) } - `store` says where Bangla is kept.

function adminDict(root) {
  const rel = "admin/src/lib/i18n.tsx";
  if (!exists(root, rel)) return [];
  const lines = read(root, rel).split(/\r?\n/);
  const b = block(lines, /^const bn: Record<string, string> = \{/);
  if (!b) return [];
  return entries(lines, b).map((x) => ({ key: `admin:${x.key}`, english: x.key, bangla: x.value, where: [`${rel}:${x.i + 1} (menus, breadcrumbs, POS)`], store: "admin/src/lib/i18n.tsx (bn map)", importable: true }));
}

function storefrontDict(root) {
  const rel = "storefront/src/lib/i18n.tsx";
  if (!exists(root, rel)) return [];
  const lines = read(root, rel).split(/\r?\n/);
  const be = block(lines, /^const en = \{/, "} as const;");
  const bb = block(lines, /^const bn: (?:Partial<)?Record<Key, string>>? = \{/);
  if (!be || !bb) return [];
  const bn = new Map(entries(lines, bb).map((x) => [x.key, x]));
  return entries(lines, be).map((x) => ({
    key: `store.${x.key}`,
    english: x.value,
    bangla: bn.has(x.key) ? bn.get(x.key).value : null,
    where: [`${rel}:${x.i + 1} (storefront, t("${x.key}"))`],
    store: "storefront/src/lib/i18n.tsx (bn)",
    importable: true,
  }));
}

function receiptLabels(root) {
  const rel = "admin/src/lib/receipt.ts";
  if (!exists(root, rel)) return [];
  const lines = read(root, rel).split(/\r?\n/);
  const s = lines.findIndex((l) => /^const LABELS = \{/.test(l));
  if (s < 0) return [];
  const enS = lines.findIndex((l, i) => i > s && /^\s{2}en: \{/.test(l));
  const bnS = lines.findIndex((l, i) => i > s && /^\s{2}bn: \{/.test(l));
  const end = lines.findIndex((l, i) => i > bnS && /^\s{2}\},?\s*$/.test(l));
  if (enS < 0 || bnS < 0 || end < 0) return [];
  const pos = exists(root, "admin/src/lib/pos.ts") ? read(root, "admin/src/lib/pos.ts") : "";
  const methodEn = {};
  const mm = /export const METHOD_LABEL[^=]*=\s*\{([^}]*)\}/.exec(pos);
  if (mm) for (const p of mm[1].matchAll(/(\w+):\s*"((?:[^"\\]|\\.)*)"/g)) methodEn[p[1]] = unq(p[2]);

  const grab = (from, to) => {
    const out = {};
    for (let i = from + 1; i < to; i++) {
      const l = lines[i];
      const flat = /^\s+(\w+):\s*"((?:[^"\\]|\\.)*)",?\s*$/.exec(l);
      if (flat) out[flat[1]] = { v: unq(flat[2]), i };
      const nested = /^\s+(unit|method):\s*\{(.*)\}/.exec(l);
      if (nested) for (const p of nested[2].matchAll(/(\w+):\s*"((?:[^"\\]|\\.)*)"/g)) out[`${nested[1]}.${p[1]}`] = { v: unq(p[2]), i };
    }
    return out;
  };
  const en = grab(enS, bnS);
  const bn = grab(bnS, end);
  for (const k of Object.keys(methodEn)) en[`method.${k}`] = { v: methodEn[k], i: -1 };
  const labelNote = (k) => (k.startsWith("method.") ? `${rel} (payment method on the receipt)` : `${rel}:${(bn[k] ?? en[k]).i + 1} (receipt, 58/80 mm)`);
  return Object.keys(en).map((k) => ({ key: `receipt.${k}`, english: en[k].v, bangla: bn[k] ? bn[k].v : null, where: [labelNote(k)], store: "admin/src/lib/receipt.ts (LABELS.bn)", importable: !!bn[k] }));
}

// ---- English-only literals found in the screens ------------------------------------------------
const ENT = { "&amp;": "&", "&nbsp;": " ", "&middot;": "·", "&times;": "×", "&apos;": "'", "&quot;": '"', "&lt;": "<", "&gt;": ">", "&rsquo;": "’", "&ndash;": "–", "&mdash;": "—", "&hellip;": "…", "&bull;": "•" };
const decode = (s) => s.replace(/&#?\w+;/g, (m) => ENT[m] ?? m);
const lastId = (expr) => (expr.match(/[A-Za-z_]\w*/g) || ["value"]).pop();

function cleanLiteral(raw) {
  let s = decode(raw).replace(/\$\{([^{}]*)\}/g, (_, e) => `{${lastId(e)}}`).replace(/\{([^{}]*)\}/g, (_, e) => `{${lastId(e)}}`);
  s = norm(s);
  if (!s || /[{}]/.test(s.replace(/\{[A-Za-z_]\w*\}/g, ""))) return null; // left-over code
  if (/=>|&&|\|\||[=;[\]]|\w\(|<|>|\\n|^[\d\s.,:;/%\-+()]*$/.test(s)) return null;
  // pieces of code that happen to sit between two angle brackets: ") : (", "x ? (", "as Record", "?.", a leading , ) ( or quote
  if (/\?\s*\(|\)\s*:\s*\(|\bas\s+[A-Z]|\?\.|\bapi\s*\.|React\.|^[,)("']/.test(s) && !/^\([A-Za-z]/.test(s)) return null;
  if (/\{[A-Za-z_]\w*\}[A-Za-z]|[A-Za-z]\{[A-Za-z_]\w*\}/.test(s) && !/\s/.test(s)) return null;
  if (/^[&:?]|VariantProps|\{(color|px|right|collapse|left|top|f6f6f6)\}|^\(?(edit|main)\)?\.?$|\.ttf$|:\s*string|^English text$/.test(s)) return null;
  if ((s.match(/\(/g) || []).length !== (s.match(/\)/g) || []).length) return null;
  const words = s.replace(/\{[A-Za-z_]\w*\}/g, "").match(/[A-Za-z]{2,}/g);
  if (!words) return null;
  if (/^[a-z][a-z0-9]*([_-][a-z0-9]+)+$/.test(s) || /^[a-z]+[A-Z]/.test(s)) return null; // identifiers, css-ish
  if (/^(https?:|\/|\.|#|@)/.test(s)) return null;
  if (/^(Promise|Record|Array|Partial|Omit|Pick|Set|Map)$/.test(s) || /^[a-z]+$/.test(s) && s.length < 6) return null;
  return s;
}

const JSX_TEXT = />([^<>]*[A-Za-z][^<>]*)</g;
const ATTR = /\b(?:placeholder|title|aria-label|alt|label|description|helpText|emptyText|header|hint)=(?:"([^"]+)"|\{`([^`]+)`\}|\{"([^"]+)"\})/g;
const OBJ = /\b(?:label|title|header|description|placeholder|message|text|hint|error)\s*:\s*(?:"([^"\n]+)"|'([^'\n]+)'|`([^`\n]+)`)/g;
const CALL = /\b(?:toast(?:\.\w+)?|setError|setMessage|setMsg|setNotice|setSuccess|setStatus|alert|confirm|notify)\(\s*(?:"([^"\n]+)"|'([^'\n]+)'|`([^`\n]+)`)/g;

function scanTsx(root, dirRel, skipFiles = []) {
  const found = new Map();
  for (const file of walk(path.join(root, dirRel), [".tsx", ".ts"])) {
    const rel = path.relative(root, file).split(path.sep).join("/");
    if (skipFiles.includes(rel) || /\.d\.ts$/.test(rel)) continue;
    const src = fs.readFileSync(file, "utf8");
    const lineOf = (idx) => src.slice(0, idx).split("\n").length;
    const add = (raw, idx) => {
      const s = cleanLiteral(raw);
      if (!s) return;
      const e = found.get(s) ?? [];
      e.push(`${rel}:${lineOf(idx)}`);
      found.set(s, e);
    };
    // text between tags, over several lines; the start is the line of the first letter
    for (const m of src.matchAll(JSX_TEXT)) add(m[1], m.index + 1 + m[1].search(/\S/));
    for (const re of [ATTR, OBJ, CALL]) for (const m of src.matchAll(re)) add(m[1] ?? m[2] ?? m[3], m.index);
  }
  return found;
}

// ---- API strings --------------------------------------------------------------------------------
const PSTR = `(?:'((?:[^'\\\\]|\\\\.)*)'|"((?:[^"\\\\]|\\\\.)*)")`;

function phpText(single, double) {
  if (single !== undefined) return single.replace(/\\'/g, "'").replace(/\\\\/g, "\\");
  return double
    .replace(/\\"/g, '"')
    .replace(/\{\$([^}]+)\}/g, (_, e) => `{${lastId(e)}}`)
    .replace(/\$([A-Za-z_]\w*)/g, (_, v) => `{${v}}`);
}
const apiText = (s) => {
  s = norm(s);
  if (!/[A-Za-z]{3,}.*\s.*[A-Za-z]{2,}|^[A-Z][a-z]+\.?$/.test(s)) return null;
  if (/^[a-z_.]+$/.test(s) || /[$]|::|->/.test(s)) return null;
  return s;
};

function apiStrings(root) {
  const found = new Map();
  const add = (s, where, joined) => {
    const t = joined ? null : apiText(s); // a piece of a longer, concatenated text is not a message of its own
    if (!t) return;
    const e = found.get(t) ?? [];
    e.push(where);
    found.set(t, e);
  };
  for (const file of walk(path.join(root, "api/app"), [".php"])) {
    const rel = path.relative(root, file).split(path.sep).join("/");
    const src = fs.readFileSync(file, "utf8");
    const lineOf = (idx) => src.slice(0, idx).split("\n").length;
    const where = (idx) => `${rel}:${lineOf(idx)}`;
    const joined = (m, text = src) => /^\s*\./.test(text.slice(m.index + m[0].length)) || /\.\s*$/.test(text.slice(0, m.index + m[0].search(/['"]/)));
    // every text sent through __() : error messages, validation messages, SMS, OTP and chat texts (the language is chosen at run time)
    for (const m of src.matchAll(/__\(\s*self::(\w+)/g)) {
      const c = new RegExp("const\\s+" + m[1] + "\\s*=\\s*" + PSTR).exec(src);
      if (c) add(phpText(c[1], c[2]), `${where(m.index)} (chat reply, sent through __())`, false);
    }
    const sms = /Services\/Store\/(Otp|Refill)|MedicineRequestService|CustomerChatAgent/.test(rel);
    for (const m of src.matchAll(new RegExp(`__\\(\\s*${PSTR}`, "g"))) add(phpText(m[1], m[2]), `${where(m.index)} (${sms ? "SMS / OTP / chat text" : "message from the API"}, sent through __())`, false);
    for (const m of src.matchAll(new RegExp(`abort\\(\\s*\\d+\\s*,\\s*${PSTR}`, "g"))) add(phpText(m[1], m[2]), `${where(m.index)} (error message)`, joined(m));
    for (const m of src.matchAll(new RegExp(`'(?:message|error)'\\s*=>\\s*${PSTR}`, "g"))) add(phpText(m[1], m[2]), `${where(m.index)} (message)`, joined(m));
    for (const blockM of src.matchAll(/withMessages\(\[([\s\S]*?)\]\)/g))
      for (const m of blockM[1].matchAll(new RegExp(`=>\\s*${PSTR}`, "g"))) add(phpText(m[1], m[2]), `${where(blockM.index)} (validation error)`, joined(m, blockM[1]));
  }
  return found;
}

function apiRows(root) {
  let bn = {};
  if (exists(root, "api/lang/bn.json")) bn = JSON.parse(read(root, "api/lang/bn.json"));
  return [...apiStrings(root).entries()].map(([english, where]) => ({
    key: `api:${english}`,
    english,
    bangla: Object.prototype.hasOwnProperty.call(bn, english) ? bn[english] : null,
    where: [...new Set(where)],
    store: "api/lang/bn.json (the API does not read it yet)",
    importable: true,
  }));
}

function invoiceRows(root) {
  const rel = "api/app/Services/Store/OrderInvoice.php";
  if (!exists(root, rel)) return [];
  const src = read(root, rel);
  const found = new Map();
  for (const m of src.matchAll(/>([^<>]*[A-Za-z][^<>]*)</g)) {
    const s = cleanLiteral(m[1].replace(/\{\$([^}]+)\}/g, (_, e) => `{${lastId(e)}}`).replace(/<\?=.*?\?>/g, ""));
    if (s && !/[$']/.test(s)) found.set(s, [...(found.get(s) ?? []), `${rel}:${src.slice(0, m.index).split("\n").length} (online order PDF invoice, English only by decision)`]);
  }
  for (const m of src.matchAll(/'((?:Store pickup|[A-Z][A-Za-z &.()/-]{3,40}))'/g)) {
    const s = norm(m[1]);
    found.set(s, [...(found.get(s) ?? []), `${rel}:${src.slice(0, m.index).split("\n").length} (online order PDF invoice, English only by decision)`]);
  }
  return [...found.entries()].map(([english, where]) => ({ key: `invoice:${english}`, english, bangla: null, where, store: "none: the PDF invoice is English only", importable: false }));
}

// ---------------------------------------------------------------- the whole model
/** All rows, merged: translated ones carry Bangla, the rest are English only. */
export function collect(root, draftsDir) {
  const rows = [...adminDict(root), ...storefrontDict(root), ...receiptLabels(root), ...apiRows(root), ...invoiceRows(root)];
  const have = new Set(rows.map((r) => r.key));
  const adminSeen = new Set(rows.filter((r) => r.key.startsWith("admin:")).map((r) => r.english));
  for (const [english, where] of scanTsx(root, "admin/src", ["admin/src/lib/i18n.tsx"])) {
    if (adminSeen.has(english) || have.has(`admin:${english}`)) continue;
    rows.push({ key: `admin:${english}`, english, bangla: null, where: [...new Set(where)], store: "admin/src/lib/i18n.tsx (bn map); the screen must call t() to show it", importable: true });
    have.add(`admin:${english}`);
  }
  const storeEnglish = new Set(rows.filter((r) => r.key.startsWith("store.")).map((r) => r.english));
  for (const [english, where] of scanTsx(root, "storefront/src", ["storefront/src/lib/i18n.tsx"])) {
    if (storeEnglish.has(english)) continue;
    rows.push({ key: `storefront-literal:${english}`, english, bangla: null, where: [...new Set(where)], store: "none yet: this text is typed in the page, not in the dictionary (a developer must move it)", importable: false });
  }
  // things that look like text but are not: font file names, e-mail examples, a docblock word, type signatures
  for (let i = rows.length - 1; i >= 0; i--) if (/\.ttf$|^English text$|^[\w.-]+@[\w.-]+$|^\(.*: string/.test(rows[i].english)) rows.splice(i, 1);
  const drafts = loadDrafts(draftsDir ?? path.join(root, "tools/bangla/drafts"));
  for (const r of rows) {
    const d = r.bangla === null ? (drafts[r.key] ?? drafts[r.key.replace(/^admin:/, "")]) : undefined;
    r.draft = d && samePlaceholders(r.english, d) ? d : "";
    r.draftDropped = !!d && !r.draft; // a draft that broke a placeholder is not shown
    r.cats = categoriesOf(r.english, r.key.replace(/^[a-z-]+[.:]/, ""));
    r.where = r.where.length > 3 ? [...r.where.slice(0, 3), `+${r.where.length - 3} more`] : r.where;
  }
  return rows;
}

// ---------------------------------------------------------------- CSV
export function csvLine(cells) {
  return cells.map((c) => (/[",\r\n]/.test(String(c)) ? `"${String(c).replace(/"/g, '""')}"` : String(c))).join(",");
}

export function parseCsv(text) {
  text = text.replace(/^﻿/, "");
  const rows = [];
  let row = [];
  let cell = "";
  let inQ = false;
  for (let i = 0; i < text.length; i++) {
    const c = text[i];
    if (inQ) {
      if (c === '"') {
        if (text[i + 1] === '"') {
          cell += '"';
          i++;
        } else inQ = false;
      } else cell += c;
    } else if (c === '"') inQ = true;
    else if (c === ",") {
      row.push(cell);
      cell = "";
    } else if (c === "\n" || c === "\r") {
      if (c === "\r" && text[i + 1] === "\n") i++;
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
  return rows.filter((r) => !(r.length === 1 && r[0] === ""));
}

const order = (a, b) => (b.cats.length > 0) - (a.cats.length > 0) || a.key.localeCompare(b.key);

export function buildCsv(rows) {
  const line = (r, section) => csvLine([r.key, r.english, r.bangla ?? "", r.where.join(" | "), r.cats.length ? "yes" : "no", r.draft ?? "", r.cats.join(";"), section, r.store + (r.importable ? "" : " [cannot be imported]")]);
  const a = rows.filter((r) => r.bangla !== null).sort(order);
  const b = rows.filter((r) => r.bangla === null).sort(order);
  const out = [csvLine(HEADER)];
  out.push(csvLine([`# SECTION A: ${a.length} strings that already have Bangla. Rows marked "yes" (medicine, dosage, expiry, cash, VAT, refund, prescription, controlled) come first: check those first. Correct the Bangla column only. Never edit key or English.`]));
  for (const r of a) out.push(line(r, "A translated"));
  out.push(csvLine([`# SECTION B: ${b.length} strings that exist only in English. Type the Bangla in the Bangla column; leave it empty to skip. Rows marked "[cannot be imported]" need a developer first. The column "${DRAFT_COLUMN}" is a MACHINE GUESS that nobody has checked: it is never imported and never shown on a screen. If a draft is right, copy it into the Bangla column yourself; if not, write your own.`]));
  for (const r of b) out.push(line(r, "B English only"));
  return "﻿" + out.join("\r\n") + "\r\n";
}

// ---------------------------------------------------------------- import
/**
 * Checks every row of a corrected CSV against the sources. Returns { changes, rejects, unchanged, skipped }.
 * Nothing is written here.
 */
export function plan(root, csvText) {
  const table = parseCsv(csvText);
  const rejects = [];
  const changes = [];
  let unchanged = 0;
  let skipped = 0;
  if (!table.length) return { changes, rejects: [{ line: 1, key: "", reason: "the file is empty" }], unchanged, skipped };
  const head = table[0].map(norm);
  const col = Object.fromEntries(HEADER.slice(0, 3).map((h) => [h, head.indexOf(h)]));
  for (const [h, i] of Object.entries(col)) if (i < 0) return { changes, rejects: [{ line: 1, key: "", reason: `the header has no "${h}" column` }], unchanged, skipped };

  const model = new Map(collect(root).map((r) => [r.key, r]));
  const seen = new Map();
  table.slice(1).forEach((cells, idx) => {
    const line = idx + 2;
    const key = (cells[col.key] ?? "").trim();
    if (key.startsWith("#")) return;
    if (cells.every((c) => !String(c).trim())) return;
    const reject = (reason) => rejects.push({ line, key, reason });
    if (!key) return reject("missing key");
    if (seen.has(key)) return reject(`duplicate key (first seen on line ${seen.get(key)})`);
    seen.set(key, line);
    const src = model.get(key);
    if (!src) return reject("unknown key (not in the source files: export again)");
    const english = cells[col.English] ?? "";
    if (norm(english) !== norm(src.english)) return reject("the English column does not match the source any more (do not edit English; export again)");
    const bangla = (cells[col.Bangla] ?? "").trim();
    if (!bangla) {
      if (src.bangla !== null) return reject("the Bangla cell is empty but a translation exists (an empty cell would delete it)");
      skipped++;
      return;
    }
    if (!src.importable) return reject(`cannot be imported: ${src.store}`);
    if (/[\r\n\t]/.test(cells[col.Bangla].trim())) return reject("the Bangla text contains a line break or tab");
    if (!samePlaceholders(src.english, bangla)) return reject(`placeholders differ: English has [${placeholders(src.english).join(" ")}], Bangla has [${placeholders(bangla).join(" ")}]`);
    if (src.bangla === bangla) return void unchanged++;
    changes.push({ line, key, english: src.english, old: src.bangla, bangla, store: src.store });
  });
  return { changes, rejects, unchanged, skipped };
}

function writeFile(root, rel, text) {
  fs.writeFileSync(path.join(root, rel), text, "utf8");
}

/** Writes the planned changes into the translation files. Call only when plan() had no rejects. */
export function apply(root, changes) {
  const byFile = { admin: [], store: [], receipt: [], api: [] };
  for (const c of changes) {
    if (c.key.startsWith("admin:")) byFile.admin.push(c);
    else if (c.key.startsWith("store.")) byFile.store.push(c);
    else if (c.key.startsWith("receipt.")) byFile.receipt.push(c);
    else if (c.key.startsWith("api:")) byFile.api.push(c);
    else throw new Error(`no writer for ${c.key}`);
  }

  const nl = (text) => (text.includes("\r\n") ? "\r\n" : "\n");

  if (byFile.admin.length) {
    const rel = "admin/src/lib/i18n.tsx";
    const text = read(root, rel);
    const eol = nl(text);
    const lines = text.split(/\r?\n/);
    const b = block(lines, /^const bn: Record<string, string> = \{/);
    const have = new Map(entries(lines, b).map((x) => [x.key, x]));
    const adds = [];
    for (const c of byFile.admin) {
      const english = c.key.slice("admin:".length);
      const e = have.get(english);
      if (e) lines[e.i] = `${e.indent}${lines[e.i].trim().startsWith('"') || !/^[A-Za-z_$][\w$]*$/.test(english) ? q(english) : english}: ${q(c.bangla)},`;
      else adds.push(`  ${q(english)}: ${q(c.bangla)},`);
    }
    if (adds.length) lines.splice(b[1], 0, "  // added from the Bangla review (docs/bangla-review.csv)", ...adds);
    writeFile(root, rel, lines.join(eol));
  }

  if (byFile.store.length) {
    const rel = "storefront/src/lib/i18n.tsx";
    const text = read(root, rel);
    const eol = nl(text);
    const lines = text.split(/\r?\n/);
    const bb = block(lines, /^const bn: (?:Partial<)?Record<Key, string>>? = \{/);
    const have = new Map(entries(lines, bb).map((x) => [x.key, x]));
    const adds = [];
    for (const c of byFile.store) {
      const k = c.key.slice("store.".length);
      const e = have.get(k);
      if (e) lines[e.i] = `${e.indent}${q(k)}: ${q(c.bangla)},`;
      else adds.push(`  ${q(k)}: ${q(c.bangla)},`);
    }
    if (adds.length) lines.splice(bb[1], 0, ...adds);
    writeFile(root, rel, lines.join(eol));
  }

  if (byFile.receipt.length) {
    const rel = "admin/src/lib/receipt.ts";
    const text = read(root, rel);
    const eol = nl(text);
    const lines = text.split(/\r?\n/);
    const s = lines.findIndex((l) => /^const LABELS = \{/.test(l));
    const bnS = lines.findIndex((l, i) => i > s && /^\s{2}bn: \{/.test(l));
    const end = lines.findIndex((l, i) => i > bnS && /^\s{2}\},?\s*$/.test(l));
    for (const c of byFile.receipt) {
      const k = c.key.slice("receipt.".length);
      const [grp, sub] = k.includes(".") ? k.split(".") : [null, k];
      let done = false;
      for (let i = bnS + 1; i < end && !done; i++) {
        if (!grp) {
          const m = new RegExp(`^(\\s+)${sub}:\\s*"((?:[^"\\\\]|\\\\.)*)",?\\s*$`).exec(lines[i]);
          if (m) {
            lines[i] = `${m[1]}${sub}: ${q(c.bangla)},`;
            done = true;
          }
        } else if (new RegExp(`^\\s+${grp}:\\s*\\{`).test(lines[i])) {
          const re = new RegExp(`(\\b${sub}:\\s*)"((?:[^"\\\\]|\\\\.)*)"`);
          if (re.test(lines[i])) {
            lines[i] = lines[i].replace(re, (_, p) => `${p}${q(c.bangla)}`);
            done = true;
          }
        }
      }
      if (!done) throw new Error(`receipt key ${k} was not found in LABELS.bn`);
    }
    writeFile(root, rel, lines.join(eol));
  }

  if (byFile.api.length) {
    const rel = "api/lang/bn.json";
    fs.mkdirSync(path.join(root, "api/lang"), { recursive: true });
    const cur = exists(root, rel) ? JSON.parse(read(root, rel)) : {};
    for (const c of byFile.api) cur[c.key.slice("api:".length)] = c.bangla;
    const sorted = Object.fromEntries(Object.entries(cur).sort(([a], [b]) => a.localeCompare(b)));
    writeFile(root, rel, JSON.stringify(sorted, null, 4) + "\n");
  }
}
