// node tools/bangla/export.mjs [--root <repo>] [--out docs/bangla-review.csv]
import fs from "node:fs";
import path from "node:path";
import { fileURLToPath } from "node:url";
import { buildCsv, collect } from "./lib.mjs";

const args = process.argv.slice(2);
const opt = (n, d) => (args.includes(n) ? args[args.indexOf(n) + 1] : d);
const here = path.dirname(fileURLToPath(import.meta.url));
const root = path.resolve(opt("--root", path.join(here, "..", "..")));
const out = path.resolve(root, opt("--out", "docs/bangla-review.csv"));

const rows = collect(root);
fs.mkdirSync(path.dirname(out), { recursive: true });
fs.writeFileSync(out, buildCsv(rows), "utf8");

const a = rows.filter((r) => r.bangla !== null);
const b = rows.filter((r) => r.bangla === null);
const yes = (list) => list.filter((r) => r.cats.length).length;
console.log(`Wrote ${path.relative(root, out)}`);
console.log(`Section A (has Bangla): ${a.length} strings, ${yes(a)} medical/financial`);
console.log(`Section B (English only): ${b.length} strings, ${yes(b)} medical/financial`);
console.log(`Machine drafts: ${b.filter((r) => r.draft).length} shown, ${b.filter((r) => !r.draft).length} English-only rows without a draft, ${b.filter((r) => r.draftDropped).length} drafts dropped (placeholder mismatch)`);
const by = {};
for (const r of rows) {
  const k = r.key.replace(/^([a-z-]+)[.:].*$/s, "$1");
  by[k] = (by[k] ?? 0) + 1;
}
console.log("By source:", by);
