import { api } from "./client";
import type { SearchResult } from "./search";

export type WatchProvider = { id: number; name: string; logoUrl: string | null };

export type WatchProviders = {
  link: string | null;
  flatrate: WatchProvider[];
  /** Free and ad-supported offers, merged. */
  free: WatchProvider[];
  rent: WatchProvider[];
  buy: WatchProvider[];
};

export type Keyword = { id: number; name: string };

export type TmdbCollectionDetail = {
  id: number;
  name: string;
  posterUrl: string | null;
  backdropUrl: string | null;
  parts: SearchResult[];
};

export function fetchShowWatchProviders(showId: number): Promise<WatchProviders | null> {
  return api.get<WatchProviders | null>(`/shows/${showId}/watch-providers`);
}

export function fetchMovieWatchProviders(movieId: number): Promise<WatchProviders | null> {
  return api.get<WatchProviders | null>(`/movies/${movieId}/watch-providers`);
}

export function fetchShowKeywords(showId: number): Promise<Keyword[]> {
  return api.get<Keyword[]>(`/shows/${showId}/keywords`);
}

export function fetchMovieKeywords(movieId: number): Promise<Keyword[]> {
  return api.get<Keyword[]>(`/movies/${movieId}/keywords`);
}

export function fetchCollection(collectionId: number): Promise<TmdbCollectionDetail> {
  return api.get<TmdbCollectionDetail>(`/collections/${collectionId}`);
}
