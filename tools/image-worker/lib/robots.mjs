import { SkipError } from "./net.mjs";

export const AGENT = "image-worker";

/** The rules of the group for our agent (or "*"): [{allow, pattern}]. */
export function parseRobots(text) {
  const groups = [];
  let current = null;
  let expectingAgents = false;
  for (const raw of text.split(/\r?\n/)) {
    const line = raw.replace(/#.*/, "").trim();
    const m = /^([A-Za-z-]+)\s*:\s*(.*)$/.exec(line);
    if (!m) continue;
    const key = m[1].toLowerCase();
    const value = m[2].trim();
    if (key === "user-agent") {
      if (!expectingAgents) {
        current = { agents: [], rules: [] };
        groups.push(current);
        expectingAgents = true;
      }
      current.agents.push(value.toLowerCase());
    } else if ((key === "allow" || key === "disallow") && current) {
      expectingAgents = false;
      if (value) current.rules.push({ allow: key === "allow", pattern: value });
    } else {
      expectingAgents = false;
    }
  }
  const mine = groups.filter((g) => g.agents.some((a) => a !== "*" && AGENT.includes(a) && a.length >= 3));
  const chosen = mine.length ? mine : groups.filter((g) => g.agents.includes("*"));
  return chosen.flatMap((g) => g.rules);
}

/** The longest matching rule wins; Allow wins a tie. "*" matches anything, "$" the end. */
export function isAllowedByRobots(rules, pathAndQuery) {
  let best = null;
  for (const r of rules) {
    const re = new RegExp("^" + r.pattern.split("*").map((s) => s.replace(/[.+?^${}()|[\]\\]/g, "\\$&")).join(".*").replace(/\\\$$/, "$"));
    if (re.test(pathAndQuery) && (!best || r.pattern.length > best.pattern.length || (r.pattern.length === best.pattern.length && r.allow))) best = r;
  }
  return !best || best.allow;
}

/** Fetches and remembers each host's robots.txt. Missing (4xx) = allowed; unreachable or 5xx = not allowed (try again another day). */
export function createRobots(fetcher) {
  const cache = new Map();
  async function rulesFor(origin) {
    if (!cache.has(origin)) {
      cache.set(
        origin,
        (async () => {
          let res;
          try {
            res = await fetcher.get(`${origin}/robots.txt`, { maxBytes: 524288 });
          } catch (e) {
            throw new SkipError(`robots.txt of ${origin} could not be read (${e.message}), so nothing is downloaded from it`);
          }
          if (res.status === 200) return parseRobots(res.body.toString("utf8"));
          if (res.status >= 400 && res.status < 500) return [];
          throw new SkipError(`robots.txt of ${origin} answered HTTP ${res.status}, so nothing is downloaded from it`);
        })(),
      );
    }
    return cache.get(origin);
  }
  return {
    async check(url) {
      const rules = await rulesFor(url.origin);
      if (!isAllowedByRobots(rules, url.pathname + url.search)) throw new SkipError("robots.txt of the host does not allow this address");
    },
  };
}
