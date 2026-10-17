import { api } from "./client";

export type SyncResult = {
  shows: number;
  movies: number;
  skipped: number;
};

export type BackgroundRefreshResult = SyncResult & {
  /** Items still due after this batch -- call again while > 0. */
  remaining: number;
  /** Another background refresh already holds the lock, nothing was done. */
  busy: boolean;
};

export type SyncStateRow = {
  resource: string;
  status: "idle" | "running" | "error";
  last_synced_at: string | null;
  last_error: string | null;
};

export function triggerFullSync(): Promise<SyncResult> {
  return api.post<SyncResult>("/sync/full");
}

export function triggerBackgroundRefresh(): Promise<BackgroundRefreshResult> {
  return api.post<BackgroundRefreshResult>("/sync/background");
}

export function fetchSyncStatus(): Promise<SyncStateRow[]> {
  return api.get<SyncStateRow[]>("/sync/status");
}
