import { execFileSync } from "node:child_process";
import { rmSync, writeFileSync } from "node:fs";
import { fileURLToPath } from "node:url";
import { type APIRequestContext, expect, test as base } from "@playwright/test";

type Episode = { date: string | null; title?: string };
type Show = { id: number; name: string; status?: string; seasons: Record<number, Episode[]> };
type Movie = { id: number; name: string; vote?: number; votes?: number; leadsTo?: number[] };

const TMDB = "http://127.0.0.1:8092/control";
const CONFIG = fileURLToPath(new URL(".tmp/config.json", import.meta.url));
const TABLES = [
  "collection_items", "episode_watches", "login_attempts", "movies", "notes", "ratings", "show_progress", "shows",
  "streaming_items", "sync_state", "watchlist_items",
];

/** Runs a statement in the test database and returns the lines of the result. */
export function sql(statement: string): string[] {
  const args = ["-h127.0.0.1", "-P3399", "-uroot", "watchbaer_test", "-N", "-B", "-e", statement];
  return execFileSync("mysql", args, { encoding: "utf-8" }).split("\n").filter(Boolean);
}

/** Changes what the stand-in for TMDB knows. `fail`: paths matching this pattern answer with an error. `delay`: milliseconds before each answer. */
export async function tmdb(change: { shows?: Record<number, Show>; movies?: Record<number, Movie>; fail?: string | null; delay?: number }): Promise<void> {
  await fetch(TMDB, { method: "POST", body: JSON.stringify(change) });
}

/** The paths requested from TMDB since the last tmdb() call. */
export const tmdbRequests = async (): Promise<string[]> => (await fetch(TMDB)).json();

/** Overrides values in config.php until the end of the test. */
export const configure = (changes: { timezone?: string; passwordChanged?: boolean }) => writeFileSync(CONFIG, JSON.stringify(changes));

export const aired = (count: number): Episode[] => Array.from({ length: count }, (_, index) => ({ date: `2020-01-0${index + 1}` }));

export const SHOW: Show = { id: 1, name: "Test Show", seasons: { 1: aired(3), 2: aired(2) } };
export const MOVIE: Movie = { id: 5, name: "Test Movie" };

export async function login(request: APIRequestContext, password = "test") {
  return request.post("/api/auth/login", { data: { password } });
}

/** What GET /library says about the show. */
export async function showInLibrary(request: APIRequestContext) {
  const library = await (await request.get("/api/library")).json();
  return library.find((item: { type: string; id: number }) => item.type === "show" && item.id === SHOW.id);
}

export const test = base.extend<{ reset: void }>({
  reset: [
    async ({}, use) => {
      sql(["SET FOREIGN_KEY_CHECKS = 0", ...TABLES.map((table) => `DELETE FROM ${table}`), "REPLACE INTO app_settings (id, language) VALUES (1, 'de')"].join(";"));
      rmSync(CONFIG, { force: true });
      await tmdb({ shows: { 1: SHOW }, movies: { 5: MOVIE }, fail: null, delay: 0 });
      await use();
    },
    { auto: true },
  ],
});

export { expect };
