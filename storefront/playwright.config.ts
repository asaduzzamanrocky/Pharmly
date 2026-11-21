import { defineConfig } from "@playwright/test";

// End-to-end tests of the online store. They start their own throw-away API (sqlite file, demo data, fake SMS / payment
// / courier drivers) and a Next.js dev server, so the development database is never touched.  Run:  npm run e2e
const API_PORT = process.env.E2E_API_PORT || "8011";
const WEB_PORT = process.env.E2E_WEB_PORT || "3011";

export default defineConfig({
  testDir: "./e2e",
  testMatch: /.*\.spec\.ts/,
  timeout: 60_000,
  expect: { timeout: 10_000 },
  fullyParallel: false,
  workers: 1,
  retries: 0,
  reporter: [["list"]],
  use: {
    baseURL: `http://localhost:${WEB_PORT}`,
    channel: "msedge",
    // stable tests: no scroll reveals or movement (the motion code shows everything at once; one spec runs with motion on)
    reducedMotion: "reduce",
    trace: "retain-on-failure",
    screenshot: "only-on-failure",
  },
  webServer: [
    {
      command: "node e2e/api-server.mjs",
      url: `http://127.0.0.1:${API_PORT}/up`,
      reuseExistingServer: false,
      timeout: 120_000,
      // The API treats SANCTUM_STATEFUL_DOMAINS as cookie-login (admin) sites that need CSRF. The storefront uses bearer tokens and is NOT
      // one of them, exactly like in real life, so the "admin port" given here is a different, unused port.
      env: { E2E_API_PORT: API_PORT, E2E_WEB_PORT: "3010", STOREFRONT_URL: `http://localhost:${WEB_PORT}` },
    },
    {
      command: `npx next dev -p ${WEB_PORT}`,
      url: `http://localhost:${WEB_PORT}/`,
      reuseExistingServer: false,
      timeout: 120_000,
      env: { NEXT_DIST_DIR: ".next-e2e", API_PROXY_TARGET: `http://127.0.0.1:${API_PORT}`, API_URL: `http://127.0.0.1:${API_PORT}`, NEXT_PUBLIC_SITE_URL: `http://localhost:${WEB_PORT}`, REVALIDATE_SECRET: "e2e-revalidate-secret" },
    },
  ],
});
