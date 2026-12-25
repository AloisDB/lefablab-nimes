import { defineConfig, devices } from "@playwright/test";

// End-to-end checks against the production build (npm run test:e2e builds, serves and tests it).
export default defineConfig({
  testDir: "e2e",
  fullyParallel: true,
  reporter: [["list"]],
  use: { baseURL: "http://127.0.0.1:4330" },
  projects: [
    { name: "chromium", use: { ...devices["Desktop Chrome"] } },
    { name: "webkit", use: { ...devices["Desktop Safari"] } },
  ],
  webServer: {
    // --ignore-lock keeps the server in the foreground (Astro 7 sends it to the background when an agent runs it),
    // so Playwright stops it after the tests.
    command: "npm run build --silent && npx astro preview --host 127.0.0.1 --port 4330 --ignore-lock",
    url: "http://127.0.0.1:4330",
    // Always the build just made: a server left on this port (another preview, another project) stops the run.
    reuseExistingServer: false,
    timeout: 180_000,
  },
});
