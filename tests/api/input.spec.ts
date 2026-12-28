import { spawnSync } from "node:child_process";
import { fileURLToPath } from "node:url";
import { expect, login, SHOW, sql, test } from "../helpers.ts";

test.beforeEach(async ({ request }) => {
  await login(request);
  await request.post("watchlist", { data: { itemType: "show", id: SHOW.id } });
});

const INVALID: [string, unknown][] = [
  ["watch/episodes", "5"],
  ["watch/episodes", "{broken"],
  ["watch/episodes", { showId: 1, episodes: ["x"] }],
  ["watch/episodes", { showId: 1, episodes: [{ season: 1 }] }],
  ["watch/episodes", { showId: 1, episodes: [{ season: 1, number: 70000 }] }],
  ["watch/episodes", { showId: 1, episodes: [{ season: 99, number: 7 }] }],
  ["watch/episode", { showId: 1, season: 1, number: 99 }],
  ["watch/season", { showId: 1, season: 99 }],
  ["collection/season", { showId: 1, season: 99 }],
  ["watch/movie", { movieId: 99999999999 }],
  ["watch/movie", { movieId: 5, watchedAt: "2021-02-31 10:00:00" }],
  ["watch/movie", { movieId: 5, watchedAt: "2999-01-01 10:00:00" }],
  ["unwatch/movie", {}],
  ["rate", { itemType: "show", id: 1, rating: 11 }],
  ["rate", { itemType: ["show"], id: 1, rating: 5 }],
  ["note", { itemType: "show", id: 1, note: "ä".repeat(40_000) }],
  ["note", { itemType: "show", id: 1, note: ["x"] }],
  ["settings", { language: ["de"] }],
  ["auth/login", { password: ["test"] }],
];

for (const [path, data] of INVALID) {
  test(`${path} refuses ${JSON.stringify(data).slice(0, 60)}`, async ({ request }) => {
    const body = typeof data === "string" ? data : JSON.stringify(data);
    const response = await request.post(path, { data: Buffer.from(body), headers: { "Content-Type": "application/json" } });
    expect(response.status()).toBe(400);
    expect((await response.json()).error).toBeTruthy();
    expect(sql("SELECT * FROM episode_watches")).toHaveLength(0);
  });
}

test("ignores query parameters that are lists", async ({ request }) => {
  for (const path of ["search?q[]=x", "shows?genres[]=x&sort[]=y&search[]=z", "genres?view[]=x"]) {
    expect((await request.get(path)).status(), path).toBe(200);
  }
});

test("PHP warnings are logged, never sent", () => {
  const bootstrap = fileURLToPath(new URL("../../backend/bootstrap.php", import.meta.url));
  const code = 'require $argv[1]; echo "before "; echo $missing; echo "after";';
  const result = spawnSync("php", ["-d", "display_errors=1", "-d", "log_errors=0", "-r", code, "--", bootstrap], { encoding: "utf-8" });
  expect(result.stdout).toBe("before after");
  expect(result.stderr).toContain("Undefined variable $missing");
});

test("sends security headers and hides the PHP version", async ({ request }) => {
  const headers = (await request.get("library")).headers();
  expect(headers["x-content-type-options"]).toBe("nosniff");
  expect(headers["content-security-policy"]).toContain("frame-ancestors 'none'");
  expect(headers["x-powered-by"]).toBeUndefined();
});

test("every list and detail route answers", async ({ request }) => {
  await request.post("watchlist", { data: { itemType: "movie", id: 5 } });
  await request.post("rate", { data: { itemType: "show", id: 1, rating: 9 } });
  await request.post("note", { data: { itemType: "show", id: 1, note: "Note" } });
  const paths = [
    "shows", "shows?progress=waiting&available=yes&genres=drama&year_min=2000&rating_min=1&search=test", "shows?view=watchlist&sort=listed",
    "shows/1", "shows/1/cast", "shows/1/keywords", "shows/1/watch-providers", "movies?view=watchlist", "movies/5", "movies/5/related",
    "genres?type=movies", "genres", "recommendations/shows", "recommendations/movies", "popular/movies", "people/1/credits",
    "watch-providers", "sync/status", "settings", "continue-watching?sort=waiting", "collections/1",
  ];
  for (const path of paths) {
    const response = await request.get(path);
    expect(response.status(), `${path}: ${await response.text()}`).toBeLessThan(500);
    await response.json();
  }
});
