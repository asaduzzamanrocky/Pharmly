import path from "node:path";
import { DatabaseSync } from "node:sqlite";
import { samePicture } from "./images.mjs";

/** A small local database: which sheet runs are unfinished, and which rows and pictures are done (so nothing is downloaded twice). */
export function openState(home) {
  const db = new DatabaseSync(path.join(home, "state", "worker.sqlite"));
  db.exec(`PRAGMA journal_mode = WAL;
    CREATE TABLE IF NOT EXISTS runs (id INTEGER PRIMARY KEY, sheet_hash TEXT NOT NULL, outbox TEXT NOT NULL, finished INTEGER NOT NULL DEFAULT 0, started_at TEXT NOT NULL);
    CREATE TABLE IF NOT EXISTS rows (key TEXT PRIMARY KEY, run_id INTEGER NOT NULL, status TEXT NOT NULL, reason TEXT NOT NULL DEFAULT '', record TEXT, sha256 TEXT, phash TEXT, done_at TEXT NOT NULL);`);

  return {
    unfinishedRun: (sheetHash) => db.prepare("SELECT * FROM runs WHERE sheet_hash = ? AND finished = 0 ORDER BY id DESC LIMIT 1").get(sheetHash),
    finishedRun: (sheetHash) => db.prepare("SELECT * FROM runs WHERE sheet_hash = ? AND finished = 1 ORDER BY id DESC LIMIT 1").get(sheetHash),
    startRun(sheetHash, outbox) {
      const r = db.prepare("INSERT INTO runs (sheet_hash, outbox, started_at) VALUES (?, ?, ?)").run(sheetHash, outbox, new Date().toISOString());
      return { id: Number(r.lastInsertRowid), sheet_hash: sheetHash, outbox };
    },
    finishRun: (id) => db.prepare("UPDATE runs SET finished = 1 WHERE id = ?").run(id),
    row: (key) => db.prepare("SELECT * FROM rows WHERE key = ?").get(key),
    save(key, runId, status, reason = "", record = null, sha = null, phash = null) {
      db.prepare("INSERT OR REPLACE INTO rows (key, run_id, status, reason, record, sha256, phash, done_at) VALUES (?, ?, ?, ?, ?, ?, ?, ?)")
        .run(key, runId, status, reason, record ? JSON.stringify(record) : null, sha, phash, new Date().toISOString());
    },
    forget: (key) => db.prepare("DELETE FROM rows WHERE key = ?").run(key),
    /** The row that already holds this picture (same bytes or a copy of it), or null. Synchronous, so two parallel rows cannot both claim it. */
    holderOf(sha, phash, ownKey) {
      for (const r of db.prepare("SELECT key, sha256, phash FROM rows WHERE status IN ('ok', 'claimed') AND key != ?").all(ownKey)) {
        if (r.sha256 === sha || (r.phash && samePicture(r.phash, phash))) return r.key;
      }
      return null;
    },
    close: () => db.close(),
  };
}
