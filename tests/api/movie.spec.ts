import { expect, login, MOVIE, sql, test } from "../helpers.ts";

test("a movie can be marked as not watched, and gets its date back", async ({ request }) => {
  await login(request);
  const movie = async () => (await (await request.get("library")).json()).find((item: { type: string }) => item.type === "movie");
  const watchedAt = "2021-05-05 10:00:00";

  expect((await request.post("watch/movie", { data: { movieId: MOVIE.id, watchedAt } })).status()).toBe(204);
  expect(await movie()).toMatchObject({ state: "done", lastWatchedAt: watchedAt, listedAt: null });

  expect((await request.post("unwatch/movie", { data: { movieId: MOVIE.id } })).status()).toBe(204);
  expect(await movie()).toMatchObject({ state: "watchlist", lastWatchedAt: null });
  expect((await movie()).listedAt).not.toBeNull();

  await request.post("watch/movie", { data: { movieId: MOVIE.id, watchedAt } });
  expect(await movie()).toMatchObject({ state: "done", lastWatchedAt: watchedAt, listedAt: null });
});

test("unwatching something that was never watched changes nothing", async ({ request }) => {
  await login(request);
  for (const movieId of [MOVIE.id, 999]) expect((await request.post("unwatch/movie", { data: { movieId } })).status()).toBe(204);
  expect(sql("SELECT * FROM watchlist_items")).toHaveLength(0);
});
