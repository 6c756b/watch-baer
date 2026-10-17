import { api } from "./client";

export type ShowListItem = {
  id: number;
  slug: string;
  title: string;
  year: number | null;
  overview: string;
  status: string | null;
  network: string | null;
  runtime: number | null;
  genres: string[];
  posterUrl: string | null;
  backdropUrl: string | null;
  airedEpisodes: number | null;
  certification: string | null;
  imdbId: string | null;
  voteAverage: number | null;
  voteCount: number | null;
  rating: number | null;
  onWatchlist: boolean;
  /** Manually flagged "I can watch this via streaming". */
  streaming: boolean;
  collectedSeasons: number[];
  note: string | null;
  inLibrary: boolean;
  progress: {
    aired: number;
    completed: number;
    lastWatchedAt: string | null;
    hidden: boolean;
    lastEpisode: { season: number; number: number } | null;
    nextEpisode: { season: number; number: number; title: string | null; firstAired: string | null } | null;
  } | null;
};

export type MovieListItem = {
  id: number;
  slug: string;
  title: string;
  year: number | null;
  overview: string;
  status: string | null;
  genres: string[];
  posterUrl: string | null;
  backdropUrl: string | null;
  runtime: number | null;
  released: string | null;
  certification: string | null;
  imdbId: string | null;
  voteAverage: number | null;
  voteCount: number | null;
  tmdbCollection: { id: number; name: string; posterUrl: string | null; backdropUrl: string | null } | null;
  rating: number | null;
  watchedAt: string | null;
  onWatchlist: boolean;
  inCollection: boolean;
  /** Manually flagged "I can watch this via streaming". */
  streaming: boolean;
  note: string | null;
  inLibrary: boolean;
};

/** Slim list-grid shapes (GET /shows, /movies): only what a card renders. The full
 *  ShowListItem/MovieListItem only comes from the detail endpoints. */
export type ShowCardItem = Pick<ShowListItem, "id" | "title" | "year" | "status" | "genres" | "posterUrl" | "rating" | "streaming" | "collectedSeasons"> & {
  progress: { aired: number; completed: number; hidden: boolean } | null;
};

export type MovieCardItem = Pick<MovieListItem, "id" | "title" | "year" | "status" | "genres" | "posterUrl" | "rating" | "streaming" | "inCollection">;

export type LibraryFilters = {
  genres?: string[];
  statuses?: string[];
  yearMin?: number;
  yearMax?: number;
  ratingMin?: number;
  search?: string;
  sort?: string;
  dir?: "asc" | "desc" | "";
  /** Base set: the watchlist, watched (movies only) or everything. */
  view?: ListView;
  /** Shows only: where the user is with the show, see ShowRepository::PROGRESS_CONDITIONS. */
  progress?: ProgressFilter;
  /** Owned or flagged as streamable ("yes") vs. neither ("no"). */
  available?: AvailableFilter;
};

export type ListView = "watchlist" | "watched" | "all";
export type ProgressFilter = "waiting" | "done";
export type AvailableFilter = "yes" | "no";

function toQuery(filters: LibraryFilters): string {
  const params = new URLSearchParams();
  if (filters.genres?.length) params.set("genres", filters.genres.join(","));
  if (filters.statuses?.length) params.set("statuses", filters.statuses.join(","));
  if (filters.yearMin) params.set("year_min", String(filters.yearMin));
  if (filters.yearMax) params.set("year_max", String(filters.yearMax));
  if (filters.ratingMin) params.set("rating_min", String(filters.ratingMin));
  if (filters.search) params.set("search", filters.search);
  if (filters.sort) params.set("sort", filters.sort);
  if (filters.dir) params.set("dir", filters.dir);
  if (filters.view) params.set("view", filters.view);
  if (filters.progress) params.set("progress", filters.progress);
  if (filters.available) params.set("available", filters.available);
  const qs = params.toString();
  return qs ? `?${qs}` : "";
}

export function fetchShows(filters: LibraryFilters): Promise<ShowCardItem[]> {
  return api.get<ShowCardItem[]>(`/shows${toQuery(filters)}`);
}

export function fetchMovies(filters: LibraryFilters): Promise<MovieCardItem[]> {
  return api.get<MovieCardItem[]>(`/movies${toQuery(filters)}`);
}

export function fetchShowDetail(id: number): Promise<ShowListItem> {
  return api.get<ShowListItem>(`/shows/${id}`);
}

/** Re-fetches the show's TMDB metadata if it's older than a day (no-op otherwise, and for
 *  shows not in the library). `refreshed` tells the caller whether reloading is worthwhile. */
export function refreshShow(id: number): Promise<{ refreshed: boolean }> {
  return api.post(`/shows/${id}/refresh`);
}

export function hideShow(id: number): Promise<void> {
  return api.post(`/shows/${id}/hide`);
}

export function unhideShow(id: number): Promise<void> {
  return api.post(`/shows/${id}/unhide`);
}

export function fetchMovieDetail(id: number): Promise<MovieListItem> {
  return api.get<MovieListItem>(`/movies/${id}`);
}

/** Movie counterpart of refreshShow(). */
export function refreshMovie(id: number): Promise<{ refreshed: boolean }> {
  return api.post(`/movies/${id}/refresh`);
}

export function markMovieWatched(movieId: number): Promise<void> {
  return api.post("/watch/movie", { movieId });
}

export function fetchGenres(type: "shows" | "movies", view: ListView = "all"): Promise<string[]> {
  return api.get<string[]>(`/genres?type=${type}&view=${view}`);
}
