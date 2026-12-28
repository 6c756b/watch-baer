import { t } from "../i18n/index.svelte.ts";
import { type Dates, refKey, withWatched } from "../progress.ts";
import { showToast } from "../toast.svelte.ts";
import { change, isKnown, now, patchItem, restoreItem } from "./change.ts";
import { api } from "./client.ts";
import { queryClient, titleQuery } from "./queries.ts";
import type { EpisodeRef, LibraryItem, TitleDetail } from "./types.ts";

function patchEpisodes(item: LibraryItem, refs: EpisodeRef[], watched: boolean, dates: Dates): void {
  const { queryKey } = titleQuery("show", item.id);
  const changed = new Set(refs.map(refKey));
  queryClient.setQueryData(
    queryKey,
    (title) =>
      title && {
        ...title,
        seasons: title.seasons.map((season) => ({
          ...season,
          episodes: season.episodes.map((episode) =>
            changed.has(refKey({ season: season.number, number: episode.number })) ? { ...episode, watched } : episode,
          ),
        })),
      },
  );
  const seasons = queryClient.getQueryData(queryKey)?.seasons;
  patchItem(item, (current) => withWatched(current, refs, watched, seasons, dates));
}

/** `refs` are exactly the episodes that change, so undo can take back exactly those. */
export async function watchEpisodes(item: LibraryItem, refs: EpisodeRef[], message: string): Promise<void> {
  const before: Dates = { lastWatchedAt: item.lastWatchedAt, listedAt: item.listedAt };
  const started = !!item.progress?.completed;
  let owned: Availability | null = null;

  showToast(message, async () => {
    await change(
      item,
      () => patchEpisodes(item, refs, false, before),
      () => patchEpisodes(item, refs, true, { lastWatchedAt: now(), listedAt: null }),
      async () => {
        for (const ref of refs) await api.post("/unwatch/episode", { showId: item.id, ...ref });
        if (owned) await restoreAvailability(item, owned);
        // The backend puts a show without watched episodes on the watchlist, even if it never was.
        if (!started && !before.listedAt) await api.del(`/watchlist/show/${item.id}`);
      },
    );
  });
  await change(
    item,
    () => patchEpisodes(item, refs, true, { lastWatchedAt: now(), listedAt: null }),
    () => patchEpisodes(item, refs, false, before),
    async () => {
      // Finishing a season removes it from the collection, so remember what undo has to bring back.
      if (item.available) owned = await api.get<Availability>(`/shows/${item.id}`);
      await api.post("/watch/episodes", { showId: item.id, episodes: refs });
    },
  );
}

export async function unwatchEpisode(item: LibraryItem, ref: EpisodeRef, message: string): Promise<void> {
  const before: Dates = { lastWatchedAt: item.lastWatchedAt, listedAt: item.listedAt };
  const last = item.progress?.completed === 1;
  const after: Dates = last ? { lastWatchedAt: null, listedAt: now() } : before;

  showToast(message, async () => {
    await change(
      item,
      () => patchEpisodes(item, [ref], true, before),
      () => patchEpisodes(item, [ref], false, after),
      () => api.post("/watch/episodes", { showId: item.id, episodes: [ref] }),
    );
  });
  await change(
    item,
    () => patchEpisodes(item, [ref], false, after),
    () => patchEpisodes(item, [ref], true, before),
    () => api.post("/unwatch/episode", { showId: item.id, ...ref }),
  );
}

export async function watchMovie(item: LibraryItem): Promise<void> {
  const { state, lastWatchedAt, listedAt, available } = item;
  const watched = { state: "done", lastWatchedAt: now(), listedAt: null, available: false } as const;
  const known = isKnown(item);
  let owned: Availability | null = null;

  showToast(t("watched.movie", { title: item.title }), async () => {
    await change(
      item,
      () => patchItem(item, (current) => ({ ...current, state, lastWatchedAt, listedAt, available })),
      () => patchItem(item, (current) => ({ ...current, ...watched })),
      async () => {
        await api.post("/unwatch/movie", { movieId: item.id });
        if (owned) await restoreAvailability(item, owned);
        // The backend puts it on the watchlist, even if it never was.
        if (!listedAt) await api.del(`/watchlist/movie/${item.id}`);
      },
    );
  });
  await change(
    item,
    () => patchItem(item, (current) => ({ ...current, ...watched })),
    () => restoreItem(item, known),
    async () => {
      // A watched movie leaves the collection, so remember what undo has to bring back.
      if (available) owned = await api.get<Availability>(`/movies/${item.id}`);
      await api.post("/watch/movie", { movieId: item.id });
    },
  );
}

export async function unwatchMovie(item: LibraryItem): Promise<void> {
  const { state, lastWatchedAt, listedAt } = item;
  const unwatched = { state: "watchlist", lastWatchedAt: null, listedAt: listedAt ?? now() } as const;

  showToast(t("watched.movieOpen", { title: item.title }), async () => {
    await change(
      item,
      () => patchItem(item, (current) => ({ ...current, state, lastWatchedAt, listedAt })),
      () => patchItem(item, (current) => ({ ...current, ...unwatched })),
      async () => {
        await api.post("/watch/movie", { movieId: item.id, watchedAt: lastWatchedAt });
        // Movies can be on the watchlist again after they were watched.
        if (listedAt) await api.post("/watchlist", { itemType: "movie", id: item.id });
      },
    );
  });
  await change(
    item,
    () => patchItem(item, (current) => ({ ...current, ...unwatched })),
    () => patchItem(item, () => item),
    () => api.post("/unwatch/movie", { movieId: item.id }),
  );
}

type Availability = Pick<TitleDetail, "streaming" | "inCollection" | "collectedSeasons">;

async function restoreAvailability({ type, id }: LibraryItem, before: Availability): Promise<void> {
  const current = await api.get<Availability>(`/${type}s/${id}`);
  // Only shows have seasons, only movies are collected as a whole.
  for (const season of before.collectedSeasons ?? []) {
    if (!current.collectedSeasons.includes(season)) await api.post("/collection/season", { showId: id, season });
  }
  if (before.inCollection && !current.inCollection) await api.post("/collection", { id });
  if (before.streaming && !current.streaming) await api.post("/streaming", { itemType: type, id });
}
