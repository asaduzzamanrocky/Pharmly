import fs from "node:fs";

/**
 * allowed-hosts.txt: one host per line ("images.maker.example"), exactly as it appears in the address. No wildcards: list each host. Prefix
 * "http://" only if that host really has no https. Add ":port" only for a non-standard port. Lines starting with # are comments. Empty = nothing
 * may be downloaded.
 *
 * Search engines and the sites the PharmaFlow rules forbid are refused even if listed: this tool is for pictures you have permission to use.
 */
const NEVER = [/(^|\.)google\.[a-z.]+$/, /(^|\.)googleusercontent\.com$/, /(^|\.)gstatic\.com$/, /(^|\.)ggpht\.com$/, /(^|\.)bing\.(com|net)$/, /(^|\.)duckduckgo\.com$/, /(^|\.)yandex\.[a-z.]+$/, /(^|\.)baidu\.com$/, /(^|\.)medex\.com\.bd$/];

export function isForbidden(host) {
  return NEVER.some((re) => re.test(host.toLowerCase()));
}

export function parseAllowedHosts(text) {
  const allowed = new Map(); // "host" or "host:port" -> { http: boolean }
  const problems = [];
  for (const raw of text.split(/\r?\n/)) {
    const line = raw.replace(/#.*/, "").trim().toLowerCase();
    if (!line) continue;
    const http = line.startsWith("http://");
    const rest = line.replace(/^https?:\/\//, "").replace(/\/$/, "");
    if (!/^[a-z0-9.-]+(:\d{1,5})?$/.test(rest) || rest.startsWith(".")) {
      problems.push(`not a plain host name: ${raw.trim()}`);
      continue;
    }
    const host = rest.split(":")[0];
    if (isForbidden(host)) {
      problems.push(`${host} is never allowed (search engine or forbidden site)`);
      continue;
    }
    allowed.set(rest, { http });
  }
  return { allowed, problems };
}

export function loadAllowedHosts(file) {
  return parseAllowedHosts(fs.existsSync(file) ? fs.readFileSync(file, "utf8") : "");
}

/** May this address be fetched? Returns {ok, reason}. Used for the first request and for every redirect. */
export function checkAddress(url, allowed) {
  let u;
  try {
    u = new URL(url);
  } catch {
    return { ok: false, reason: "not a valid address" };
  }
  if (u.protocol !== "https:" && u.protocol !== "http:") return { ok: false, reason: "only https (or http for a host listed as http://)" };
  if (u.username || u.password) return { ok: false, reason: "addresses with a user name or password are not accepted" };
  const host = u.hostname.toLowerCase().replace(/\.$/, "");
  if (isForbidden(host)) return { ok: false, reason: `${host} is never allowed` };
  const entry = u.port ? allowed.get(`${host}:${u.port}`) : allowed.get(host);
  if (!entry) return { ok: false, reason: `host not in allowed-hosts.txt: ${host}${u.port ? ":" + u.port : ""}` };
  if (u.protocol === "http:" && !entry.http) return { ok: false, reason: `http is not allowed for ${host} (list it as http://${host} if it has no https)` };
  return { ok: true, url: u, host };
}
