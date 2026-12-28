import { queryOptions } from "@tanstack/svelte-query";
import { api } from "./client.ts";
import type { CastMember, LibraryItem, Offers, Person, Provider, TitleResult } from "./types.ts";

// All of this comes live from TMDB and rarely changes, so it is kept for a while but not stored
// on the device (see persistOptions).
const HOUR = 1000 * 60 * 60;
const slow = { staleTime: 12 * HOUR, gcTime: 24 * HOUR };

type Type = LibraryItem["type"];

export const LISTS = ["recommendedShows", "recommendedMovies", "trendingShows", "popularMovies"] as const;
export type ListName = (typeof LISTS)[number];
const LIST_PATHS: Record<ListName, string> = {
  recommendedShows: "/recommendations/shows",
  recommendedMovies: "/recommendations/movies",
  trendingShows: "/trending/shows",
  popularMovies: "/popular/movies",
};

// Everything under "titles" is a list of results, so knownResult() can look through all of them.
export const listQuery = (name: ListName) =>
  queryOptions({ ...slow, queryKey: ["titles", "list", name], queryFn: () => api.get<TitleResult[]>(LIST_PATHS[name]) });

export const searchQuery = (query: string) =>
  queryOptions({
    ...slow,
    queryKey: ["titles", "search", query],
    queryFn: () => api.get<TitleResult[]>(`/search?q=${encodeURIComponent(query)}`),
  });

export const relatedQuery = (type: Type, id: number) =>
  queryOptions({ ...slow, queryKey: ["titles", "related", type, id], queryFn: () => api.get<TitleResult[]>(`/${type}s/${id}/related`) });

export const seriesQuery = (id: number) =>
  queryOptions({
    ...slow,
    queryKey: ["titles", "series", id],
    queryFn: async () => (await api.get<{ parts: TitleResult[] }>(`/collections/${id}`)).parts,
  });

export const creditsQuery = (id: number) =>
  queryOptions({ ...slow, queryKey: ["titles", "credits", id], queryFn: () => api.get<TitleResult[]>(`/people/${id}/credits`) });

export const castQuery = (type: Type, id: number) =>
  queryOptions({ ...slow, queryKey: ["extras", "cast", type, id], queryFn: () => api.get<CastMember[]>(`/${type}s/${id}/cast`) });

/** null: TMDB knows no offers in this country. */
export const offersQuery = (type: Type, id: number) =>
  queryOptions({
    ...slow,
    queryKey: ["extras", "offers", type, id],
    queryFn: () => api.get<Offers | null>(`/${type}s/${id}/watch-providers`),
  });

export const keywordsQuery = (type: Type, id: number) =>
  queryOptions({
    ...slow,
    queryKey: ["extras", "keywords", type, id],
    queryFn: () => api.get<{ id: number; name: string }[]>(`/${type}s/${id}/keywords`),
  });

export const personQuery = (id: number) =>
  queryOptions({ ...slow, queryKey: ["extras", "person", id], queryFn: () => api.get<Person>(`/people/${id}`) });

export const providersQuery = queryOptions({
  ...slow,
  queryKey: ["extras", "providers"],
  queryFn: () => api.get<Provider[]>("/watch-providers"),
});
