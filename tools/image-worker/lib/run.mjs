import fs from "node:fs";
import path from "node:path";
import { createHash } from "node:crypto";
import { loadAllowedHosts } from "./hosts.mjs";
import { createFetcher, SkipError } from "./net.mjs";
import { createRobots } from "./robots.mjs";
import { dhash, inspect, optimise, sha256 } from "./images.mjs";
import { fileHash, readRows, validate } from "./sheet.mjs";
import { openState } from "./state.mjs";
import { writeOutputs } from "./output.mjs";

const EXT = { jpeg: "jpg", png: "png", webp: "webp", avif: "avif" };

/** Query strings can hold keys or tokens: they never go to the log. */
export const safeUrl = (u) => String(u).split("?")[0];

export function logger(home, echo = true) {
  const file = path.join(home, "logs", "worker.log");
  return (line) => {
    fs.appendFileSync(file, `${new Date().toISOString()} ${line}\n`);
    if (echo) console.log(line);
  };
}

export async function freeGB(dir) {
  const s = await fs.promises.statfs(dir);
  return (s.bavail * s.bsize) / 1024 ** 3;
}

const rowKey = (d) => createHash("sha256").update([d.medicine_id, d.barcode, d.brand, d.strength, d.form, d.image_url].join("\n").toLowerCase()).digest("hex");

