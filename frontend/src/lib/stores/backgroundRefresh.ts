import { writable } from "svelte/store";
import { triggerBackgroundRefresh } from "../api/sync";

/** Don't re-check more often than this when the app returns to the foreground -- a homescreen
 *  webapp often stays backgrounded for days, but quick tab switches shouldn't hit the API. */
const MIN_INTERVAL_MS = 60 * 60 * 1000;
/** Safety cap on batches per run, the backend already caps each batch's size. */
const MAX_BATCHES = 50;

/** Bumped whenever a background run actually refreshed something, so pages showing library
 *  data (e.g. Continue Watching) can silently reload. */
export const libraryRefreshed = writable(0);

let running = false;
let lastRunAt = 0;
let listening = false;

/** Refreshes stale TMDB metadata in small batches without blocking the UI. Runs once right away
 *  and again whenever the app becomes visible after MIN_INTERVAL_MS -- the cron-free replacement
 *  for a daily full sync. Safe to call repeatedly. */
export function startBackgroundRefresh() {
  run();
  if (listening) return;
  listening = true;
  document.addEventListener("visibilitychange", () => {
    if (document.visibilityState === "visible" && Date.now() - lastRunAt > MIN_INTERVAL_MS) {
      run();
    }
  });
}

async function run() {
  if (running) return;
  running = true;
  lastRunAt = Date.now();
  let refreshed = 0;
  try {
    for (let batch = 0; batch < MAX_BATCHES; batch++) {
      const result = await triggerBackgroundRefresh();
      refreshed += result.shows + result.movies;
      // Stop when nothing is left, another run holds the lock, or a batch refreshed nothing --
      // failed items stay due and come first again, so that's TMDB being unreachable right now.
      if (result.busy || result.remaining === 0 || result.shows + result.movies === 0) break;
    }
  } catch {
    // Purely opportunistic -- cached data stays as is, the next run tries again.
  } finally {
    running = false;
    if (refreshed > 0) libraryRefreshed.update((n) => n + 1);
  }
}
