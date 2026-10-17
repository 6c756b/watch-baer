import { api } from "./client";

export type ContinueWatchingItem = {
  id: number;
  slug: string;
  title: string;
  posterUrl: string | null;
  backdropUrl: string | null;
  genres: string[];
  /** Aired and watched episode counts, for the progress bar. */
  aired: number;
  completed: number;
  /** Owned or flagged as streamable. */
  available: boolean;
  lastWatchedAt: string | null;
  nextEpisode: {
    season: number;
    number: number;
    title: string | null;
    firstAired: string | null;
  };
};

export type SortOrder = "new" | "waiting";

export type ContinueWatchingResponse = {
  items: ContinueWatchingItem[];
};

export function fetchContinueWatching(sort: SortOrder = "new"): Promise<ContinueWatchingResponse> {
  return api.get<ContinueWatchingResponse>(`/continue-watching?sort=${sort}`);
}
