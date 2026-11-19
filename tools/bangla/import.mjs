// node tools/bangla/import.mjs <corrected.csv> [--apply] [--root <repo>]
// Default is a PREVIEW: nothing is written. --apply writes, and only when no row was rejected (all or nothing).
import fs from "node:fs";
import path from "node:path";
import { fileURLToPath } from "node:url";
import { apply, plan } from "./lib.mjs";

const args = process.argv.slice(2);
const opt = (n, d) => (args.includes(n) ? args[args.indexOf(n) + 1] : d);
const here = path.dirname(fileURLToPath(import.meta.url));
const root = path.resolve(opt("--root", path.join(here, "..", "..")));
const file = args.find((a, i) => !a.startsWith("--") && args[i - 1] !== "--root");
if (!file) {
  console.error("Usage: node tools/bangla/import.mjs <corrected.csv> [--apply] [--root <repo>]");
  process.exit(2);
}

const { changes, rejects, unchanged, skipped } = plan(root, fs.readFileSync(path.resolve(file), "utf8"));
const short = (s, n = 70) => (s.length > n ? s.slice(0, n - 1) + "…" : s);

console.log(`${args.includes("--apply") ? "APPLY" : "PREVIEW (nothing is written)"}: ${file}`);
for (const c of changes) console.log(`  ${c.old === null ? "NEW   " : "CHANGE"} line ${c.line}  ${c.key}\n         English: ${short(c.english)}\n         ${c.old === null ? "" : `was:     ${short(c.old)}\n         `}now:     ${short(c.bangla)}`);
for (const r of rejects) console.log(`  REJECT line ${r.line}  ${r.key ? short(r.key) : "(no key)"}: ${r.reason}`);
console.log(`\n${changes.length} to write (${changes.filter((c) => c.old === null).length} new, ${changes.filter((c) => c.old !== null).length} changed), ${unchanged} unchanged, ${skipped} left empty, ${rejects.length} rejected.`);

if (rejects.length) {
  console.log("Nothing can be applied while rows are rejected. Fix them in the CSV and run again.");
  process.exit(1);
}
if (!args.includes("--apply")) {
  console.log("This was a preview. Add --apply to write the changes.");
  process.exit(0);
}
apply(root, changes);
console.log(`Written. Review with git diff, then run the admin / storefront type checks and tests.`);
