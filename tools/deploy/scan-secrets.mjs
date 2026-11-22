// node tools/deploy/scan-secrets.mjs [--built]
// Looks for secrets where they must never be: in the git repository and in the built frontend files.
//  1. no .env file is tracked (only templates named .env.example or .env.<name>.example),
//  2. no tracked file contains a private key, a cloud / payment key pattern, or a long literal password / secret assignment,
//  3. none of the secret VALUES of api/.env (if it exists) appears in any tracked file or in the built admin / storefront output.
// It never prints a secret: only the file, the line and what kind of thing was found. Exit code 1 = findings.
import { execFileSync } from "node:child_process";
import fs from "node:fs";
import path from "node:path";
import { fileURLToPath } from "node:url";

const root = process.env.SCAN_ROOT ? path.resolve(process.env.SCAN_ROOT) : path.resolve(path.dirname(fileURLToPath(import.meta.url)), "..", "..");
const args = process.argv.slice(2);
const checkBuilt = args.includes("--built") || true;

const PATTERNS = [
  ["private key", /-----BEGIN (?:RSA |EC |OPENSSH |DSA |ENCRYPTED )?PRIVATE KEY-----/],
  ["AWS access key id", /\bAKIA[0-9A-Z]{16}\b/],
  ["API secret key (sk-...)", /\bsk-[A-Za-z0-9_-]{24,}\b/],
  ["GitHub token", /\bgh[pousr]_[A-Za-z0-9]{36,}\b/],
  ["Slack token", /\bxox[abprs]-[A-Za-z0-9-]{10,}\b/],
  ["Laravel APP_KEY value", /base64:[A-Za-z0-9+/]{43}=/],
  ["Google API key", /\bAIza[0-9A-Za-z_-]{35}\b/],
];
// name = 'long literal'  (password / secret / token / api key), skipping obvious placeholders, env lookups and the demo logins used by tests
const ASSIGN = /\b(?:password|passwd|secret|api[_-]?key|token|private[_-]?key)\b["']?\s*[:=]\s*["']([^"'\s$<{}\\]{14,})["']/i;
const OK_VALUE = /^(?:password123|secret-pass-1|test-only|your[-_]|change|example|placeholder|xxxx|\*{4}|Bearer|process\.env)/i;
const SKIP_PATH = /(^|\/)(node_modules|vendor|\.next|\.next-e2e|test-results|playwright-report|storage|docs\/bangla-review\.csv|composer\.lock|package-lock\.json)(\/|$)|\.(png|jpe?g|gif|ico|woff2?|ttf|pdf|zip|lock)$/i;
const TEST_PATH = /(^|\/)(tests|e2e|database\/seeders|database\/factories)(\/|$)|\.test\.|\.spec\./;

const findings = [];
const add = (file, line, what) => findings.push({ file, line, what });

const tracked = execFileSync("git", ["ls-files"], { cwd: root, encoding: "utf8" }).split("\n").filter(Boolean);

for (const f of tracked) {
  if (/(^|\/)\.env(\..*)?$/.test(f) && !/\.env(\.[A-Za-z0-9_-]+)?\.example$/.test(f)) add(f, 0, "an .env file is tracked by git");
}

// values of api/.env that are secrets
const needles = [];
const envFile = path.join(root, "api", ".env");
if (fs.existsSync(envFile)) {
  for (const line of fs.readFileSync(envFile, "utf8").split(/\r?\n/)) {
    const m = /^([A-Z0-9_]*(?:KEY|SECRET|PASSWORD|TOKEN|SALT)[A-Z0-9_]*)=(.*)$/.exec(line.trim());
    if (!m) continue;
    const v = m[2].trim().replace(/^["']|["']$/g, "");
    if (v.length >= 12 && !/^(null|true|false)$/i.test(v) && !/^\$\{/.test(v)) needles.push({ name: m[1], value: v });
  }
}

function scanText(rel, text, isTest) {
  const lines = text.split(/\r?\n/);
  lines.forEach((l, i) => {
    if (l.length > 4000) return; // minified bundles are searched for needles only
    for (const [what, re] of PATTERNS) if (re.test(l) && !(isTest && what === "Laravel APP_KEY value")) add(rel, i + 1, what);
    const m = ASSIGN.exec(l);
    if (m && !isTest && !OK_VALUE.test(m[1])) add(rel, i + 1, "a long literal that looks like a password / secret / token");
  });
  for (const n of needles) if (text.includes(n.value)) add(rel, 0, `the VALUE of ${n.name} from api/.env`);
}

for (const f of tracked) {
  if (SKIP_PATH.test(f)) continue;
  const full = path.join(root, f);
  let st;
  try {
    st = fs.statSync(full);
  } catch {
    continue;
  }
  if (!st.isFile() || st.size > 2_000_000) continue;
  scanText(f, fs.readFileSync(full, "utf8"), TEST_PATH.test(f));
}

// built frontend output: client bundles must contain no secret at all, the server output no api/.env value
const built = [];
if (checkBuilt) {
  for (const app of ["admin", "storefront"]) {
    for (const dir of [`${app}/.next/static`, `${app}/.next/server`]) {
      const full = path.join(root, dir);
      if (fs.existsSync(full)) built.push({ dir, full, client: dir.endsWith("static") });
    }
  }
}
function walk(dir, fn) {
  for (const e of fs.readdirSync(dir, { withFileTypes: true })) {
    const p = path.join(dir, e.name);
    if (e.isDirectory()) walk(p, fn);
    else fn(p);
  }
}
let builtFiles = 0;
for (const b of built) {
  walk(b.full, (p) => {
    if (!/\.(js|mjs|json|html|txt|css|map|rsc)$/i.test(p)) return;
    const st = fs.statSync(p);
    if (st.size > 20_000_000) return;
    builtFiles++;
    const text = fs.readFileSync(p, "utf8");
    const rel = path.relative(root, p).split(path.sep).join("/");
    for (const [what, re] of PATTERNS) if (re.test(text)) add(rel, 0, `${what} in a built file`);
    for (const n of needles) if (text.includes(n.value)) add(rel, 0, `the VALUE of ${n.name} from api/.env in a built file`);
  });
}

console.log(`Scanned ${tracked.length} tracked files, ${builtFiles} built files (${built.length ? "admin / storefront .next output" : "no built output found: run npm run build first to include it"}), ${needles.length} secret values from api/.env used as needles.`);
if (!findings.length) {
  console.log("PASS: no secrets found in the repository or in the built frontend files.");
  process.exit(0);
}
for (const f of findings) console.log(`FAIL  ${f.file}${f.line ? ":" + f.line : ""}  ${f.what}`);
console.log(`\n${findings.length} finding(s). Remove the secret, rotate it (treat it as leaked), and run this again.`);
process.exit(1);
