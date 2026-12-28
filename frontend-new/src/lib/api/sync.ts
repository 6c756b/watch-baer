import { api, ApiError } from "./client.ts";
import { libraryQuery, queryClient } from "./queries.ts";
import type { LibraryItem, SyncResult } from "./types.ts";

/** Coming back to the app checks again, but not more often than this. */
const MIN_INTERVAL = 1000 * 60 * 60;
/** Safety net, the backend already keeps every batch small. */
const MAX_BATCHES = 50;

let lastRun = 0;
let running = false;

function showNewData(): void {
  queryClient.invalidateQueries(libraryQuery);
  queryClient.invalidateQueries({ queryKey: ["title"] });
}

/** Lets the backend refresh outdated TMDB data (new episodes, air dates) bit by bit. This replaces
 *  a cron job. Failures are fine, the next run tries again. */
async function refreshInBackground(): Promise<void> {
  if (running || document.visibilityState !== "visible" || Date.now() - lastRun < MIN_INTERVAL) return;
  running = true;
  lastRun = Date.now();
  let refreshed = 0;
  try {
    for (let batch = 0; batch < MAX_BATCHES; batch++) {
      const result = await api.post<SyncResult & { remaining: number; busy: boolean }>("/sync/background");
      const count = result.shows + result.movies;
      refreshed += count;
      // A batch without a single success means TMDB cannot be reached right now.
      if (result.busy || !result.remaining || !count) break;
    }
  } catch (error) {
    if (!(error instanceof ApiError)) lastRun = 0;
  } finally {
    running = false;
    if (refreshed) showNewData();
  }
}

/** Returns the function that stops it. */
export function startBackgroundRefresh(): () => void {
  refreshInBackground();
  document.addEventListener("visibilitychange", refreshInBackground);
  return () => document.removeEventListener("visibilitychange", refreshInBackground);
}

export async function syncNow(): Promise<SyncResult> {
  const result = await api.post<SyncResult>("/sync/full");
  showNewData();
  return result;
}

const checked = new Set<string>();

/** Opening a title refreshes it if its data is older than a day, the backend decides that. */
export async function refreshTitle({ type, id }: Pick<LibraryItem, "type" | "id">): Promise<void> {
  const key = `${type}-${id}`;
  if (checked.has(key)) return;
  checked.add(key);
  const { refreshed } = await api.post<{ refreshed: boolean }>(`/${type}s/${id}/refresh`).catch(() => ({ refreshed: false }));
  if (refreshed) showNewData();
}
