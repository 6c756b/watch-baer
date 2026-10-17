import { api } from "./client";
import type { WatchlistItemType } from "./watchlist";

/** The manual "I can watch this via streaming" flag -- independent of TMDB's provider data. */
export function setStreaming(itemType: WatchlistItemType, id: number): Promise<void> {
  return api.post("/streaming", { itemType, id });
}

export function unsetStreaming(itemType: WatchlistItemType, id: number): Promise<void> {
  return api.del(`/streaming/${itemType}/${id}`);
}
