import { type Query, QueryCache, QueryClient, queryOptions } from "@tanstack/svelte-query";
import { createAsyncStoragePersister } from "@tanstack/query-async-storage-persister";
import { del, get, set } from "idb-keyval";
import { version } from "$app/env";
import { expired } from "../session.svelte.ts";
import { api, ApiError } from "./client.ts";
import { enqueue } from "./queue.ts";
import type { LibraryItem, Season, Session, Settings, TitleDetail } from "./types.ts";

const CACHE_LIFETIME = 1000 * 60 * 60 * 24 * 30;

export const sessionQuery = queryOptions({
  queryKey: ["session"],
  queryFn: () => api.get<Session>("/auth/session"),
});

export const settingsQuery = queryOptions({
  queryKey: ["settings"],
  queryFn: () => api.get<Settings>("/settings"),
});

export const libraryQuery = queryOptions({
  queryKey: ["library"],
  queryFn: () => api.get<LibraryItem[]>("/library"),
});

/** Everything the detail view needs in one piece, so it appears at once instead of bit by bit. */
export const titleQuery = (type: LibraryItem["type"], id: number) =>
  queryOptions({
    queryKey: ["title", type, id],
    queryFn: () => (type === "show" ? loadShow(id) : loadMovie(id)),
  });

async function loadMovie(id: number): Promise<TitleDetail> {
  const movie = await api.get<TitleDetail>(`/movies/${id}`);
  return { ...movie, collectedSeasons: [], seasons: [] };
}

async function loadShow(id: number): Promise<TitleDetail> {
  type Progress = { number: number; episodes: { number: number; completed: boolean }[] };
  type Shape = Omit<Season, "episodes"> & { episodes: { number: number; title: string | null }[] };
  const loading = api.get<TitleDetail>(`/shows/${id}`);
  // Outside the library there is nothing to tick, and the seasons would cost extra TMDB requests.
  const known = queryClient.getQueryData(libraryQuery.queryKey)?.some((item) => item.type === "show" && item.id === id);
  if (!known) {
    const preview = await loading;
    if (!preview.inLibrary) return { ...preview, collectedSeasons: [], seasons: [] };
  }
  const [show, shape, progress] = await Promise.all([
    loading,
    api.get<Shape[]>(`/shows/${id}/season-shape`),
    api.get<Progress[]>(`/shows/${id}/progress`),
  ]);
  const watched = new Set(
    progress.flatMap((season) => season.episodes.filter((episode) => episode.completed).map(({ number }) => `${season.number}-${number}`)),
  );
  const seasons = shape.map((season) => ({
    ...season,
    episodes: season.episodes.map((episode) => ({ ...episode, watched: watched.has(`${season.number}-${episode.number}`) })),
  }));
  return { ...show, seasons };
}

export const isLoggedOut = (error: unknown) => error instanceof ApiError && error.status === 401;

/** `changeLost`: the login page then says that the last change was not saved. */
export function showLogin(changeLost = false): void {
  if (changeLost) expired.changeLost = true;
  queryClient.setQueryData(sessionQuery.queryKey, { authenticated: false });
}

export const queryClient = new QueryClient({
  queryCache: new QueryCache({
    // The session can end at any time (host restart, cookie gone). The layout then shows the login.
    onError(error) {
      if (isLoggedOut(error)) showLogin();
    },
  }),
  defaultOptions: {
    queries: {
      // Always shows the cached state at once and refreshes behind it, on focus at most twice a minute.
      staleTime: 1000 * 30,
      gcTime: CACHE_LIFETIME,
      // Without a connection queries would wait silently. This way they fail and say why.
      networkMode: "always",
      refetchOnReconnect: true,
      retry: (count, error) => !(error instanceof ApiError) && count < 2,
    },
  },
});

const OWN = ["session", "settings", "library", "title"];
const isOwn = (query: Query) => OWN.includes(String(query.queryKey[0]));

export const persistOptions = {
  persister: createAsyncStoragePersister({
    key: "watchbaer",
    // Without IndexedDB (some private modes) the app still works, just without a warm start.
    storage: {
      getItem: (key) => get<string>(key).catch(() => undefined),
      setItem: (key, value: string) => set(key, value).catch(() => undefined),
      removeItem: (key) => del(key).catch(() => undefined),
    },
  }),
  maxAge: CACHE_LIFETIME,
  // A new release may expect other fields, so it starts with a fresh cache.
  buster: version,
  dehydrateOptions: {
    // The default only keeps queries whose last fetch succeeded, so opening the app once without
    // a connection would throw the whole cache away.
    // What TMDB delivers live stays out, it would only bloat the storage.
    shouldDehydrateQuery: (query: Query) => query.state.data !== undefined && isOwn(query),
  },
};

export async function login(password: string): Promise<void> {
  await api.post("/auth/login", { password });
  expired.changeLost = false;
  queryClient.setQueryData(sessionQuery.queryKey, { authenticated: true });
}

export async function logout(): Promise<void> {
  await api.post("/auth/logout");
  queryClient.clear();
  await persistOptions.persister.removeClient();
  // A full reload is the simplest guarantee that nothing personal stays in memory.
  location.reload();
}

export async function saveSettings(change: Partial<Pick<Settings, "language" | "theme" | "streamingProviders">>): Promise<void> {
  const before = queryClient.getQueryData(settingsQuery.queryKey);
  await queryClient.cancelQueries(settingsQuery);
  queryClient.setQueryData(settingsQuery.queryKey, (old) => old && { ...old, ...change });
  try {
    await enqueue(() => api.post("/settings", change));
  } catch (error) {
    queryClient.setQueryData(settingsQuery.queryKey, before);
    if (isLoggedOut(error)) showLogin(true);
    throw error;
  }
  if (!change.language) return;
  // Titles change with the language. Missing translations are fetched by the full sync, which may
  // take a while, so what is already there shows up first.
  queryClient.removeQueries({ predicate: (query) => !["session", "settings", "library"].includes(String(query.queryKey[0])) });
  await queryClient.invalidateQueries(libraryQuery);
  await api.post("/sync/full");
  queryClient.invalidateQueries({ queryKey: ["title"] });
  await queryClient.invalidateQueries(libraryQuery);
}
