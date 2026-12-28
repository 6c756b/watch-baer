import { createHash } from "node:crypto";
import { readFileSync } from "node:fs";
import { fileURLToPath } from "node:url";
import adapter from "@sveltejs/adapter-static";
import { sveltekit } from "@sveltejs/kit/vite";
import { defineConfig } from "vite";

/** Subfolder hosting: comes from deploy/.env as BASE_PATH, e.g. /lro/watch-baer. SvelteKit wants a
 *  leading and no trailing slash, however it was written there. */
const folder = (process.env.BASE_PATH ?? "").replace(/^\/+|\/+$/g, "");

// Single source of truth for the app version, the backend and the old frontend read the same file.
const appVersion = readFileSync(fileURLToPath(new URL("../VERSION", import.meta.url)), "utf-8").trim();

/** The policy has to list the inline script in app.html by its hash. SvelteKit adds its own ones. */
const themeScript = readFileSync(new URL("./src/app.html", import.meta.url), "utf-8").match(/<script>([^]*?)<\/script>/)?.[1] ?? "";
const themeHash = `sha256-${createHash("sha256").update(themeScript).digest("base64")}` as const;

export default defineConfig({
  plugins: [
    sveltekit({
      // Nothing is prerendered, so index.html is free -- Apache serves it for the bare folder too.
      adapter: adapter({ fallback: "index.html" }),
      csp: {
        mode: "hash",
        directives: {
          "default-src": ["self"],
          "script-src": ["self", themeHash],
          "style-src": ["self", "unsafe-inline"],
          "img-src": ["self", "data:", "https://image.tmdb.org"],
          "object-src": ["none"],
          "base-uri": ["self"],
          "form-action": ["self"],
        },
      },
      paths: { base: folder ? `/${folder}` : "" },
    }),
  ],
  define: { __APP_VERSION__: JSON.stringify(appVersion) },
  server: {
    // Not the old frontend's port, so both can run at the same time.
    port: 5174,
    strictPort: true,
    proxy: { "/api": process.env.API_TARGET ?? "http://localhost:8000" },
  },
});
