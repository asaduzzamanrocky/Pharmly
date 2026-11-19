import { defineConfig } from "@playwright/test";

// End-to-end tests of the admin. They start their own throw-away API (sqlite file, demo data, fake drivers) and
// their own Next.js dev server, so the development database is never touched.  Run:  npm run e2e
const API_PORT = process.env.E2E_API_PORT || "8010";
const WEB_PORT = process.env.E2E_WEB_PORT || "3010";

export default defineConfig({
  testDir: "./e2e",
  timeout: 60_000,
  expect: { timeout: 10_000 },
  fullyParallel: false,
  workers: 1,
  retries: 0,
  reporter: [["list"]],
  projects: [
    // Logs in once and saves the session; the login screen itself has its own spec (the login route is rate limited).
    { name: "setup", testMatch: /auth\.setup\.ts/ },
    { name: "admin", testMatch: /.*\.spec\.ts/, dependencies: ["setup"], use: { storageState: "e2e/.auth/admin.json" } },
  ],
  use: {
    baseURL: `http://localhost:${WEB_PORT}`,
    // Uses the Microsoft Edge that comes with Windows, so no browser download is needed.
    channel: "msedge",
    trace: "retain-on-failure",
    screenshot: "only-on-failure",
  },
  webServer: [
    {
      command: "node e2e/api-server.mjs",
      url: `http://127.0.0.1:${API_PORT}/up`,
      reuseExistingServer: false,
      timeout: 120_000,
      env: { E2E_API_PORT: API_PORT, E2E_WEB_PORT: WEB_PORT },
    },
    {
      command: `npx next dev -p ${WEB_PORT}`,
      url: `http://localhost:${WEB_PORT}/login`,
      reuseExistingServer: false,
      timeout: 120_000,
      env: { NEXT_DIST_DIR: ".next-e2e", API_PROXY_TARGET: `http://127.0.0.1:${API_PORT}` },
    },
  ],
});
