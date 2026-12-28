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

test("recommendations are fetched at the same time, those of the best rated title come first", async ({ request }) => {
  const movies = Object.fromEntries([11, 12, 13, 14, 15].map((id) => [id, { id, name: `Movie ${id}` }]));
  await tmdb({ movies });
  for (const id of [11, 12, 13, 14, 15]) await request.post("watchlist", { data: { itemType: "movie", id } });
  sql("INSERT INTO ratings (item_type, tmdb_id, rating, rated_at) VALUES ('movie', 11, 8, NOW()), ('movie', 12, 10, NOW()), ('movie', 13, 8, NOW()), ('movie', 14, 8, NOW()), ('movie', 15, 8, NOW())");

  await tmdb({ delay: 400 });
  const start = Date.now();
  const answer = await request.get("recommendations/movies");
  // One after the other they would take 2 seconds.
  expect(Date.now() - start).toBeLessThan(1500);
  // Recommended because of 12, which therefore is only named by the others.
  expect((await answer.json()).map((movie: { id: number }) => movie.id)).toEqual([11, 13, 14, 15, 12]);

  await tmdb({ delay: 0, fail: "/movie/13/recommendations" });
  expect((await request.get("recommendations/movies")).status()).toBe(502);
});
