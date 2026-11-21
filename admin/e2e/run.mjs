// npm run e2e: runs Playwright, then removes the .next-e2e build cache (several GB) whether the run passed or failed, so it does not pile up.
import { spawnSync } from "node:child_process";
import { rmSync } from "node:fs";
import path from "node:path";
import { fileURLToPath } from "node:url";

const root = path.resolve(path.dirname(fileURLToPath(import.meta.url)), "..");
const result = spawnSync("npx", ["playwright", "test", ...process.argv.slice(2)], { cwd: root, stdio: "inherit", shell: true });
try {
  // the dev server has just stopped; on Windows its files can stay locked for a moment, so retry
  rmSync(path.join(root, ".next-e2e"), { recursive: true, force: true, maxRetries: 10, retryDelay: 500 });
} catch (e) {
  console.warn(`Could not remove .next-e2e (${e.code ?? e.message}); delete it by hand if it is large.`);
}
process.exit(result.status ?? 1);
