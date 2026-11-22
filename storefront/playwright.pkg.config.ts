import { defineConfig } from "@playwright/test";

// Smoke tests of the DEPLOYABLE PACKAGE running from dist\ (tools/package/smoke-dist.ps1 starts it on spare ports against a throwaway demo database
// and runs this). The addresses come from the script.
export default defineConfig({
  testDir: "./e2e-pkg",
  testMatch: /.*\.spec\.ts/,
  timeout: 90_000,
  expect: { timeout: 15_000 },
  fullyParallel: false,
  workers: 1,
  retries: 0,
  reporter: [["list"]],
  use: {
    baseURL: process.env.PKG_STORE_URL || "http://localhost:3922",
    channel: "msedge",
    reducedMotion: "reduce",
    trace: "retain-on-failure",
    screenshot: "only-on-failure",
  },
});
