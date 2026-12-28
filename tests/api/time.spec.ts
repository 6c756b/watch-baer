import { configure, expect, login, SHOW, showInLibrary, test, tmdb } from "../helpers.ts";

test("an episode is out once its day starts where the user lives", async ({ request }) => {
  // These two are 25 hours apart, so it is never the same day in both.
  const [ahead, behind] = ["Pacific/Kiritimati", "Pacific/Niue"];
  const today = new Date().toLocaleDateString("sv", { timeZone: ahead });
  await tmdb({ shows: { 1: { ...SHOW, seasons: { 1: [{ date: "2020-01-01" }, { date: today }] } } } });
  await login(request);
  await request.post("watchlist", { data: { itemType: "show", id: SHOW.id } });
  await request.post("watch/episode", { data: { showId: SHOW.id, season: 1, number: 1 } });

  configure({ timezone: ahead });
  expect(await showInLibrary(request)).toMatchObject({ state: "watching", progress: { open: 1 } });
  expect((await (await request.get("continue-watching")).json()).items).toHaveLength(1);

  configure({ timezone: behind });
  expect(await showInLibrary(request)).toMatchObject({ state: "waiting", progress: { open: 0 } });
  expect((await (await request.get("continue-watching")).json()).items).toHaveLength(0);
});
