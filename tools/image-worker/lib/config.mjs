import fs from "node:fs";
import path from "node:path";

export const DEFAULTS = {
  contact: "",                 // your e-mail address or website; sent in the User-Agent. Required to download.
  ratePerSecondPerHost: 1,     // requests started per second to one host
  parallelPerHost: 2,
  parallelRows: 4,
  maxDownloadMB: 15,
  timeoutSeconds: 30,
  maxRedirects: 3,
  tries: 3,                    // per request, for 429 and 5xx answers
  backoffMs: 2000,             // 2 s, 4 s, 8 s ... unless the server sends Retry-After
  minShortSide: 400,
  widths: [640, 1280, 1920],
  budget1280KB: 200,
  minFreeGB: 5,                // stop when the disk has less free space than this
  webPort: 8787,               // the optional upload page (off unless you run "image-worker web")
  webMaxUploadMB: 5,
};

export const FOLDERS = ["inbox", "inbox/done", "outbox", "originals", "state", "logs"];

/** Reads <home>/config.json over the defaults and makes sure the working folders exist. */
export function loadConfig(home, overrides = {}) {
  const file = path.join(home, "config.json");
  const fromFile = fs.existsSync(file) ? JSON.parse(fs.readFileSync(file, "utf8")) : {};
  const unknown = Object.keys(fromFile).filter((k) => !(k in DEFAULTS) && !k.startsWith("_"));
  if (unknown.length) throw new Error(`config.json has settings I do not know: ${unknown.join(", ")}`);
  const cfg = { ...DEFAULTS, ...fromFile, ...overrides, home };
  for (const k of ["ratePerSecondPerHost", "parallelPerHost", "parallelRows", "maxDownloadMB", "timeoutSeconds", "tries", "minShortSide"]) {
    if (!(Number(cfg[k]) > 0)) throw new Error(`config.json: ${k} must be a number above 0`);
  }
  for (const f of FOLDERS) fs.mkdirSync(path.join(home, f), { recursive: true });
  return cfg;
}

export function userAgent(cfg) {
  return `image-worker/1.0 (spreadsheet picture downloader; contact: ${String(cfg.contact).replace(/[\r\n()]+/g, " ")})`;
}
