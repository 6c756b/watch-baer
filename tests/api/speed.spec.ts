import { expect, login, MOVIE, sql, test, tmdb } from "../helpers.ts";

test.beforeEach(({ request }) => login(request).then());

test("an unchanged library is not sent again", async ({ request }) => {
  await request.post("watchlist", { data: { itemType: "movie", id: MOVIE.id } });
  const first = await request.get("library");
  const tag = first.headers()["etag"];
  expect(first.headers()["cache-control"]).toBe("private, no-cache");
  expect(await first.json()).toHaveLength(1);

  // Apache changes the tag like this when it compresses the answer.
  for (const known of [tag, tag.replace(/"$/, '-gzip"')]) {
    const again = await request.get("library", { headers: { "If-None-Match": known } });
    expect(again.status()).toBe(304);
    expect(await again.text()).toBe("");
  }

  await request.post("watch/movie", { data: { movieId: MOVIE.id } });
  const changed = await request.get("library", { headers: { "If-None-Match": tag } });
  expect(changed.status()).toBe(200);
  expect(changed.headers()["etag"]).not.toBe(tag);

  await request.post("auth/logout");
  expect((await request.get("library", { headers: { "If-None-Match": changed.headers()["etag"] } })).status()).toBe(401);
});

test("recommendations are fetched at the same time and start from the own ratings", async ({ request }) => {
  const good = { vote: 8 };
  const movies = {
    11: { id: 11, name: "Rated 10", leadsTo: [22, 21, 24, 25, 26, 27, 12] },
    12: { id: 12, name: "Rated 8", leadsTo: [21], ...good },
    13: { id: 13, name: "Rated 7", leadsTo: [23, 21] },
    14: { id: 14, name: "Rated 6", leadsTo: [28] },
    21: { id: 21, name: "Goes with all three", ...good },
    22: { id: 22, name: "Goes with the best", ...good },
    23: { id: 23, name: "Goes with the last", ...good },
    24: { id: 24, name: "Bad", vote: 6.4 },
    25: { id: 25, name: "Obscure", vote: 9, votes: 99 },
    26: { id: 26, name: "On the watchlist", ...good },
    27: { id: 27, name: "Watched", ...good },
    28: { id: 28, name: "Goes with a mediocre one", ...good },
  };
  await tmdb({ movies });
  for (const id of [11, 12, 13, 14, 26, 27]) await request.post("watchlist", { data: { itemType: "movie", id } });
  sql("UPDATE movies SET watched_at = NOW() WHERE tmdb_id = 27; DELETE FROM watchlist_items WHERE item_tmdb_id <> 26");
  sql("INSERT INTO ratings (item_type, tmdb_id, rating, rated_at) VALUES ('movie', 11, 10, NOW()), ('movie', 12, 8, NOW()), ('movie', 13, 7, NOW()), ('movie', 14, 6, NOW())");

  await tmdb({ delay: 400 });
  const start = Date.now();
  const answer = await (await request.get("recommendations/movies")).json();
  // One after the other they would take 1.2 seconds.
  expect(Date.now() - start).toBeLessThan(1000);
  expect(answer.map((movie: { id: number; because: number[] }) => [movie.id, movie.because])).toEqual([
    [21, [11, 12]],
    [22, [11]],
    [23, [13]],
  ]);

  await tmdb({ delay: 0, fail: "/movie/13/recommendations" });
  expect((await request.get("recommendations/movies")).status()).toBe(502);
});
