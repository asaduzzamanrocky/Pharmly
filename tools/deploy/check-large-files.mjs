// node tools/deploy/check-large-files.mjs [--all]
// Fails (exit 1) when a file about to be committed is larger than 1 MB and is not on the allowlist below. By default it checks the files STAGED for the
// next commit (used by the pre-commit hook in .githooks/); with --all it checks every tracked file (use it in CI). Reason: big, generated or licensed
// files (stock photos, fonts, template zips, builds, backups) must never get into the repository history: history is never rewritten here.
import { execFileSync } from "node:child_process";
import fs from "node:fs";
import path from "node:path";
import { fileURLToPath } from "node:url";

const LIMIT = 1024 * 1024;
const root = path.resolve(path.dirname(fileURLToPath(import.meta.url)), "..", "..");

// Paths (or prefixes ending in "/") that may exceed 1 MB. Keep this list short and give a reason for every line.
const ALLOW = [
  // (nothing yet: every tracked file is below 1 MB)
];

const git = (...args) => execFileSync("git", args, { cwd: root, encoding: "utf8", maxBuffer: 64 * 1024 * 1024 });
const all = process.argv.includes("--all");
const files = (all ? git("ls-files") : git("diff", "--cached", "--name-only", "--diff-filter=ACMR")).split("\n").filter(Boolean);

const allowed = (f) => ALLOW.some((a) => (a.endsWith("/") ? f.startsWith(a) : f === a));
const tooBig = [];
for (const f of files) {
  const abs = path.join(root, f);
  if (!fs.existsSync(abs) || !fs.statSync(abs).isFile()) continue;
  const size = fs.statSync(abs).size;
  if (size > LIMIT && !allowed(f)) tooBig.push({ f, size });
}

if (tooBig.length) {
  console.error("These files are larger than 1 MB and are not on the allowlist (tools/deploy/check-large-files.mjs):");
  for (const { f, size } of tooBig) console.error(`  ${(size / 1048576).toFixed(1)} MB  ${f}`);
  console.error("Do not commit them: big, generated or licensed files (photos, fonts, zips, builds, dumps) stay out of git. If one really belongs in the repository, add it to ALLOW with a reason.");
  process.exit(1);
}
console.log(`OK: ${files.length} file(s) checked, none over 1 MB outside the allowlist.`);
