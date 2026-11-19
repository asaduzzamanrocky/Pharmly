// node --test tools/bangla
import test from "node:test";
import assert from "node:assert/strict";
import fs from "node:fs";
import os from "node:os";
import path from "node:path";
import { apply, buildCsv, collect, parseCsv, placeholders, plan, samePlaceholders, HEADER } from "./lib.mjs";

const ADMIN = `const bn: Record<string, string> = {
  Home: "হোম",
  "Sign Out": "সাইন আউট",
  "Paid {amount}": "পরিশোধ {amount}",
};
`;
const STORE = `const en = {
  "nav.home": "Home",
  "cart.items": "You have {count} items",
  "p.new": "Brand new",
} as const;

export type Key = keyof typeof en;

const bn: Record<Key, string> = {
  "nav.home": "হোম",
  "cart.items": "আপনার {count} টি পণ্য আছে",
  "p.new": "নতুন",
};
`;
const RECEIPT = `const LABELS = {
  en: {
    title: "RECEIPT",
    unit: { unit: "pc", strip: "strip" } as Record<SaleUnitKey, string>,
  },
  bn: {
    title: "রসিদ",
    unit: { unit: "পিস", strip: "স্ট্রিপ" } as Record<SaleUnitKey, string>,
  },
} as const;
`;
const POS = `export const METHOD_LABEL: Record<SaleMethod, string> = { cash: "Cash" };\n`;
const PHP = `<?php
abort(403, 'Only a Manager can refund this sale.');
throw ValidationException::withMessages(['task' => "Could not carry this out: $message"]);
`;
const OTP = `<?php $this->messages->send($phone, __('Your PharmaFlow verification code is :code. It expires in :minutes minutes. Do not share it.', ['code' => $code, 'minutes' => 5]));`;
const TSX = `export default function P(){ return <div><button title="Refund this sale">Save prescription</button></div>; }\n`;

