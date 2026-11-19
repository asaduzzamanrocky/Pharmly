// Measures how fast the POS search and the storefront search answer, over HTTP, against a RUNNING server.
// Run it on the real VPS (or any machine that can reach the server). It only reads: it signs in as a staff user to call the POS search and
// otherwise performs GET requests. It needs Node 20+ and nothing else.
//
//   node tools/perf/search-bench.mjs --admin https://admin.example.com --store https://shop.example.com \
//        --email you@example.com --password-env BENCH_PASSWORD [--n 200] [--warmup 10] [--target 300] [--terms "napa,para,seclo,ace"]
//
//   --admin URL        the admin app (its /api is proxied) - needed for the POS search
//   --api URL          instead of --admin: the API itself (cookie login works on the API's own origin only for a same-origin proxy: prefer --admin)
//   --store URL        the storefront (its /api/store/... is proxied)
//   --email / --password-env   a staff login for the POS search (the password is read from the environment variable you name, never from the command line)
//   --n 200            requests per endpoint (default 200), --warmup 10 are thrown away
//   --target 300       p95 limit in ms (default 300); exit code 1 when any endpoint is slower
//   --store-delay 550  pause between storefront requests in ms (default 550): the public catalogue allows 120 requests a minute per address (HTTP 429 above that),
//                      so a faster benchmark would measure the rate limiter, not the search. The pause is not counted in the timings.
//
// The staff login is a real sign-in on a real server: use a dedicated read-only-ish account (a Cashier), not the owner's.
import { performance } from "node:perf_hooks";

const args = Object.fromEntries(
  process.argv.slice(2).reduce((acc, a, i, all) => {
    if (a.startsWith("--")) acc.push([a.slice(2), all[i + 1] && !all[i + 1].startsWith("--") ? all[i + 1] : "true"]);
    return acc;
  }, []),
);
const N = Number(args.n ?? 200);
const WARMUP = Number(args.warmup ?? 10);
const TARGET = Number(args.target ?? 300);
const STORE_DELAY = Number(args["store-delay"] ?? 550);
const TERMS = (args.terms ?? "napa,para,seclo,ace,amox,omep,metformin,azithro,cetiri,vitamin").split(",").map((s) => s.trim()).filter(Boolean);
const adminUrl = (args.admin ?? args.api ?? "").replace(/\/$/, "");
const storeUrl = (args.store ?? "").replace(/\/$/, "");

if (!adminUrl && !storeUrl) {
  console.error("Give --admin URL (POS search), --store URL (storefront search), or both. See the top of this file.");
  process.exit(2);
}

const pct = (sorted, p) => sorted[Math.min(sorted.length - 1, Math.ceil((p / 100) * sorted.length) - 1)];

async function measure(label, makeRequest, delay = 0) {
  const times = [];
  let errors = 0;
  let limited = 0;
  for (let i = 0; i < N + WARMUP; i++) {
    const term = TERMS[i % TERMS.length];
    const t0 = performance.now();
    try {
      const res = await makeRequest(term);
      await res.arrayBuffer();
      if (res.status === 429) limited++;
      if (!res.ok) errors++;
      else if (i >= WARMUP) times.push(performance.now() - t0);
    } catch {
      errors++;
    }
    if (delay) await new Promise((r) => setTimeout(r, delay));
  }
  times.sort((a, b) => a - b);
  const row = { label, ok: times.length, errors, limited, p50: times.length ? pct(times, 50) : NaN, p95: times.length ? pct(times, 95) : NaN, p99: times.length ? pct(times, 99) : NaN, max: times.at(-1) ?? NaN };
  row.pass = times.length > 0 && errors === 0 && row.p95 <= TARGET;
  return row;
}

async function staffSession() {
  const email = args.email;
  const password = process.env[args["password-env"] ?? "BENCH_PASSWORD"];
  if (!email || !password) throw new Error("The POS search needs --email and --password-env NAME (the environment variable that holds the password).");
  const cookies = new Map();
  const jar = () => [...cookies].map(([k, v]) => `${k}=${v}`).join("; ");
  const keep = (res) => {
    for (const c of res.headers.getSetCookie?.() ?? []) {
      const [pair] = c.split(";");
      const i = pair.indexOf("=");
      cookies.set(pair.slice(0, i), pair.slice(i + 1));
    }
  };
  const base = { Accept: "application/json", Origin: adminUrl, Referer: adminUrl + "/", "X-Requested-With": "XMLHttpRequest" };
  keep(await fetch(`${adminUrl}/sanctum/csrf-cookie`, { headers: base }));
  const xsrf = decodeURIComponent(cookies.get("XSRF-TOKEN") ?? "");
  const login = await fetch(`${adminUrl}/api/auth/login`, { method: "POST", headers: { ...base, "Content-Type": "application/json", Cookie: jar(), "X-XSRF-TOKEN": xsrf }, body: JSON.stringify({ email, password }) });
  keep(login);
  if (!login.ok) throw new Error(`Login failed (HTTP ${login.status}).`);
  return { headers: () => ({ ...base, Cookie: jar() }) };
}

const rows = [];
if (storeUrl) {
  rows.push(await measure("storefront search  GET /api/store/products?search=", (t) => fetch(`${storeUrl}/api/store/products?search=${encodeURIComponent(t)}&per_page=20`, { headers: { Accept: "application/json" } }), STORE_DELAY));
  rows.push(await measure("storefront catalogue GET /api/store/products (page 1)", () => fetch(`${storeUrl}/api/store/products?per_page=20`, { headers: { Accept: "application/json" } }), STORE_DELAY));
}
if (adminUrl) {
  try {
    const s = await staffSession();
    rows.push(await measure("POS search         GET /api/pos/search?q=", (t) => fetch(`${adminUrl}/api/pos/search?q=${encodeURIComponent(t)}`, { headers: s.headers() })));
  } catch (e) {
    console.error("POS search skipped: " + e.message);
    rows.push({ label: "POS search (not measured)", ok: 0, errors: 1, p50: NaN, p95: NaN, p99: NaN, max: NaN, pass: false });
  }
}

const f = (x) => (Number.isFinite(x) ? x.toFixed(0).padStart(5) : "    -");
console.log(`\nSearch speed: ${N} requests per endpoint (+${WARMUP} warm-up), target p95 <= ${TARGET} ms\n`);
console.log("result  p50   p95   p99   max   ok/err   endpoint");
for (const r of rows) console.log(`${r.pass ? "PASS  " : "FAIL  "} ${f(r.p50)} ${f(r.p95)} ${f(r.p99)} ${f(r.max)}  ${r.ok}/${r.errors}   ${r.label}`);
for (const r of rows) if (r.limited) console.log(`NOTE: ${r.limited} request(s) to "${r.label.trim()}" were refused by the server's rate limit (HTTP 429): raise --store-delay.`);
const fail = rows.some((r) => !r.pass);
console.log(fail ? "\nFAIL: at least one endpoint is slower than the target or returned errors." : "\nPASS: every endpoint is within the target.");
process.exit(fail ? 1 : 0);