const slug = (s) => String(s).toLowerCase().replace(/\//g, "-per-").replace(/[^a-z0-9.]+/g, "-").replace(/^-+|-+$/g, "").slice(0, 60) || "x";
export const baseName = (d) => (d.medicine_id ? `id-${d.medicine_id}` : d.barcode ? slug(d.barcode) : `${slug(d.brand)}_${slug(d.strength)}_${slug(d.form)}`);

const stampNow = () => new Date().toISOString().slice(0, 19).replace("T", "_").replace(/:/g, "");

/**
 * Runs one sheet. Returns {summary, results, outbox, zip, stopped}. Rows that were downloaded and accepted, or refused because of what the
 * picture is (too small, wrong type, a copy), are remembered and never downloaded again; rows that failed (network) are tried again next time.
 */
export async function runSheet(cfg, sheet, { dryRun = false, limit = 0, log = () => {}, hooks = {} } = {}) {
  const { allowed, problems } = loadAllowedHosts(path.join(cfg.home, "allowed-hosts.txt"));
  problems.forEach((p) => log(`allowed-hosts.txt: ${p}`));
  const { rows, summary } = validate(await readRows(sheet), allowed);
  log(`Sheet ${path.basename(sheet)}: ${summary.total} rows. Valid ${summary.valid}, invalid ${summary.invalid}, blocked host ${summary.blocked_host}, duplicate URL ${summary.duplicate_url}.`);
  const results = rows.map((r) => ({ line: r.line, data: r.data, status: r.status === "valid" ? "not done" : "skipped", reason: r.reason }));
  if (dryRun) {
    rows.filter((r) => r.status !== "valid").forEach((r) => log(`  line ${r.line}: ${r.status}: ${r.reason}`));
    log("Dry run: nothing was downloaded.");
    return { summary, results, outbox: null, zip: null, stopped: null };
  }
  if (!String(cfg.contact).trim()) throw new Error('Set "contact" (your e-mail address or website) in config.json first: it is sent with every request.');
  if ((await freeGB(cfg.home)) < cfg.minFreeGB) throw new Error(`Less than ${cfg.minFreeGB} GB free: nothing downloaded. Free some space (or lower minFreeGB in config.json).`);

  const state = openState(cfg.home);
  try {
    const hash = fileHash(sheet);
    let run = state.unfinishedRun(hash);
    if (run) log(`Continuing the unfinished run in ${run.outbox}`);
    else {
      let stamp = stampNow();
      for (let n = 2; fs.existsSync(path.join(cfg.home, "outbox", stamp)); n++) stamp = `${stampNow()}-${n}`;
      run = state.startRun(hash, stamp);
    }
    const stamp = run.outbox;
    const outbox = path.join(cfg.home, "outbox", stamp);
    fs.mkdirSync(path.join(outbox, "images"), { recursive: true });

    const fetcher = createFetcher(cfg, allowed, hooks);
    const robots = createRobots(fetcher);
    const names = new Set(fs.readdirSync(path.join(outbox, "images")));
    let stopped = null;
    let started = 0;

    async function one(index) {
      const row = rows[index];
      const result = results[index];
      const key = rowKey(row.data);
      const done = state.row(key);
      if (done && done.status === "ok") {
        const record = JSON.parse(done.record);
        if (done.run_id === run.id && fs.existsSync(path.join(outbox, "images", record.import_file))) Object.assign(result, { status: "ok", reason: "", record });
        else Object.assign(result, { status: "skipped", reason: "already done in an earlier run" });
        return;
      }
      if (done && done.status === "rejected") {
        Object.assign(result, { status: "skipped", reason: `${done.reason} (checked before)` });
        return;
      }
      if (limit && started >= limit) {
        stopped ??= `--limit ${limit} reached`;
        return;
      }
      if ((await freeGB(cfg.home)) < cfg.minFreeGB) {
        stopped = `less than ${cfg.minFreeGB} GB free`;
        return;
      }
      started++;
      let downloaded = false;
      try {
        const res = await fetcher.get(row.data.image_url, { allowedFor: (u) => robots.check(u) });
        if (res.status !== 200) throw new Error(`HTTP ${res.status}`);
        downloaded = true;
        const info = await inspect(res.body, cfg.minShortSide);
        const sha = sha256(res.body);
        const phash = await dhash(res.body);
        const holder = state.holderOf(sha, phash, key);
        if (holder) throw new SkipError("a copy of a picture already downloaded (same content or the same picture)");
        state.save(key, run.id, "claimed", "", null, sha, phash); // synchronous with the check above
        const variants = await optimise(res.body, info, cfg.widths, cfg.budget1280KB);
        fs.writeFileSync(path.join(cfg.home, "originals", `${sha}.${EXT[info.type]}`), res.body);
        let base = baseName(row.data);
        for (let n = 2; [...names].some((f) => f.startsWith(`${base}-`) && /-\d+\.(avif|webp)$/.test(f.slice(base.length))); n++) base = `${baseName(row.data)}-${n}`;
        for (const v of variants) {
          const name = `${base}-${v.width}.${v.format}`;
          names.add(name);
          fs.writeFileSync(path.join(outbox, "images", name), v.data);
        }
        const largest = Math.max(...variants.map((v) => v.width));
        const record = {
          ...row.data,
          file: `${base}.webp`,
          import_file: `${base}-${largest}.webp`,
          source_url: row.data.source_url || safeUrl(row.data.image_url),
          retrieved_at: new Date().toISOString(),
          sha256: sha,
          perceptual_hash: phash,
          width: info.width,
          height: info.height,
        };
        state.save(key, run.id, "ok", "", record, sha, phash);
        Object.assign(result, { status: "ok", reason: "", record });
        log(`  line ${row.line}: ok ${safeUrl(row.data.image_url)} (${info.width}x${info.height})`);
      } catch (e) {
        const skip = e instanceof SkipError;
        if (skip && downloaded) state.save(key, run.id, "rejected", e.message);
        else state.forget(key);
        Object.assign(result, { status: skip ? "skipped" : "failed", reason: e.message });
        log(`  line ${row.line}: ${result.status}: ${e.message} ${safeUrl(row.data.image_url)}`);
      }
    }

    const queue = rows.map((r, i) => [r, i]).filter(([r]) => r.status === "valid").map(([, i]) => i);
    await Promise.all(Array.from({ length: Math.max(1, cfg.parallelRows) }, async () => {
      while (queue.length && !(stopped && stopped.includes("free"))) await one(queue.shift());
    }));

    const records = results.filter((r) => r.status === "ok").map((r) => r.record);
    const zip = await writeOutputs(outbox, stamp, records, results);
    if (!stopped && !results.some((r) => r.status === "not done")) state.finishRun(run.id);
    const count = (s) => results.filter((r) => r.status === s).length;
    const lines = [
      `Run ${stamp} of ${path.basename(sheet)} at ${new Date().toISOString()}`,
      `ok ${count("ok")}, skipped ${count("skipped")}, failed ${count("failed")}, not done ${count("not done")}`,
      stopped ? `Stopped: ${stopped}. Run the same sheet again to continue.` : "Finished.",
      `Output: outbox/${stamp}/ (report.xlsx, manifest.csv, ${zip})`,
      "Import the ZIP in PharmaFlow: Inventory > Import images (ZIP). The pictures arrive waiting for review.",
    ];
    fs.writeFileSync(path.join(cfg.home, "last-run.txt"), lines.join("\n") + "\n");
    lines.slice(1).forEach((l) => log(l));
    return { summary, results, outbox, zip: path.join(outbox, zip), stopped };
  } finally {
    state.close();
  }
}

/** Every sheet waiting in inbox/ (for the systemd service): a finished sheet is moved to inbox/done/. */
export async function runInbox(cfg, options = {}) {
  const dir = path.join(cfg.home, "inbox");
  const sheets = fs.readdirSync(dir).filter((f) => /\.(xlsx|csv)$/i.test(f) && !f.startsWith(".") && !f.startsWith("~"));
  const done = [];
  for (const name of sheets.sort()) {
    const sheet = path.join(dir, name);
    try {
      const r = await runSheet(cfg, sheet, options);
      if (!r.stopped) {
        let target = path.join(dir, "done", name);
        if (fs.existsSync(target)) target = path.join(dir, "done", `${stampNow()}-${name}`);
        fs.renameSync(sheet, target);
      }
      done.push({ name, ok: true, stopped: r.stopped });
    } catch (e) {
      options.log?.(`${name}: ${e.message}`);
      fs.writeFileSync(path.join(cfg.home, "last-run.txt"), `${name}: ${e.message}\n`);
      done.push({ name, ok: false, error: e.message });
    }
  }
  return done;
}
