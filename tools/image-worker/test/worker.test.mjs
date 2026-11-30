// node --test: everything runs against a local fake HTTP server; the only DNS answers are the fake ones below. No real internet.
import test from "node:test";
import assert from "node:assert/strict";
import fs from "node:fs";
import http from "node:http";
import os from "node:os";
import path from "node:path";
import { fileURLToPath } from "node:url";
import sharp from "sharp";
import { readSheet } from "read-excel-file/node";
import { unzipSync } from "fflate";
import { loadConfig } from "../lib/config.mjs";
import { parseAllowedHosts, checkAddress } from "../lib/hosts.mjs";
import { createFetcher, isBlockedAddress } from "../lib/net.mjs";
import { isAllowedByRobots, parseRobots } from "../lib/robots.mjs";
import { runInbox, runSheet } from "../lib/run.mjs";
import { parseCsv, validate } from "../lib/sheet.mjs";
import { createWebServer } from "../lib/web.mjs";

const here = path.dirname(fileURLToPath(import.meta.url));
const FIXTURE = path.resolve(here, "..", "..", "..", "api", "tests", "Fixtures", "images", "image-worker-sample.zip");

/** A picture with a block pattern: another seed is another picture. */
async function picture(seed, width = 1600, height = 1200, format = "jpeg") {
  let s = seed * 2654435761;
  const next = () => (s = (Math.imul(s, 1103515245) + 12345) >>> 0);
  const cols = 12, rows = 9;
  const blocks = Array.from({ length: cols * rows }, () => [next() % 256, next() % 256, next() % 256]);
  const raw = Buffer.alloc(width * height * 3);
  for (let y = 0; y < height; y++) for (let x = 0; x < width; x++) raw.set(blocks[Math.floor((y * rows) / height) * cols + Math.floor((x * cols) / width)], (y * width + x) * 3);
  return sharp(raw, { raw: { width, height, channels: 3 } }).withMetadata({ exif: { IFD0: { Copyright: "secret camera data" } } })[format]({ quality: 90 }).toBuffer();
}

async function fakeServer(routes) {
  const hits = {};
  const server = http.createServer((req, res) => {
    const url = new URL(req.url, "http://x");
    hits[url.pathname] = (hits[url.pathname] ?? 0) + 1;
    server.lastAgent = req.headers["user-agent"];
    const route = routes[url.pathname];
    if (!route) {
      res.writeHead(404);
      return res.end();
    }
    route(req, res, hits[url.pathname]);
  });
  await new Promise((r) => server.listen(0, "127.0.0.1", r));
  server.unref();
  return { server, hits, port: server.address().port };
}

const bytes = (buf, type = "image/jpeg") => (_req, res) => {
  res.writeHead(200, { "Content-Type": type });
  res.end(buf);
};

/** A fresh working folder, an allowlist and fake DNS for the test hosts. */
function workspace(port, extra = {}) {
  const home = fs.mkdtempSync(path.join(os.tmpdir(), "iw-"));
  const cfg = loadConfig(home, { contact: "https://example.test/contact", minFreeGB: 0, ratePerSecondPerHost: 1000, backoffMs: 5, parallelRows: 1, ...extra });
  fs.writeFileSync(path.join(home, "allowed-hosts.txt"), `# test\nhttp://images.test:${port}\nhttp://private.test:${port}\n`);
  const waits = [];
  const hooks = {
    resolve: async (host) => [{ address: host === "private.test" ? "10.0.0.5" : "127.0.0.1", family: 4 }],
    isBlocked: (ip) => ip !== "127.0.0.1" && isBlockedAddress(ip),
    sleep: async (ms) => { waits.push(ms); },
  };
  return { home, cfg, hooks, waits };
}

