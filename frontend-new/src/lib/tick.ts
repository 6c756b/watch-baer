import type { EpisodeRef, LibraryItem } from "./api/types.ts";
import { watchEpisodes } from "./api/watched.ts";
import { t } from "./i18n/index.svelte.ts";
import { nextOpen } from "./progress.ts";

/** Ticks the next open episode. */
export function tickNext(item: LibraryItem, event: MouseEvent): void {
  const next = nextOpen(item);
  // The button already stands for the following episode after the first click of a double click.
  if (!next || event.detail > 1) return;
  tickEpisodes(item, [{ season: next.season, number: next.number }]);
}

export function tickEpisodes(item: LibraryItem, refs: EpisodeRef[]): void {
  const message =
    refs.length === 1
      ? t("watched.episode", { title: item.title, ...refs[0] })
      : t("watched.episodes", { title: item.title, n: refs.length });
  watchEpisodes(item, refs, message);
}
