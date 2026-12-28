import type { EpisodeRef, LibraryItem, Season } from "./api/types.ts";
import { isEnded, today } from "./library.ts";

export const refKey = (ref: EpisodeRef) => `${ref.season}-${ref.number}`;

export const isOut = (firstAired: string | null | undefined) => !!firstAired && firstAired.slice(0, 10) <= today();

export const airDates = (item: LibraryItem) =>
  new Map(item.episodes.map(([season, number, firstAired]) => [refKey({ season, number }), firstAired]));

/** The episode to tick next, null while waiting for it to air. */
export function nextOpen(item: LibraryItem) {
  const next = item.progress?.nextEpisode;
  return next && isOut(next.firstAired) ? next : null;
}

/** What the backend will answer after episodes were ticked or unticked, so the lists can show it
 *  right away. Every change is followed by a refetch, the backend keeps the last word. */
export function withWatched(
  item: LibraryItem,
  refs: EpisodeRef[],
  watched: boolean,
  seasons: Season[] | undefined,
  dates: Dates,
): LibraryItem {
  const seen = seasons ? seenIn(seasons) : seenBefore(item);
  for (const ref of refs) {
    if (watched) seen.add(refKey(ref));
    else seen.delete(refKey(ref));
  }
  const old = item.progress;
  const completed = seasons ? seen.size : Math.max(0, (old?.completed ?? 0) + (watched ? refs.length : -refs.length));
  const next = item.episodes.find(([season, number]) => !seen.has(refKey({ season, number })));
  const progress = {
    aired: item.episodes.length,
    completed,
    open: Math.max(0, item.episodes.filter(([, , firstAired]) => isOut(firstAired)).length - completed),
    hidden: old?.hidden ?? false,
    nextEpisode: next ? { season: next[0], number: next[1], title: titleOf(seasons, next[0], next[1]), firstAired: next[2] } : null,
  };
  return { ...item, ...dates, progress, state: stateAfter({ ...item, ...dates, progress }) };
}

export type Dates = Pick<LibraryItem, "lastWatchedAt" | "listedAt">;

function seenIn(seasons: Season[]): Set<string> {
  return new Set(
    seasons.flatMap((season) =>
      season.episodes.filter((episode) => episode.watched).map(({ number }) => refKey({ season: season.number, number })),
    ),
  );
}

/** Without the details only this much is certain: everything before the next episode was watched. */
function seenBefore(item: LibraryItem): Set<string> {
  const next = item.progress?.nextEpisode;
  const index = next ? item.episodes.findIndex(([season, number]) => season === next.season && number === next.number) : -1;
  const before = index >= 0 ? item.episodes.slice(0, index) : item.progress?.completed ? item.episodes : [];
  return new Set(before.map(([season, number]) => refKey({ season, number })));
}

function titleOf(seasons: Season[] | undefined, season: number, number: number): string | null {
  return seasons?.find((entry) => entry.number === season)?.episodes.find((entry) => entry.number === number)?.title ?? null;
}

export const isUnwatched = (item: LibraryItem) => (item.type === "movie" ? !item.lastWatchedAt : !item.progress?.completed);

/** Same rules as the backend, only used until its answer arrives. */
export function stateAfter(item: LibraryItem): LibraryItem["state"] {
  if (item.type === "movie" && item.lastWatchedAt) return "done";
  if (!item.progress?.completed) return item.listedAt ? "watchlist" : null;
  if (item.progress.hidden) return null;
  if (nextOpen(item)) return "watching";
  return isEnded(item) ? "done" : "waiting";
}
