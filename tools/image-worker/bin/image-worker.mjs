#!/usr/bin/env -S node --disable-warning=ExperimentalWarning
// image-worker run <sheet> [--dry-run] [--limit N]    one sheet
// image-worker inbox [--limit N]                      every sheet in <home>/inbox (what the systemd service does)
// image-worker web                                    the optional local upload page (needs IMAGE_WORKER_WEB_TOKEN)
// The working folder is --home <dir>, or IMAGE_WORKER_HOME, or the current folder.
import fs from "node:fs";
import path from "node:path";
import { loadConfig } from "../lib/config.mjs";
import { logger, runInbox, runSheet } from "../lib/run.mjs";
import { createWebServer } from "../lib/web.mjs";

const args = process.argv.slice(2);
const flag = (name) => {
  const i = args.indexOf(name);
  if (i < 0) return undefined;
  const [, value] = args.splice(i, 2);
  return value;
};
const has = (name) => {
  const i = args.indexOf(name);
  if (i >= 0) args.splice(i, 1);
  return i >= 0;
};

const home = path.resolve(flag("--home") ?? process.env.IMAGE_WORKER_HOME ?? process.cwd());
const limit = Number(flag("--limit") ?? 0);
const dryRun = has("--dry-run");
const [command, sheet] = args;

try {
  if (!["run", "inbox", "web"].includes(command)) {
    console.log("Usage: image-worker run <sheet.xlsx|csv> [--dry-run] [--limit N] [--home DIR]\n       image-worker inbox [--home DIR]\n       image-worker web [--home DIR]");
    process.exit(command ? 2 : 0);
  }
  const cfg = loadConfig(home);
  const log = logger(home);
  if (command === "run") {
    if (!sheet || !fs.existsSync(sheet)) throw new Error("Give the sheet to run, for example: image-worker run inbox/pictures.xlsx");
    const r = await runSheet(cfg, path.resolve(sheet), { dryRun, limit, log });
    process.exit(r.results.some((x) => x.status === "failed") ? 1 : 0);
  } else if (command === "inbox") {
    const done = await runInbox(cfg, { dryRun, limit, log });
    process.exit(done.some((d) => !d.ok) ? 1 : 0);
  } else {
    const server = createWebServer(cfg, process.env.IMAGE_WORKER_WEB_TOKEN ?? "");
    server.listen(cfg.webPort, "127.0.0.1", () => log(`Upload page on http://127.0.0.1:${cfg.webPort} (only from this machine; use an SSH tunnel).`));
  }
} catch (e) {
  console.error(e.message);
  process.exit(1);
}
