import type { MovieCardItem, ShowCardItem } from "../api/library";

/** Drives the card's dog-ear: owned (collection) or flagged as streamable. Both only ever hold
 *  what's still left to watch -- watched seasons/movies leave them (see SyncService), so
 *  finished titles never show the dog-ear. */
export function isAvailable(item: ShowCardItem | MovieCardItem): boolean {
  if (item.streaming) return true;
  return "collectedSeasons" in item ? item.collectedSeasons.length > 0 : item.inCollection;
}
