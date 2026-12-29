export type Theme = "light" | "dark";

export type Session = { authenticated: boolean };

export type Settings = {
  language: string;
  availableLanguages: { code: string; label: string }[];
  /** null follows the operating system. */
  theme: Theme | null;
  /** TMDB provider ids of the user's own subscriptions. */
  streamingProviders: number[];
};

export type LibraryState = "watchlist" | "watching" | "waiting" | "done";

export type LibraryItem = {
  type: "show" | "movie";
  id: number;
  title: string;
  year: number | null;
  status: string | null;
  genres: string[];
  posterUrl: string | null;
  backdropUrl: string | null;
  /** The user's own rating, 1 to 10. */
  rating: number | null;
  /** TMDB's average rating. */
  voteAverage: number | null;
  /** Owned or marked as streamable. */
  available: boolean;
  listedAt: string | null;
  lastWatchedAt: string | null;
  /** Decided by the backend, so both frontends agree. null: canceled or never started. */
  state: LibraryState | null;
  /** Every episode in order as [season, number, first aired]. Empty for movies. */
  episodes: [season: number, number: number, firstAired: string | null][];
  /** Shows only. */
  progress: {
    aired: number;
    completed: number;
    /** Aired but not watched yet, without announced episodes. */
    open: number;
    hidden: boolean;
    nextEpisode: { season: number; number: number; title: string | null; firstAired: string | null } | null;
  } | null;
};

export type EpisodeRef = { season: number; number: number };

export type Season = {
  number: number;
  overview: string | null;
  episodes: { number: number; title: string | null; watched: boolean }[];
};

/** What the detail view shows. The part shared with LibraryItem matters for titles that are not in
 *  the library, the backend fetches those live from TMDB. */
export type TitleDetail = Pick<LibraryItem, "title" | "year" | "status" | "genres" | "posterUrl" | "backdropUrl" | "voteAverage"> & {
  overview: string | null;
  /** Shows only. */
  network?: string | null;
  runtime: number | null;
  /** German age rating. */
  certification: string | null;
  imdbId: string | null;
  /** The user's private note. */
  note?: string | null;
  inLibrary: boolean;
  /** Marked by the user as "I can stream this". */
  streaming: boolean;
  /** Movies only. */
  inCollection?: boolean;
  /** Movies only: the series it is part of. */
  tmdbCollection?: { id: number; name: string } | null;
  /** Seasons the user owns, shows only. */
  collectedSeasons: number[];
  /** Empty for movies and for shows outside the library. */
  seasons: Season[];
};

/** A title as TMDB lists it, in the library or not. */
export type TitleResult = Pick<LibraryItem, "type" | "id" | "title" | "year" | "genres" | "posterUrl" | "voteAverage"> & {
  overview: string | null;
  /** Recommendations only: ids of the rated titles that led to it. */
  because?: number[];
};

export type CastMember = { personId: number; name: string; character: string; photoUrl: string | null };

export type Person = {
  id: number;
  name: string;
  biography: string | null;
  birthday: string | null;
  birthplace: string | null;
  photoUrl: string | null;
};

export type Provider = { id: number; name: string; logoUrl: string | null };

export type Offers = {
  /** JustWatch page on TMDB. */
  link: string | null;
  flatrate: Provider[];
  /** Free and ad-supported. */
  free: Provider[];
  rent: Provider[];
  buy: Provider[];
};

export type SyncResult = { shows: number; movies: number; skipped: number };
