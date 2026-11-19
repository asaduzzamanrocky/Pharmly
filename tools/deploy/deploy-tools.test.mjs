// node --test tools/deploy/deploy-tools.test.mjs
import test from "node:test";
import assert from "node:assert/strict";
import { execFileSync, spawn, spawnSync } from "node:child_process";
import fs from "node:fs";
import os from "node:os";
import path from "node:path";
import http from "node:http";

const scan = path.join(import.meta.dirname, "scan-secrets.mjs");
const bench = path.join(import.meta.dirname, "..", "perf", "search-bench.mjs");

function repo(files) {
  const root = fs.mkdtempSync(path.join(os.tmpdir(), "scan-"));
  const git = (...a) => execFileSync("git", a, { cwd: root, stdio: "pipe" });
  git("init", "-q");
  for (const [f, text] of Object.entries(files)) {
    fs.mkdirSync(path.dirname(path.join(root, f)), { recursive: true });
    fs.writeFileSync(path.join(root, f), text);
  }
  git("add", "-A");
  return root;
}
const run = (root) => spawnSync(process.execPath, [scan], { env: { ...process.env, SCAN_ROOT: root }, encoding: "utf8" });

test("a clean repository passes", () => {
  const r = run(repo({ "api/.env.example": "APP_KEY=\nDB_PASSWORD=\n", "src/a.ts": 'const password = process.env.PASSWORD;\n' }));
  assert.equal(r.status, 0, r.stdout);
  assert.match(r.stdout, /PASS/);
});

test("a tracked .env, a private key and a long literal password are found, and the secret itself is never printed", () => {
  const secret = "Zq8-very-secret-value-12345";
  const r = run(repo({ "api/.env": "DB_PASSWORD=x\n", "keys/a.txt": "-----BEGIN " + "PRIVATE KEY-----\nabc\n", "src/b.ts": `const password = "${secret}";\n` }));
  assert.equal(r.status, 1);
  assert.match(r.stdout, /an \.env file is tracked/);
  assert.match(r.stdout, /private key/);
  assert.match(r.stdout, /long literal/);
  assert.ok(!r.stdout.includes(secret), "the scanner must not print the secret");
});

test("a value from api/.env found in a built frontend file is reported by name, not by value", () => {
  const value = "Pq7-a-secret-database-pass-998";
  const root = repo({ "README.md": "hi\n" });
  fs.mkdirSync(path.join(root, "api"), { recursive: true });
  fs.writeFileSync(path.join(root, "api/.env"), `DB_PASSWORD=${value}\n`); // not added to git: only a local file
  fs.mkdirSync(path.join(root, "admin/.next/static/chunks"), { recursive: true });
  fs.writeFileSync(path.join(root, "admin/.next/static/chunks/app.js"), `console.log("${value}")`);
  const r = run(root);
  assert.equal(r.status, 1);
  assert.match(r.stdout, /VALUE of DB_PASSWORD from api\/\.env in a built file/);
  assert.ok(!r.stdout.includes(value));
});

test("the search benchmark measures a server, passes inside the target and fails outside it", async () => {
  const server = http.createServer((req, res) => {
    const slow = req.url.includes("search=slow");
    setTimeout(() => {
      res.setHeader("content-type", "application/json");
      res.end(JSON.stringify({ data: [] }));
    }, slow ? 60 : 1);
  });
  await new Promise((r) => server.listen(0, r));
  const url = `http://127.0.0.1:${server.address().port}`;
  // the benchmark runs as a separate process, asynchronously, so this process can keep serving
  const exec = (extra) => new Promise((resolve) => {
    const c = spawn(process.execPath, [bench, "--store", url, "--n", "20", "--warmup", "2", ...extra]);
    let out = "";
    c.stdout.on("data", (d) => (out += d));
    c.on("close", (code) => resolve({ code, out }));
  });
  const fast = await exec(["--terms", "napa,para", "--target", "300"]);
  assert.equal(fast.code, 0, fast.out);
  assert.match(fast.out, /PASS/);
  const slow = await exec(["--terms", "slow", "--target", "20"]);
  assert.equal(slow.code, 1, slow.out);
  assert.match(slow.out, /FAIL/);
  server.close();
});