function makeRepo() {
  const root = fs.mkdtempSync(path.join(os.tmpdir(), "bangla-"));
  const put = (rel, text) => {
    fs.mkdirSync(path.dirname(path.join(root, rel)), { recursive: true });
    fs.writeFileSync(path.join(root, rel), text, "utf8");
  };
  put("admin/src/lib/i18n.tsx", ADMIN);
  put("admin/src/lib/pos.ts", POS);
  put("admin/src/lib/receipt.ts", RECEIPT);
  put("admin/src/app/page.tsx", TSX);
  put("storefront/src/lib/i18n.tsx", STORE);
  put("api/app/Http/X.php", PHP);
  put("api/app/Services/Store/OtpService.php", OTP);
  return root;
}
const snapshot = (root) => {
  const out = {};
  const walk = (d) => {
    for (const e of fs.readdirSync(d, { withFileTypes: true })) {
      const p = path.join(d, e.name);
      if (e.isDirectory()) walk(p);
      else out[path.relative(root, p)] = fs.readFileSync(p, "utf8");
    }
  };
  walk(root);
  return out;
};
const csv = (rows) => "﻿" + [HEADER.join(","), ...rows.map((r) => r.map((c) => (/[",\n]/.test(c) ? `"${c.replace(/"/g, '""')}"` : c)).join(","))].join("\r\n") + "\r\n";

test("export: has the required columns, flags medical/financial terms, lists English-only strings in section B", () => {
  const root = makeRepo();
  const rows = collect(root);
  const text = buildCsv(rows);
  const table = parseCsv(text);
  assert.deepEqual(table[0].slice(0, 5), ["key", "English", "Bangla", "where it appears", "medical/financial term"]);
  const by = Object.fromEntries(table.filter((r) => !r[0].startsWith("#")).slice(1).map((r) => [r[0], r]));
  assert.equal(by["admin:Home"][2], "হোম");
  assert.equal(by["admin:Home"][4], "no");
  assert.equal(by["admin:Paid {amount}"][4], "yes"); // cash
  assert.equal(by["receipt.unit.strip"][2], "স্ট্রিপ");
  assert.equal(by["store.p.new"][1], "Brand new");
  assert.equal(by["admin:Save prescription"][2], ""); // English only
  assert.match(by["admin:Save prescription"][6], /prescription/);
  assert.equal(by["admin:Refund this sale"][4], "yes");
  assert.equal(by["api:Only a Manager can refund this sale."][4], "yes");
  const sms = by["api:Your PharmaFlow verification code is :code. It expires in :minutes minutes. Do not share it."];
  assert.ok(sms);
  assert.match(sms[3], /SMS \/ OTP \/ chat text/);
  const a = text.indexOf("# SECTION A");
  const b = text.indexOf("# SECTION B");
  assert.ok(a > 0 && b > a);
  assert.ok(text.indexOf("admin:Save prescription") > b, "English-only rows are in section B");
  assert.ok(text.indexOf("admin:Home,") < b, "translated rows are in section A");
});

test("placeholders: :name, {count} and %s are found and compared as a set", () => {
  assert.deepEqual(placeholders("Hi :name, {count} left, %s and %1$d. Time: 5"), ["%1$d", "%s", ":name", "{count}"]);
  assert.ok(samePlaceholders("{a} and :b", ":b এবং {a}"));
  assert.ok(!samePlaceholders("{count} items", "পণ্য"));
  assert.ok(!samePlaceholders("{count} items", "{total} পণ্য"));
});

test("preview changes nothing: plan() writes no file, and the import script without --apply leaves every file as it was", async () => {
  const root = makeRepo();
  const before = snapshot(root);
  const file = path.join(root, "fixed.csv");
  fs.writeFileSync(file, csv([["admin:Home", "Home", "হোম পেজ", "", "", "", "", ""], ["admin:Save prescription", "Save prescription", "প্রেসক্রিপশন সংরক্ষণ", "", "", "", "", ""]]));
  const before2 = { ...before, "fixed.csv": fs.readFileSync(file, "utf8") };
  const p = plan(root, fs.readFileSync(file, "utf8"));
  assert.equal(p.rejects.length, 0);
  assert.equal(p.changes.length, 2);
  assert.deepEqual(snapshot(root), before2);

  const { spawnSync } = await import("node:child_process");
  const run = spawnSync(process.execPath, [path.join(import.meta.dirname, "import.mjs"), file, "--root", root], { encoding: "utf8" });
  assert.equal(run.status, 0, run.stderr);
  assert.match(run.stdout, /PREVIEW/);
  assert.match(run.stdout, /This was a preview/);
  assert.deepEqual(snapshot(root), before2);
});

test("apply writes the new Bangla into the right files and keeps everything else, placeholders included", () => {
  const root = makeRepo();
  const p = plan(
    root,
    csv([
      ["admin:Home", "Home", "হোম পেজ", "", "", "", "", ""],
      ["admin:Save prescription", "Save prescription", "প্রেসক্রিপশন সংরক্ষণ", "", "", "", "", ""],
      ["admin:Paid {amount}", "Paid {amount}", "{amount} পরিশোধ হয়েছে", "", "", "", "", ""],
      ["store.cart.items", "You have {count} items", "{count} টি পণ্য", "", "", "", "", ""],
      ["receipt.title", "RECEIPT", "ক্যাশ মেমো", "", "", "", "", ""],
      ["receipt.unit.strip", "strip", "পাতা", "", "", "", "", ""],
      ["api:Only a Manager can refund this sale.", "Only a Manager can refund this sale.", "শুধু ম্যানেজার ফেরত দিতে পারেন।", "", "", "", "", ""],
    ]),
  );
  assert.deepEqual(p.rejects, []);
  assert.equal(p.changes.length, 7);
  apply(root, p.changes);
  const admin = fs.readFileSync(path.join(root, "admin/src/lib/i18n.tsx"), "utf8");
  assert.match(admin, /Home: "হোম পেজ",/);
  assert.match(admin, /"Sign Out": "সাইন আউট",/); // untouched
  assert.match(admin, /"Save prescription": "প্রেসক্রিপশন সংরক্ষণ",/);
  assert.match(admin, /"Paid \{amount\}": "\{amount\} পরিশোধ হয়েছে",/);
  const store = fs.readFileSync(path.join(root, "storefront/src/lib/i18n.tsx"), "utf8");
  assert.match(store, /"cart.items": "\{count\} টি পণ্য",/);
  assert.match(store, /"p.new": "নতুন",/);
  const receipt = fs.readFileSync(path.join(root, "admin/src/lib/receipt.ts"), "utf8");
  assert.match(receipt, /title: "ক্যাশ মেমো",/);
  assert.match(receipt, /unit: \{ unit: "পিস", strip: "পাতা" \}/);
  assert.equal(JSON.parse(fs.readFileSync(path.join(root, "api/lang/bn.json"), "utf8"))["Only a Manager can refund this sale."], "শুধু ম্যানেজার ফেরত দিতে পারেন।");
  // reading it again gives exactly what was written
  const again = collect(root);
  assert.equal(again.find((r) => r.key === "admin:Home").bangla, "হোম পেজ");
  assert.equal(again.find((r) => r.key === "receipt.unit.strip").bangla, "পাতা");
});

test("an unknown key is rejected", () => {
  const root = makeRepo();
  const p = plan(root, csv([["admin:Nothing like this", "Nothing like this", "কিছু", "", "", "", "", ""], ["store.no.such", "x", "y", "", "", "", "", ""]]));
  assert.equal(p.changes.length, 0);
  assert.equal(p.rejects.length, 2);
  assert.match(p.rejects[0].reason, /unknown key/);
});

test("a missing key is rejected", () => {
  const root = makeRepo();
  const p = plan(root, csv([["", "Home", "হোম পেজ", "", "", "", "", ""]]));
  assert.equal(p.changes.length, 0);
  assert.match(p.rejects[0].reason, /missing key/);
});

test("a broken or missing placeholder is rejected (:name, {count}, %s)", () => {
  const root = makeRepo();
  const rows = [
    ["store.cart.items", "You have {count} items", "আপনার পণ্য আছে", "", "", "", "", ""], // lost {count}
    ["store.cart.items", "You have {count} items", "আপনার {total} পণ্য", "", "", "", "", ""], // renamed
    ["admin:Paid {amount}", "Paid {amount}", "{amount} {amount} পরিশোধ", "", "", "", "", ""], // doubled
  ];
  for (const r of rows) {
    const p = plan(root, csv([r]));
    assert.equal(p.changes.length, 0, r[2]);
    assert.match(p.rejects[0].reason, /placeholders differ/, r[2]);
  }
  // :name and %s style in an API text
  const root2 = makeRepo();
  fs.appendFileSync(path.join(root2, "api/app/Http/X.php"), "abort(422, 'Hello :name, you have %s items left.');\n");
  const bad = plan(root2, csv([["api:Hello :name, you have %s items left.", "Hello :name, you have %s items left.", "হ্যালো, আপনার %s আছে", "", "", "", "", ""]]));
  assert.match(bad.rejects[0].reason, /placeholders differ/);
  const good = plan(root2, csv([["api:Hello :name, you have %s items left.", "Hello :name, you have %s items left.", "হ্যালো :name, %s টি বাকি।", "", "", "", "", ""]]));
  assert.deepEqual(good.rejects, []);
  assert.equal(good.changes.length, 1);
});

test("English edited in the CSV, a duplicate key, an empty cell over an existing translation, and a non-importable row are rejected; an empty new cell is skipped", () => {
  const root = makeRepo();
  const p = plan(
    root,
    csv([
      ["admin:Home", "Homepage", "হোম", "", "", "", "", ""], // English edited
      ["admin:Sign Out", "Sign Out", "", "", "", "", "", ""], // would delete
      ["admin:Save prescription", "Save prescription", "", "", "", "", "", ""], // nothing typed: skipped, fine
      ["admin:Refund this sale", "Refund this sale", "ফেরত", "", "", "", "", ""],
      ["admin:Refund this sale", "Refund this sale", "ফেরত দিন", "", "", "", "", ""], // duplicate
    ]),
  );
  assert.equal(p.changes.length, 1);
  assert.equal(p.skipped, 1);
  assert.equal(p.rejects.length, 3);
  assert.match(p.rejects[0].reason, /English column/);
  assert.match(p.rejects[1].reason, /would delete/);
  assert.match(p.rejects[2].reason, /duplicate/);
});

test("one rejected row stops everything: the import script exits 1 and writes nothing even with --apply", async () => {
  const root = makeRepo();
  const before = snapshot(root);
  const file = path.join(root, "mixed.csv");
  fs.writeFileSync(file, csv([["admin:Home", "Home", "হোম পেজ", "", "", "", "", ""], ["admin:Nope", "Nope", "না", "", "", "", "", ""]]));
  before["mixed.csv"] = fs.readFileSync(file, "utf8");
  const { spawnSync } = await import("node:child_process");
  const run = spawnSync(process.execPath, [path.join(import.meta.dirname, "import.mjs"), file, "--apply", "--root", root], { encoding: "utf8" });
  assert.equal(run.status, 1);
  assert.match(run.stdout, /REJECT/);
  assert.deepEqual(snapshot(root), before);
});

test("the CSV round trip: an untouched export imports as no changes", () => {
  const root = makeRepo();
  const text = buildCsv(collect(root));
  const p = plan(root, text);
  assert.deepEqual(p.rejects, []);
  assert.equal(p.changes.length, 0);
  assert.ok(p.unchanged > 5);
});

test("machine drafts: shown in their own column, never imported, and a draft that breaks a placeholder is dropped", async () => {
  const root = makeRepo();
  fs.mkdirSync(path.join(root, "tools/bangla/drafts"), { recursive: true });
  fs.writeFileSync(
    path.join(root, "tools/bangla/drafts/d.json"),
    JSON.stringify({ "Save prescription": "প্রেসক্রিপশন সংরক্ষণ (draft)", "Paid {amount}": "পরিশোধ", "Refund this sale": "বিক্রয় ফেরত", "Home": "should not appear: already translated" }),
  );
  const rows = collect(root);
  const by = Object.fromEntries(rows.map((r) => [r.key, r]));
  assert.equal(by["admin:Save prescription"].draft, "প্রেসক্রিপশন সংরক্ষণ (draft)");
  assert.equal(by["admin:Refund this sale"].draft, "বিক্রয় ফেরত");
  assert.equal(by["admin:Home"].draft, "", "a string that already has reviewed Bangla gets no draft");
  assert.equal(by["admin:Paid {amount}"].bangla, "পরিশোধ {amount}");

  const table = parseCsv(buildCsv(rows));
  assert.equal(table[0][5], "Bangla draft (machine, unreviewed)");
  const row = table.find((r) => r[0] === "admin:Save prescription");
  assert.equal(row[2], "", "the Bangla column stays empty");
  assert.equal(row[5], "প্রেসক্রিপশন সংরক্ষণ (draft)");
  assert.match(table.find((r) => r[0].startsWith("# SECTION B"))[0], /MACHINE GUESS/);

  // the import reads the Bangla column only: a CSV with drafts and no Bangla changes nothing, also with --apply
  const before = snapshot(root);
  const file = path.join(root, "export.csv");
  fs.writeFileSync(file, buildCsv(rows));
  before["export.csv"] = fs.readFileSync(file, "utf8");
  const p = plan(root, fs.readFileSync(file, "utf8"));
  assert.deepEqual(p.rejects, []);
  assert.equal(p.changes.length, 0);
  const { spawnSync } = await import("node:child_process");
  const run = spawnSync(process.execPath, [path.join(import.meta.dirname, "import.mjs"), file, "--apply", "--root", root], { encoding: "utf8" });
  assert.equal(run.status, 0, run.stderr);
  assert.deepEqual(snapshot(root), before);

  // a draft that lost a placeholder is dropped, not shown
  fs.writeFileSync(path.join(root, "tools/bangla/drafts/d.json"), JSON.stringify({ "Paid {amount}": "x", "Save prescription": "ok" }));
  const again = Object.fromEntries(collect(root).map((r) => [r.key, r]));
  assert.equal(again["admin:Save prescription"].draft, "ok");
});

test("every machine draft that ships keeps the placeholders of its English text", () => {
  const root = path.resolve(import.meta.dirname, "..", "..");
  const rows = collect(root);
  assert.equal(rows.filter((r) => r.draftDropped).length, 0, "a shipped draft lost a placeholder");
  assert.ok(rows.filter((r) => r.bangla === null && r.draft).length > 100);
});