function sheet(home, rows, name = "sheet.csv") {
  const head = "medicine_id,barcode,brand,strength,form,image_url,source_name,permission_or_licence,author";
  const file = path.join(home, "inbox", name);
  fs.writeFileSync(file, [head, ...rows.map((r) => r.map((c) => (/[",]/.test(c) ? `"${c.replace(/"/g, '""')}"` : c)).join(","))].join("\r\n") + "\r\n");
  return file;
}

const PERMIT = "Written permission from Maker on 2026-11-20";
const row = (url, o = {}) => [o.id ?? "12", o.barcode ?? "", o.brand ?? "", o.strength ?? "", o.form ?? "", url, o.source ?? "Maker", o.permission ?? PERMIT, o.author ?? ""];
const byLine = (r) => Object.fromEntries(r.results.map((x) => [x.line, x]));

test("a valid row is downloaded, optimised (metadata removed), kept, and put in the ZIP with its provenance", async () => {
  const original = await picture(1);
  const s = await fakeServer({ "/a.jpg": bytes(original) });
  const { home, cfg, hooks } = workspace(s.port);
  const out = await runSheet(cfg, sheet(home, [row(`http://images.test:${s.port}/a.jpg?token=secret123`)]), { hooks });
  assert.equal(out.results[0].status, "ok", out.results[0].reason);
  assert.match(s.server.lastAgent, /contact: https:\/\/example\.test\/contact/);
  const images = fs.readdirSync(path.join(out.outbox, "images")).sort();
  assert.deepEqual(images, ["id-12-1280.avif", "id-12-1280.webp", "id-12-1600.avif", "id-12-1600.webp", "id-12-640.avif", "id-12-640.webp"].sort());
  assert.ok(fs.statSync(path.join(out.outbox, "images", "id-12-1280.webp")).size <= 200 * 1024);
  const meta = await sharp(fs.readFileSync(path.join(out.outbox, "images", "id-12-1280.webp"))).metadata();
  assert.equal(meta.exif, undefined);
  assert.equal(fs.readdirSync(path.join(home, "originals")).length, 1);
  const zip = unzipSync(fs.readFileSync(out.zip));
  assert.deepEqual(Object.keys(zip).sort(), ["images/id-12.webp", "manifest.csv"]);
  const manifest = parseCsv(new TextDecoder().decode(zip["manifest.csv"]));
  assert.deepEqual(manifest[0], ["file", "medicine_id", "barcode", "brand", "strength", "form", "source_name", "source_url", "permission_or_licence", "author", "retrieved_at", "sha256", "perceptual_hash"]);
  assert.deepEqual(manifest[1].slice(0, 2), ["id-12.webp", "12"]);
  assert.ok(!manifest[1][7].includes("secret123"), "the query string is not copied into the manifest");
  const log = fs.readFileSync(path.join(home, "logs", "worker.log"), { encoding: "utf8", flag: "a+" });
  assert.ok(!log.includes("secret123"));
  const report = await readSheet(path.join(out.outbox, "report.xlsx"));
  assert.equal(report[1][1], "ok");
  assert.match(fs.readFileSync(path.join(home, "last-run.txt"), "utf8"), /ok 1, skipped 0, failed 0/);
});

test("rows without an identifier, source or permission, with an NC licence, or on another host are never requested", async () => {
  const s = await fakeServer({});
  const { home, cfg, hooks } = workspace(s.port);
  const url = `http://images.test:${s.port}/x.jpg`;
  const out = await runSheet(cfg, sheet(home, [
    row(url, { permission: "" }), row(url, { source: "" }), row(url, { id: "" }), row(url, { permission: "CC BY-NC 4.0" }),
    row("https://elsewhere.test/x.jpg"), row("ftp://images.test/x.jpg"), row("https://www.google.com/x.jpg"), row(url, { id: "", brand: "Napa", strength: "500 mg" }),
  ]), { hooks });
  assert.deepEqual(out.results.map((r) => r.status), Array(8).fill("skipped"));
  assert.match(out.results[0].reason, /permission_or_licence is empty/);
  assert.match(out.results[3].reason, /never accepted/);
  assert.match(out.results[4].reason, /not in allowed-hosts/);
  assert.match(out.results[6].reason, /never allowed/);
  assert.deepEqual(Object.keys(s.hits), []);
});

test("the sheet is checked before anything is downloaded: dry run, summary and duplicate URLs", async () => {
  const s = await fakeServer({});
  const { home, cfg } = workspace(s.port);
  const url = `http://images.test:${s.port}/a.jpg`;
  const out = await runSheet(cfg, sheet(home, [row(url), row(url, { id: "13" }), row("https://other.test/a.jpg"), row(url, { permission: "" })]), { dryRun: true });
  assert.deepEqual(out.summary, { total: 4, valid: 1, invalid: 1, blocked_host: 1, duplicate_url: 1 });
  assert.deepEqual(Object.keys(s.hits), []);
  assert.throws(() => validate([["image_url", "source_name"]], new Map()), /permission_or_licence/);
});

test("private, loopback, link-local and reserved addresses are blocked, also after a redirect", async () => {
  for (const ip of ["127.0.0.1", "10.1.2.3", "172.16.0.9", "192.168.1.1", "169.254.169.254", "100.64.0.1", "0.0.0.0", "224.0.0.1", "::1", "fe80::1", "fd00::1", "::ffff:192.168.0.1", "::ffff:7f00:1", "2002:7f00:1::", "not-an-ip"]) assert.ok(isBlockedAddress(ip), ip);
  for (const ip of ["93.184.216.34", "8.8.8.8", "2606:2800:220:1:248:1893:25c8:1946"]) assert.ok(!isBlockedAddress(ip), ip);

  const good = await picture(2);
  const s = await fakeServer({});
  const routes = {
    "/to-evil": (_q, res) => { res.writeHead(302, { Location: "https://evil.example/x.jpg" }); res.end(); },
    "/to-private": (_q, res) => { res.writeHead(302, { Location: `http://private.test:${s.port}/a.jpg` }); res.end(); },
    "/a.jpg": bytes(good),
    "/loop": (_q, res) => { res.writeHead(302, { Location: "/loop" }); res.end(); },
  };
  s.server.removeAllListeners("request");
  s.server.on("request", (req, res) => (routes[new URL(req.url, "http://x").pathname] ?? ((_a, r) => { r.writeHead(404); r.end(); }))(req, res));
  const { home, cfg, hooks } = workspace(s.port);
  const base = `http://images.test:${s.port}`;
  const out = await runSheet(cfg, sheet(home, [row(`${base}/to-evil`), row(`${base}/to-private`, { id: "2" }), row(`http://private.test:${s.port}/a.jpg`, { id: "3" }), row(`${base}/loop`, { id: "4" })]), { hooks });
  const r = byLine(out);
  assert.match(r[2].reason, /redirect refused: host not in allowed-hosts/);
  assert.match(r[3].reason, /private, loopback or reserved/);
  assert.match(r[4].reason, /private, loopback or reserved/);
  assert.match(r[5].reason, /more than 3 redirects/);

  // with the real DNS checks (no test override) a loopback address is refused even when its host is allowlisted
  const real = createFetcher(cfg, parseAllowedHosts(`http://127.0.0.1:${s.port}`).allowed);
  await assert.rejects(real.get(`http://127.0.0.1:${s.port}/a.jpg`), /private, loopback or reserved/);
});

test("too large, disguised, tiny and duplicate pictures are refused", async () => {
  const big = await picture(3);
  const same = await sharp(big).resize(1000).jpeg({ quality: 70 }).toBuffer(); // the same picture, re-saved smaller
  const s = await fakeServer({
    "/big.jpg": (_q, res) => { res.writeHead(200); res.write(Buffer.alloc(600 * 1024)); res.end(Buffer.alloc(600 * 1024)); }, // no Content-Length
    "/fake.jpg": bytes(Buffer.from("<html><body>not a picture</body></html>")),
    "/script.png": bytes(Buffer.from("<?php system($_GET['c']);"), "image/png"),
    "/tiny.jpg": bytes(await picture(4, 300, 900)),
    "/one.jpg": bytes(await picture(5, 800, 800)),
    "/copy.jpg": bytes(same),
    "/first.jpg": bytes(big),
  });
  const { home, cfg, hooks } = workspace(s.port, { maxDownloadMB: 1 });
  const base = `http://images.test:${s.port}`;
  const out = await runSheet(cfg, sheet(home, ["/big.jpg", "/fake.jpg", "/script.png", "/tiny.jpg", "/first.jpg", "/copy.jpg", "/one.jpg"].map((p, i) => row(base + p, { id: String(i + 1) }))), { hooks });
  const r = byLine(out);
  assert.match(r[2].reason, /too large/);
  assert.match(r[3].reason, /not a JPEG/);
  assert.match(r[4].reason, /not a JPEG/);
  assert.match(r[5].reason, /too small: 300x900/);
  assert.equal(r[6].status, "ok", r[6].reason);
  assert.match(r[7].reason, /copy of a picture/);
  assert.equal(r[8].status, "ok", r[8].reason);
});

test("429 waits as the server asks, 5xx backs off, and a row is given up after a few tries", async () => {
  const pic = await picture(6, 700, 700);
  const s = await fakeServer({
    "/slow.jpg": (q, res, n) => (n === 1 ? (res.writeHead(429, { "Retry-After": "7" }), res.end()) : bytes(pic)(q, res)),
    "/broken.jpg": (_q, res) => { res.writeHead(503); res.end(); },
  });
  const { home, cfg, hooks, waits } = workspace(s.port, { tries: 3 });
  const base = `http://images.test:${s.port}`;
  const out = await runSheet(cfg, sheet(home, [row(`${base}/slow.jpg`), row(`${base}/broken.jpg`, { id: "2" })]), { hooks });
  assert.equal(out.results[0].status, "ok", out.results[0].reason);
  assert.ok(waits.includes(7000), JSON.stringify(waits));
  assert.equal(out.results[1].status, "failed");
  assert.match(out.results[1].reason, /gave up after 3 tries/);
  assert.equal(s.hits["/broken.jpg"], 3);
  assert.ok(waits.includes(5) && waits.includes(10), "exponential back-off");
});

test("a stopped run continues in the same folder and never downloads a done row again", async () => {
  const s = await fakeServer({ "/1.jpg": bytes(await picture(7, 700, 700)), "/2.jpg": bytes(await picture(8, 700, 700)), "/3.jpg": bytes(await picture(9, 700, 700)) });
  const { home, cfg, hooks } = workspace(s.port);
  const base = `http://images.test:${s.port}`;
  const file = sheet(home, [row(`${base}/1.jpg`, { id: "1" }), row(`${base}/2.jpg`, { id: "2" }), row(`${base}/3.jpg`, { id: "3" })]);
  const first = await runSheet(cfg, file, { hooks, limit: 1 });
  assert.match(first.stopped, /--limit/);
  const second = await runSheet(cfg, file, { hooks });
  assert.equal(second.outbox, first.outbox, "the same output folder");
  assert.equal(second.stopped, null);
  assert.deepEqual([s.hits["/1.jpg"], s.hits["/2.jpg"], s.hits["/3.jpg"]], [1, 1, 1]);
  assert.equal(Object.keys(unzipSync(fs.readFileSync(second.zip))).length, 4, "all three pictures plus the manifest");
  const third = await runSheet(cfg, file, { hooks });
  assert.notEqual(third.outbox, first.outbox);
  assert.ok(third.results.every((r) => r.status === "skipped" && /already done/.test(r.reason)));
  assert.deepEqual([s.hits["/1.jpg"], s.hits["/2.jpg"], s.hits["/3.jpg"]], [1, 1, 1]);
});

test("robots.txt is obeyed and an unreadable one means nothing is downloaded", async () => {
  const rules = parseRobots("User-agent: other\nDisallow: /\n\nUser-agent: *\nDisallow: /private/\nAllow: /private/ok/\nDisallow: /*.gif$\n");
  assert.equal(isAllowedByRobots(rules, "/private/x.jpg"), false);
  assert.equal(isAllowedByRobots(rules, "/private/ok/x.jpg"), true);
  assert.equal(isAllowedByRobots(rules, "/a/b.gif"), false);
  assert.equal(isAllowedByRobots(rules, "/a/b.jpg"), true);

  const pic = await picture(10, 700, 700);
  const s = await fakeServer({ "/robots.txt": bytes(Buffer.from("User-agent: image-worker\nDisallow: /secret/\n"), "text/plain"), "/secret/a.jpg": bytes(pic), "/open/a.jpg": bytes(pic) });
  const { home, cfg, hooks } = workspace(s.port);
  const base = `http://images.test:${s.port}`;
  const out = await runSheet(cfg, sheet(home, [row(`${base}/secret/a.jpg`), row(`${base}/open/a.jpg`, { id: "2" })]), { hooks });
  assert.match(out.results[0].reason, /robots\.txt of the host does not allow/);
  assert.equal(s.hits["/secret/a.jpg"], undefined);
  assert.equal(out.results[1].status, "ok");

  const down = await fakeServer({ "/robots.txt": (_q, res) => { res.writeHead(503); res.end(); }, "/a.jpg": bytes(pic) });
  const w = workspace(down.port);
  const blocked = await runSheet(w.cfg, sheet(w.home, [row(`http://images.test:${down.port}/a.jpg`)]), { hooks: w.hooks });
  assert.match(blocked.results[0].reason, /robots\.txt/);
  assert.equal(down.hits["/a.jpg"], undefined);
});

test("the guards: a contact is required, low disk space stops it, forbidden hosts cannot be allowed", async () => {
  const { home, cfg, hooks } = workspace(1, { contact: "" });
  const file = sheet(home, [row("http://images.test:1/a.jpg")]);
  await assert.rejects(runSheet(cfg, file, { hooks }), /contact/);
  await assert.rejects(runSheet({ ...cfg, contact: "x@example.test", minFreeGB: 1_000_000 }, file, { hooks }), /GB free/);
  const parsed = parseAllowedHosts("images.google.com\nwww.bing.com\nmedex.com.bd\n*.maker.example\nimages.maker.example\n");
  assert.deepEqual([...parsed.allowed.keys()], ["images.maker.example"]);
  assert.equal(parsed.problems.length, 4);
  assert.equal(checkAddress("http://images.maker.example/a.jpg", parsed.allowed).ok, false, "http needs the http:// entry");
  assert.equal(checkAddress("https://user:pw@images.maker.example/a.jpg", parsed.allowed).ok, false);
  assert.equal(checkAddress("https://images.maker.example.evil.test/a.jpg", parsed.allowed).ok, false);
});

test("the inbox processes new sheets and moves finished ones to done/", async () => {
  const s = await fakeServer({ "/a.jpg": bytes(await picture(11, 700, 700)) });
  const { home, cfg, hooks } = workspace(s.port);
  sheet(home, [row(`http://images.test:${s.port}/a.jpg`)], "new.csv");
  const done = await runInbox(cfg, { hooks });
  assert.deepEqual(done.map((d) => [d.name, d.ok]), [["new.csv", true]]);
  assert.ok(fs.existsSync(path.join(home, "inbox", "done", "new.csv")));
});

test("the upload page needs the long token, this computer's name, and its own page to post", async () => {
  const { cfg, home } = workspace(1);
  assert.throws(() => createWebServer(cfg, "short"), /32 characters/);
  const token = "t".repeat(40);
  const server = createWebServer(cfg, token);
  await new Promise((r) => server.listen(0, "127.0.0.1", r));
  const port = server.address().port;
  const auth = { Authorization: "Basic " + Buffer.from(`me:${token}`).toString("base64") };
  const call = (p, o = {}) => new Promise((resolve, reject) => {
    const req = http.request({ host: "127.0.0.1", port, path: p, method: o.method ?? "GET", headers: o.headers ?? {} }, (res) => {
      let body = "";
      res.on("data", (c) => (body += c));
      res.on("end", () => resolve({ status: res.statusCode, body }));
    });
    req.on("error", reject);
    req.end(o.body);
  });
  assert.equal((await call("/")).status, 401);
  assert.equal((await call("/", { headers: { Authorization: "Basic " + Buffer.from("me:wrong").toString("base64") } })).status, 401);
  assert.equal((await call("/", { headers: { ...auth, Host: "evil.example" } })).status, 421);
  assert.equal((await call("/", { headers: auth })).status, 200);
  assert.equal((await call("/upload?name=a.csv", { method: "POST", headers: auth, body: "x" })).status, 403);
  const post = { method: "POST", headers: { ...auth, "X-Image-Worker": "1" } };
  assert.equal((await call("/upload?name=../../evil.sh", { ...post, body: "x" })).status, 422);
  assert.equal((await call("/upload?name=..%2F..%2Fsheet.csv", { ...post, body: "a,b\n" })).status, 200);
  assert.ok(fs.existsSync(path.join(home, "inbox", "sheet.csv")));
  assert.equal((await call("/download/..%2F..%2Fconfig.json", { headers: auth })).status, 404);
  server.close();
});

// The ZIP the PharmaFlow import test reads (api/tests/Feature/ImageWorkerZipTest.php). UPDATE_FIXTURE=1 rewrites it after a layout change.
test("the output ZIP keeps the layout the PharmaFlow import was tested against", async () => {
  const s = await fakeServer({ "/a.jpg": bytes(await picture(21, 900, 700)), "/b.jpg": bytes(await picture(22, 900, 700)) });
  const { home, cfg, hooks } = workspace(s.port);
  const base = `http://images.test:${s.port}`;
  const out = await runSheet(cfg, sheet(home, [
    row(`${base}/a.jpg`, { id: "", barcode: "8941100000017" }),
    row(`${base}/b.jpg`, { id: "", brand: "Seclo", strength: "20 mg", form: "Capsule", permission: "CC0, Wikimedia Commons", source: "Wikimedia Commons" }),
  ]), { hooks });
  if (process.env.UPDATE_FIXTURE === "1") fs.copyFileSync(out.zip, FIXTURE);
  const made = unzipSync(fs.readFileSync(out.zip));
  const kept = unzipSync(fs.readFileSync(FIXTURE));
  assert.deepEqual(Object.keys(made).sort(), Object.keys(kept).sort());
  const columns = (z) => parseCsv(new TextDecoder().decode(z["manifest.csv"]))[0];
  assert.deepEqual(columns(made), columns(kept));
});
