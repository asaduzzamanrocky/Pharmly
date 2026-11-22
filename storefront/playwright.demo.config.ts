import { defineConfig } from "@playwright/test";

// End-to-end tests of the RUNNING client demo (docs/demo-windows.md): npm run e2e:demo
// They do not start anything: start the demo first (deploy\demo\start-demo.ps1, or -NoTunnel for a local run).
// DEMO_URL defaults to the local proxy address; set it to the public tunnel address to test through the tunnel.
export default defineConfig({
  testDir: "./e2e-demo",
  testMatch: /.*\.spec\.ts/,
  timeout: 90_000,
  expect: { timeout: 15_000 },
  fullyParallel: false,
  workers: 1,
  retries: 0,
  reporter: [["list"]],
  use: {
    baseURL: process.env.DEMO_URL || "http://127.0.0.1:8080",
    channel: "msedge",
    reducedMotion: "reduce",
    trace: "retain-on-failure",
    screenshot: "only-on-failure",
  },
});
