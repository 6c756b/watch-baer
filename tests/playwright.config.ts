import { mkdirSync } from "node:fs";
import { fileURLToPath } from "node:url";
import { defineConfig, devices } from "@playwright/test";

const path = (relative: string) => fileURLToPath(new URL(relative, import.meta.url));
mkdirSync(path(".tmp"), { recursive: true });

// Ports of their own, so the tests run next to dev/start.sh without touching its data.
// Start them with dev/test.sh, it also provides the database.
export default defineConfig({
  // All tests share one database and one stand-in for TMDB.
  workers: 1,
  fullyParallel: false,
  timeout: 20_000,
  use: { baseURL: "http://localhost:8091/api/" },
  projects: [
    { name: "api", testDir: "api" },
    { name: "browser", testDir: "browser", use: { ...devices["Desktop Chrome"], locale: "de-DE", baseURL: "http://localhost:5191/" } },
  ],
  webServer: [
    { command: "node tmdb.mjs", url: "http://127.0.0.1:8092/control" },
    {
      command: `php -d session.save_path=${path(".tmp")} -S localhost:8091 index.php 2> ${path(".tmp/php.log")}`,
      cwd: path("../backend"),
      url: "http://localhost:8091/api/ping",
      env: { WATCHBAER_CONFIG: path("config.php"), PHP_CLI_SERVER_WORKERS: "4" },
    },
    {
      // The real build, because that is where the content security policy applies.
      command: "npm run build && npm run preview -- --port 5191 --strictPort",
      cwd: path("../frontend-new"),
      url: "http://localhost:5191",
      env: { API_TARGET: "http://localhost:8091", BASE_PATH: "" },
    },
  ],
});
