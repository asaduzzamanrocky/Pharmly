import dns from "node:dns";
import http from "node:http";
import https from "node:https";
import net from "node:net";
import { checkAddress } from "./hosts.mjs";
import { userAgent } from "./config.mjs";

/** Every address that is not a public unicast one: private, loopback, link-local, shared, documentation, multicast, reserved. */
const BLOCKED = new net.BlockList();
for (const [ip, bits] of [
  ["0.0.0.0", 8], ["10.0.0.0", 8], ["100.64.0.0", 10], ["127.0.0.0", 8], ["169.254.0.0", 16], ["172.16.0.0", 12], ["192.0.0.0", 24], ["192.0.2.0", 24],
  ["192.88.99.0", 24], ["192.168.0.0", 16], ["198.18.0.0", 15], ["198.51.100.0", 24], ["203.0.113.0", 24], ["224.0.0.0", 4], ["240.0.0.0", 4],
]) BLOCKED.addSubnet(ip, bits, "ipv4");
for (const [ip, bits] of [["::", 128], ["::1", 128], ["64:ff9b::", 96], ["64:ff9b:1::", 48], ["100::", 64], ["2001::", 32], ["2001:db8::", 32], ["2002::", 16], ["fc00::", 7], ["fe80::", 10], ["fec0::", 10], ["ff00::", 8]]) BLOCKED.addSubnet(ip, bits, "ipv6");

export function isBlockedAddress(address) {
  const family = net.isIP(address);
  if (!family) return true;
  if (family === 4) return BLOCKED.check(address, "ipv4");
  const mapped = /^::ffff:(\d+\.\d+\.\d+\.\d+)$/i.exec(address);
  if (mapped) return BLOCKED.check(mapped[1], "ipv4");
  if (/^::ffff:/i.test(address) || /^::\d+\.\d+/.test(address)) return true; // other IPv4-in-IPv6 forms
  return BLOCKED.check(address, "ipv6");
}

export class SkipError extends Error {}

/**
 * A polite, safe GET. Only allowlisted hosts; the DNS answer is checked and the connection is pinned to the checked address (no DNS rebinding);
 * every redirect is checked again; the body is capped while it arrives; per host at most `parallelPerHost` requests, started no faster than
 * `ratePerSecondPerHost`; 429 and 5xx are retried with back-off (Retry-After respected).
 *
 * `hooks` exists for the tests only (a fake DNS answer for the local test server); the command line never sets it.
 */
export function createFetcher(cfg, allowed, hooks = {}) {
  const resolve = hooks.resolve ?? ((host) => dns.promises.lookup(host, { all: true, verbatim: true }));
  const blocked = hooks.isBlocked ?? isBlockedAddress;
  const sleep = hooks.sleep ?? ((ms) => new Promise((r) => setTimeout(r, ms)));
  const hosts = new Map(); // host -> {active, queue, nextStart}

  async function slot(host) {
    const h = hosts.get(host) ?? { active: 0, queue: [], nextStart: 0 };
    hosts.set(host, h);
    if (h.active >= cfg.parallelPerHost) await new Promise((r) => h.queue.push(r));
    else h.active++;
    const now = Date.now();
    const start = Math.max(now, h.nextStart);
    h.nextStart = start + 1000 / cfg.ratePerSecondPerHost;
    if (start > now) await sleep(start - now);
    return () => {
      const next = h.queue.shift();
      if (next) next();
      else h.active--;
    };
  }

  async function addressFor(u) {
    const literal = u.hostname.replace(/^\[|\]$/g, "");
    const answers = net.isIP(literal) ? [{ address: literal, family: net.isIP(literal) }] : await resolve(u.hostname);
    if (!answers.length) throw new SkipError(`the host ${u.hostname} has no address`);
    const bad = answers.find((a) => blocked(a.address));
    if (bad) throw new SkipError(`blocked: ${u.hostname} points at a private, loopback or reserved address`);
    return answers[0];
  }

  function once(u, pinned, maxBytes) {
    return new Promise((resolvePromise, reject) => {
      const lib = u.protocol === "https:" ? https : http;
      const req = lib.request(
        u,
        {
          method: "GET",
          headers: { "User-Agent": userAgent(cfg), Accept: "image/avif,image/webp,image/png,image/jpeg,text/plain;q=0.5", "Accept-Encoding": "identity" },
          lookup: (_host, options, callback) => (options?.all ? callback(null, [pinned]) : callback(null, pinned.address, pinned.family)),
          signal: AbortSignal.timeout(cfg.timeoutSeconds * 1000),
          agent: false,
        },
        (res) => {
          const status = res.statusCode ?? 0;
          if (status >= 300 && status < 400) {
            res.resume();
            return resolvePromise({ status, location: res.headers.location, headers: res.headers });
          }
          if (status !== 200) {
            res.resume();
            return resolvePromise({ status, headers: res.headers });
          }
          if (Number(res.headers["content-length"] ?? 0) > maxBytes) {
            req.destroy();
            return reject(new SkipError(`too large (more than ${(maxBytes / 1048576).toFixed(1)} MB)`));
          }
          const parts = [];
          let size = 0;
          res.on("data", (chunk) => {
            size += chunk.length;
            if (size > maxBytes) {
              req.destroy();
              reject(new SkipError(`too large (more than ${(maxBytes / 1048576).toFixed(1)} MB)`));
            } else parts.push(chunk);
          });
          res.on("end", () => resolvePromise({ status, headers: res.headers, body: Buffer.concat(parts) }));
          res.on("error", reject);
        },
      );
      req.on("error", (e) => reject(e.name === "AbortError" || e.code === "ABORT_ERR" ? new Error(`no answer within ${cfg.timeoutSeconds} s`) : e));
      req.end();
    });
  }

  /** One address with retries; redirects are returned to the caller. */
  async function polite(u, maxBytes) {
    for (let attempt = 1; ; attempt++) {
      const pinned = await addressFor(u);
      const release = await slot(u.host);
      let res;
      try {
        res = await once(u, pinned, maxBytes);
      } catch (e) {
        if (e instanceof SkipError || attempt >= cfg.tries) throw e;
        res = { status: 0, headers: {} };
      } finally {
        release();
      }
      if (res.status !== 0 && res.status !== 429 && res.status < 500) return res;
      if (attempt >= cfg.tries) throw new Error(`gave up after ${cfg.tries} tries (HTTP ${res.status})`);
      const after = Number(res.headers["retry-after"]);
      await sleep(Math.min(120_000, after > 0 ? after * 1000 : cfg.backoffMs * 2 ** (attempt - 1)));
    }
  }

  /** GET following only allowlisted redirects. `allowedFor(url)` may add a check (robots.txt) to every hop. */
  async function get(address, { maxBytes = cfg.maxDownloadMB * 1048576, allowedFor } = {}) {
    let current = address;
    for (let hop = 0; hop <= cfg.maxRedirects; hop++) {
      const check = checkAddress(current, allowed);
      if (!check.ok) throw new SkipError(hop ? `redirect refused: ${check.reason}` : check.reason);
      if (allowedFor) await allowedFor(check.url);
      const res = await polite(check.url, maxBytes);
      if (res.status >= 300 && res.status < 400) {
        if (!res.location) throw new SkipError("a redirect without an address");
        current = new URL(res.location, check.url).toString();
        continue;
      }
      return { status: res.status, body: res.body, headers: res.headers, url: check.url.toString() };
    }
    throw new SkipError(`more than ${cfg.maxRedirects} redirects`);
  }

  return { get };
}
