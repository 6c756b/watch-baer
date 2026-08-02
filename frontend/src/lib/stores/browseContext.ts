import { writable } from "svelte/store";
import type { SearchResultType } from "../api/search";

export type BrowseItem = { type: SearchResultType; id: number };
export type BrowseContext = { sourcePath: string; items: BrowseItem[] };

/** Ordered list of shows/movies from whichever list page (Library, Watchlist, Continue
 *  Watching, Search) the user last browsed, plus that page's own path+query (filters/sort
 *  included) -- lets detail pages offer previous/next poster navigation and a "back to that
 *  list" link. Only list pages write to this; jumping via related-titles/cast on a detail page
 *  deliberately leaves it untouched, so the context (and the list you actually came from)
 *  survives such jumps instead of being replaced by wherever the jump landed. */
export const browseContext = writable<BrowseContext>({ sourcePath: "/", items: [] });
