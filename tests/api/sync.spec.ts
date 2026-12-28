import type { APIRequestContext } from "@playwright/test";
import { aired, expect, login, MOVIE, SHOW, showInLibrary, sql, test, tmdb, tmdbRequests } from "../helpers.ts";

const watch = (request: APIRequestContext, episodes: { season: number; number: number }[]) =>
  request.post("watch/episodes", { data: { showId: SHOW.id, episodes } });
const outdate = () => sql("UPDATE shows SET synced_at = UTC_TIMESTAMP() - INTERVAL 2 DAY");

test.beforeEach(async ({ request }) => {
  await login(request);
  expect((await request.post("watchlist", { data: { itemType: "show", id: SHOW.id } })).status()).toBe(204);
});

test("counts the progress and finds the next episode", async ({ request }) => {
  expect((await showInLibrary(request)).state).toBe("watchlist");
  await watch(request, [{ season: 1, number: 1 }, { season: 1, number: 2 }]);
  const show = await showInLibrary(request);
  expect(show.progress).toMatchObject({ aired: 5, completed: 2, open: 3, nextEpisode: { season: 1, number: 3, title: "Episode 3" } });
  expect(show.state).toBe("watching");
  expect(show.listedAt).toBeNull();
});

test("ticking an episode includes the earlier ones of its season", async ({ request }) => {
  await request.post("watch/episode", { data: { showId: SHOW.id, season: 1, number: 2 } });
  expect((await showInLibrary(request)).progress.completed).toBe(2);
});

test("unticking the last watched episode puts the show back on the watchlist", async ({ request }) => {
  await watch(request, [{ season: 1, number: 1 }]);
  await request.post("unwatch/episode", { data: { showId: SHOW.id, season: 1, number: 1 } });
  expect(await showInLibrary(request)).toMatchObject({ state: "watchlist", progress: { completed: 0 } });
});

test("a tick keeps the date of episodes that were already watched", async ({ request }) => {
  await watch(request, [{ season: 1, number: 1 }]);
  sql("UPDATE episode_watches SET watched_at = '2021-05-05 10:00:00'");
  await request.post("watch/season", { data: { showId: SHOW.id, season: 1 } });
  const dates = sql("SELECT watched_at FROM episode_watches ORDER BY episode_number");
  expect(dates).toHaveLength(3);
  expect(dates[0]).toBe("2021-05-05 10:00:00");
});

test("several seasons are saved completely or not at all", async ({ request }) => {
  expect((await watch(request, [{ season: 1, number: 1 }, { season: 2, number: 9 }])).status()).toBe(400);
  expect(sql("SELECT * FROM episode_watches")).toHaveLength(0);
});

for (const fail of ["/season/", "/season/1$", "/season/3$"]) {
  test(`new episodes while TMDB fails for ${fail} keep the progress`, async ({ request }) => {
    await watch(request, [1, 2, 3].map((number) => ({ season: 1, number })));
    const before = await showInLibrary(request);

    await tmdb({ shows: { 1: { ...SHOW, seasons: { 1: aired(4), 2: aired(2), 3: aired(1) } } }, fail });
    outdate();
    expect((await request.post("shows/1/refresh")).status()).toBe(502);
    expect(await (await request.post("sync/full")).json()).toMatchObject({ shows: 0, skipped: 1 });
    expect(await showInLibrary(request)).toEqual(before);

    await tmdb({ fail: null });
    expect(await (await request.post("shows/1/refresh")).json()).toEqual({ refreshed: true });
    expect((await showInLibrary(request)).progress).toMatchObject({ aired: 7, completed: 3 });
  });
}

test("a show broken by an older version repairs itself", async ({ request }) => {
  await watch(request, [{ season: 1, number: 1 }]);
  sql(`UPDATE shows SET season_structure = '{"airedEpisodes":5,"seasons":[]}', synced_at = UTC_TIMESTAMP() - INTERVAL 2 DAY`);
  sql("UPDATE show_progress SET aired = 0, completed = 0");
  await request.post("shows/1/refresh");
  expect(await showInLibrary(request)).toMatchObject({ state: "watching", progress: { aired: 5, completed: 1 } });
});

test("a refresh takes over new air dates and titles", async ({ request }) => {
  await tmdb({ shows: { 1: { ...SHOW, seasons: { 1: aired(3), 2: [{ date: null }, { date: null }], 3: aired(1) } } } });
  await request.post("sync/full");
  await watch(request, [1, 2, 3].map((number) => ({ season: 1, number })));
  expect((await showInLibrary(request)).state).toBe("waiting");

  // Season 2 is not the latest one, only its missing dates make it worth asking again.
  await tmdb({ shows: { 1: { ...SHOW, seasons: { 1: aired(3), 2: [{ date: "2021-01-01", title: "Real Title" }, { date: null }], 3: aired(1) } } } });
  outdate();
  await request.post("shows/1/refresh");
  expect(await showInLibrary(request)).toMatchObject({
    state: "watching",
    progress: { nextEpisode: { season: 2, number: 1, title: "Real Title", firstAired: "2021-01-01 00:00:00" } },
  });
  expect((await tmdbRequests()).filter((path) => path.includes("/season/")).sort()).toEqual(["/tv/1/season/2", "/tv/1/season/3"]);
});

test("a full sync also corrects old seasons", async ({ request }) => {
  await tmdb({ shows: { 1: { ...SHOW, seasons: { 1: [{ date: "2019-12-31", title: "Corrected" }, ...aired(2)], 2: aired(2) } } } });
  await request.post("sync/full");
  expect((await showInLibrary(request)).episodes[0]).toEqual([1, 1, "2019-12-31"]);
  expect((await (await request.get("shows/1/season-shape")).json())[0].episodes[0].title).toBe("Corrected");
});

test("known titles can be changed while TMDB is down", async ({ request }) => {
  await request.post("watchlist", { data: { itemType: "movie", id: MOVIE.id } });
  await tmdb({ fail: "." });
  const actions = [
    request.post("watchlist", { data: { itemType: "show", id: SHOW.id } }),
    request.post("watch/movie", { data: { movieId: MOVIE.id } }),
    request.post("streaming", { data: { itemType: "show", id: SHOW.id } }),
    request.post("collection/season", { data: { showId: SHOW.id, season: 1 } }),
    watch(request, [{ season: 1, number: 1 }]),
  ];
  for (const response of await Promise.all(actions)) expect(response.ok(), response.url()).toBe(true);
  expect(await tmdbRequests()).toEqual([]);
});

test("a TMDB outage is reported, an unknown title is not an outage", async ({ request }) => {
  expect((await request.get("shows/999")).status()).toBe(404);
  await tmdb({ fail: "." });
  for (const path of ["search?q=test", "shows/999", "movies/999", "shows/1/related", "trending/shows", "people/1"]) {
    const response = await request.get(path);
    expect(response.status(), path).toBe(502);
    expect(await response.json(), path).toEqual({ error: "tmdb_unavailable" });
  }
  // Works from the cache.
  for (const path of ["shows/1", "shows/1/season-shape", "shows/1/progress", "library"]) expect((await request.get(path)).status(), path).toBe(200);
});
