import type { LibraryItem, LibraryState } from "./api/types.ts";

export const TYPES = ["show", "movie"] as const;
export const STATES = ["watchlist", "watching", "waiting", "done"] as const satisfies LibraryState[];
export const SORTS = ["title", "watched", "added", "year", "rating"] as const;

/** The library starts with what is left to watch. The url holds everything that differs from this, so
 *  a filtered list can be bookmarked. */
export const NO_FILTERS = {
  q: "",
  type: "",
  state: "watchlist",
  status: "",
  available: "",
  genre: "",
  from: "",
  to: "",
  rating: "",
  sort: "title",
  dir: "",
};
export type Filters = typeof NO_FILTERS;
export type FilterName = keyof Filters;

const RUNNING = ["returning series", "in production"];
const ENDED = ["ended", "canceled"];

export type Key = Pick<LibraryItem, "type" | "id">;
export const keyOf = (item: Key) => `${item.type}-${item.id}`;

/** What the "open" parameter in the url stands for. */
export function parseKey(key: string): { type: LibraryItem["type"] | "person"; id: number } | null {
  const [, type, id] = key.match(/^(show|movie|person)-(\d+)$/) ?? [];
  return type ? { type: type as LibraryItem["type"] | "person", id: Number(id) } : null;
}

export const findItem = (library: LibraryItem[] | undefined, key: string) => library?.find((item) => keyOf(item) === key);

/** Titles outside the library in the same shape, so every list and the details can show them. */
export function previewItem(title: Key & Pick<LibraryItem, "title" | "year" | "genres" | "posterUrl"> & Partial<LibraryItem>): LibraryItem {
  const { type, id, title: name, year, genres, posterUrl, status = null, backdropUrl = null, voteAverage = null } = title;
  return {
    type,
    id,
    title: name,
    year,
    genres,
    posterUrl,
    status,
    backdropUrl,
    voteAverage,
    rating: null,
    available: false,
    listedAt: null,
    lastWatchedAt: null,
    state: null,
    episodes: [],
    progress: null,
  };
}

/** The user's calendar day. Swedish dates happen to be written as YYYY-MM-DD. */
export const today = () => new Date().toLocaleDateString("sv");

/** A search covers the whole library, unless another tab was picked for it. */
const defaultsFor = (query: string): Filters => ({ ...NO_FILTERS, state: query.trim() ? "all" : NO_FILTERS.state });

export function readFilters(params: Pick<URLSearchParams, "get">): Filters {
  const entries = Object.entries(defaultsFor(params.get("q") ?? "")).map(([name, value]) => [name, params.get(name) ?? value]);
  return Object.fromEntries(entries);
}

export function writeFilters(filters: Filters): URLSearchParams {
  const defaults = defaultsFor(filters.q);
  return new URLSearchParams(Object.entries(filters).filter(([name, value]) => value !== defaults[name as FilterName]));
}

/** `except` leaves one filter out, so its choices can show how many titles each would give. */
export function filterItems(items: LibraryItem[], filters: Filters, except?: FilterName): LibraryItem[] {
  const query = filters.q.trim().toLocaleLowerCase();
  const genres = filters.genre.split(",").filter(Boolean);
  return items.filter(
    (item) =>
      (except === "type" || !filters.type || item.type === filters.type) &&
      (except === "state" || filters.state === "all" || isIn(item, filters.state)) &&
      (!query || item.title.toLocaleLowerCase().includes(query)) &&
      (!filters.status || hasStatus(item, filters.status)) &&
      (!filters.available || item.available === (filters.available === "yes")) &&
      (!genres.length || genres.some((genre) => item.genres.includes(genre))) &&
      (!filters.from || (item.year ?? 0) >= Number(filters.from)) &&
      (!filters.to || (item.year ?? Infinity) <= Number(filters.to)) &&
      (!filters.rating || (item.rating ?? 0) >= Number(filters.rating)),
  );
}

/** Movies can be on the watchlist again after they were watched, then they count as both. */
export const isIn = (item: LibraryItem, state: string) => (state === "watchlist" ? item.listedAt !== null : item.state === state);

/** Running or ended is about shows. One the user canceled is neither, whatever TMDB says. */
function hasStatus(item: LibraryItem, status: string): boolean {
  if (item.type !== "show" || item.progress?.hidden) return false;
  return (status === "running" ? RUNNING : ENDED).includes(item.status ?? "");
}

export const isEnded = (item: LibraryItem) => ENDED.includes(item.status ?? "");

export const defaultDirection = (sort: string) => (sort === "title" ? "asc" : "desc");

export function sortItems(items: LibraryItem[], { sort, dir }: Pick<Filters, "sort" | "dir">, language: string): LibraryItem[] {
  const collator = new Intl.Collator(language, { numeric: true, sensitivity: "base" });
  const sign = (dir || defaultDirection(sort)) === "asc" ? 1 : -1;
  // Where the first value is the same or missing for both, the next one decides.
  const values: Record<string, ((item: LibraryItem) => string | number | null)[]> = {
    watched: [(item) => item.lastWatchedAt],
    added: [(item) => item.listedAt],
    year: [(item) => item.year],
    // The own rating first, then TMDB's, which is 0 for titles nobody has rated yet.
    rating: [(item) => item.rating, (item) => item.voteAverage || null],
  };
  return [...items].sort((a, b) => {
    const byTitle = collator.compare(a.title, b.title);
    if (!values[sort]) return byTitle * sign;
    for (const value of values[sort]) {
      const left = value(a),
        right = value(b);
      if (left === right) continue;
      // Titles without a value stay at the end in both directions.
      if (left === null) return 1;
      if (right === null) return -1;
      return (left < right ? -1 : 1) * sign;
    }
    return byTitle;
  });
}

/** The heading a title is listed under when sorted by title. */
export function initialOf(title: string): string {
  const letter = title.normalize("NFD").charAt(0).toUpperCase();
  return /[A-Z]/.test(letter) ? letter : "0-9";
}
