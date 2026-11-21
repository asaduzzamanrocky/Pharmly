// Starts a throw-away Laravel API for the e2e tests: its own sqlite file, fresh migrations, demo data, fake drivers.
// Never touches the development database. Usage (done by playwright.config.ts): node e2e/api-server.mjs
import { spawn, spawnSync } from "node:child_process";
import { existsSync, mkdirSync, rmSync, writeFileSync } from "node:fs";
import path from "node:path";
import { fileURLToPath } from "node:url";

const here = path.dirname(fileURLToPath(import.meta.url));
const apiDir = path.resolve(here, "..", "..", "api");
const port = process.env.E2E_API_PORT || "8010";
const webPort = process.env.E2E_WEB_PORT || "3010";
const dbDir = path.join(apiDir, "storage", "e2e");
const db = path.join(dbDir, `e2e-${port}.sqlite`);
const php = process.env.PHP_BIN || "php";

// Default: a throw-away sqlite file. E2E_DB=mysql: a scratch database on the local MariaDB / MySQL (E2E_MYSQL_DATABASE, default
// pharmaflow_e2e, created beforehand). It is wiped with migrate:fresh, so the real "pharmaflow" database is refused.
const useMysql = process.env.E2E_DB === "mysql";
const mysqlName = process.env.E2E_MYSQL_DATABASE || "pharmaflow_e2e";
if (useMysql && !/_e2e$/.test(mysqlName)) {
  console.error(`Refusing to wipe database "${mysqlName}": a scratch database must end in _e2e.`);
  process.exit(1);
}
if (!useMysql) {
  mkdirSync(dbDir, { recursive: true });
  if (existsSync(db)) rmSync(db);
  writeFileSync(db, "");
}

const env = {
  ...process.env,
  APP_ENV: "local",
  APP_DEBUG: "true",
  ...(useMysql
    ? { DB_CONNECTION: "mysql", DB_HOST: "127.0.0.1", DB_PORT: "3306", DB_DATABASE: mysqlName, DB_USERNAME: "root", DB_PASSWORD: "" }
    : { DB_CONNECTION: "sqlite", DB_DATABASE: db }),
  SESSION_DRIVER: "file",
  CACHE_STORE: "file",
  QUEUE_CONNECTION: "sync",
  STOREFRONT_REVALIDATE_SECRET: "e2e-revalidate-secret",   // the API tells the storefront to refresh right after a publish
  STORE_RATE_PER_MINUTE: "5000",   // every page the tests open counts against the public limit of 120 a minute
  SANCTUM_STATEFUL_DOMAINS: `localhost:${webPort},127.0.0.1:${webPort}`,
  SESSION_DOMAIN: "null",
  // Fake drivers only: nothing is ever sent or charged.
  AGENTS_DRIVER: "fake",
  MESSAGE_DRIVER: "fake",
  CHAT_CHANNEL_DRIVER: "fake",
  LOG_CHANNEL: "single",
  BACKUP_ENABLED: "false",
  // The admin and the storefront both run in e2e: the API builds links to the storefront from this.
  STOREFRONT_URL: process.env.STOREFRONT_URL || "http://localhost:3011",
};

function artisan(args) {
  const r = spawnSync(php, ["artisan", ...args], { cwd: apiDir, env, stdio: "inherit" });
  if (r.status !== 0) {
    console.error(`artisan ${args.join(" ")} failed`);
    process.exit(1);
  }
}

artisan(["migrate:fresh", "--force"]);
artisan(["cache:clear"]);   // the file cache holds the rate-limit counters: a fresh run must not inherit the last one's
artisan(["db:seed", "--force"]);
// The seeded admin must change the password at the first login (real behaviour). The tests log in as that admin, so the flag is cleared here only.
artisan(["tinker", "--execute=App\\Models\\User::query()->update(['must_change_password' => false]);"]);
// The log is where the fake SMS driver writes one-time codes; start it empty so tests can read the latest one.
const log = path.join(apiDir, "storage", "logs", "laravel.log");
try {
  writeFileSync(log, "");
} catch {
  /* the log may be locked by another process; tests read the last code only */
}

const server = spawn(php, ["artisan", "serve", "--host=127.0.0.1", `--port=${port}`, "--no-reload"], { cwd: apiDir, env, stdio: "inherit" });
server.on("exit", (code) => process.exit(code ?? 0));
process.on("SIGTERM", () => server.kill());
process.on("SIGINT", () => server.kill());
