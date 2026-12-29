import AxeBuilder from "@axe-core/playwright";
import type { Page } from "@playwright/test";
import { expect, login, MOVIE, SHOW, sql, test, tmdb } from "../helpers.ts";

const watched = () => sql("SELECT season_number, episode_number FROM episode_watches ORDER BY 1, 2");

let problems: string[];
test.beforeEach(async ({ page }) => {
  problems = [];
  page.on("pageerror", (error) => problems.push(error.message));
  // Violations of the content security policy only show up here.
  page.on("console", (message) => message.text().includes("Content Security Policy") && problems.push(message.text()));
  await login(page.request);
  await page.request.post("/api/watchlist", { data: { itemType: "show", id: SHOW.id } });
  await page.request.post("/api/watch/episode", { data: { showId: SHOW.id, season: 1, number: 1 } });
});
test.afterEach(() => expect(problems).toEqual([]));

const tick = (page: Page) => page.locator("main .list .check").first();

test("log in, tick an episode, undo it", async ({ page }) => {
  await page.request.post("/api/auth/logout");
  await page.goto("/");
  await page.getByLabel("Passwort").fill("test");
  await page.getByRole("button", { name: "Anmelden" }).click();

  const row = page.locator("main .list li").first();
  await expect(row).toContainText("Test Show");
  await expect(row).toContainText("S1 E2");
  await tick(page).click();
  await expect(row).toContainText("S1 E3");
  await expect.poll(watched).toEqual(["1\t1", "1\t2"]);

  await page.getByRole("button", { name: "Rückgängig" }).click();
  await expect(row).toContainText("S1 E2");
  await expect.poll(watched).toEqual(["1\t1"]);
});

test("an expired session says that the change was not saved", async ({ page }) => {
  await page.goto("/");
  await expect(tick(page)).toBeVisible();
  // Otherwise a request still on its way notices the missing session before the click does.
  await page.waitForLoadState("networkidle");
  await page.context().clearCookies();
  await tick(page).click();
  await expect(page.getByRole("alert")).toHaveText("Die Sitzung ist abgelaufen. Deine letzte Änderung wurde nicht gespeichert.");

  await page.getByLabel("Passwort").fill("test");
  await page.getByRole("button", { name: "Anmelden" }).click();
  await expect(page.locator("main .list li").first()).toContainText("S1 E2");
  expect(watched()).toEqual(["1\t1"]);
});

test("the search says when TMDB is down", async ({ page }) => {
  await tmdb({ fail: "/search/" });
  await page.goto("/");
  await expect(tick(page)).toBeVisible();
  await page.keyboard.press("/");
  await page.getByRole("dialog").getByRole("searchbox").fill("something");
  await expect(page.getByRole("dialog").getByRole("status")).toContainText("TMDB ist gerade nicht erreichbar.");
});

test("a movie: watched, undo, watched, not watched after all, undo", async ({ page }) => {
  await page.request.post("/api/collection", { data: { id: MOVIE.id } });
  const stored = () => sql("SELECT watched_at IS NOT NULL, (SELECT COUNT(*) FROM collection_items), (SELECT COUNT(*) FROM watchlist_items) FROM movies")[0];
  const undo = page.getByRole("button", { name: "Rückgängig" });
  await page.goto(`/library?open=movie-${MOVIE.id}`);

  await page.getByRole("button", { name: "Als gesehen markieren" }).click();
  await expect.poll(stored).toBe("1\t0\t0");
  await undo.click();
  await expect.poll(stored).toBe("0\t1\t1");

  await page.getByRole("button", { name: "Als gesehen markieren" }).click();
  await expect.poll(stored).toBe("1\t0\t0");
  sql("UPDATE movies SET watched_at = '2021-05-05 10:00:00'");
  await page.reload();
  await expect(page.getByText(/zuletzt vor \d+ Jahren/)).toBeVisible();
  await page.getByRole("button", { name: "Doch nicht gesehen" }).click();
  await expect.poll(stored).toBe("0\t0\t1");
  await undo.click();
  await expect.poll(() => sql("SELECT watched_at FROM movies")).toEqual(["2021-05-05 10:00:00"]);
  await expect.poll(stored).toBe("1\t0\t0");
});

for (const [name, width, height, columns] of [
  ["iPad Air, portrait", 820, 1180, 3],
  ["iPad Air, landscape", 1180, 820, 3],
  ["phone", 390, 844, 1],
  ["small phone", 360, 640, 1],
  ["phone, landscape", 844, 390, 1],
] as const) {
  test(`${name} shows ${columns} column(s)`, async ({ page }) => {
    await page.setViewportSize({ width, height });
    for (const path of ["/", "/library?state=all", "/settings"]) {
      await page.goto(path);
      await expect(page.locator("main h1")).toBeVisible();
      await expect(page.locator(".detail")).toHaveCount(columns === 3 && path !== "/settings" ? 1 : 0);
      expect(await page.evaluate(() => document.documentElement.scrollWidth - innerWidth), path).toBeLessThanOrEqual(0);
      const cut = page.locator(".choices, .nav").filter({ visible: true });
      expect(await cut.evaluateAll((rows) => rows.filter((row) => row.scrollWidth > row.clientWidth).length), path).toBe(0);
    }
  });
}

test("closing the details returns to the row they were opened from", async ({ page }) => {
  await page.request.post("/api/watchlist", { data: { itemType: "movie", id: MOVIE.id } });
  await page.setViewportSize({ width: 390, height: 844 });
  await page.goto("/library?state=all");
  const titles = page.locator("main .list .open");
  await expect(titles).toHaveCount(2);
  await titles.first().focus();
  await page.keyboard.press("Enter");
  await expect(page.getByRole("button", { name: "Schließen" })).toBeFocused();
  await page.keyboard.press("Escape");
  await expect(titles.first()).toBeFocused();

  await page.keyboard.press("Enter");
  await page.getByRole("button", { name: "Nächster Titel" }).click();
  await page.getByRole("button", { name: "Schließen" }).click();
  await expect(titles.last()).toBeFocused();
});

test("every view has a title of its own", async ({ page }) => {
  await page.goto("/");
  await expect(page).toHaveTitle("Weiterschauen | [watch]Bär");
  await page.locator("main .list .open").first().click();
  await expect(page).toHaveTitle("Test Show | Weiterschauen | [watch]Bär");
  await page.goto("/settings");
  await expect(page).toHaveTitle("Einstellungen | [watch]Bär");
});

test("a message stays as long as the pointer is on it", async ({ page }) => {
  await page.clock.install();
  await page.goto("/");
  await tick(page).click();
  const undo = page.getByRole("button", { name: "Rückgängig" });
  await undo.hover();
  await page.clock.runFor(20_000);
  await expect(undo).toBeVisible();
  await page.mouse.move(0, 0);
  await page.clock.runFor(8_000);
  await expect(undo).toHaveCount(0);
});

test("a season is ticked without folding it, and unfolds by its heading", async ({ page }) => {
  await page.goto(`/library?open=show-${SHOW.id}`);
  const season = page.locator(".season").first();
  await expect(season.locator("details")).toHaveAttribute("open", "");
  await season.locator("summary").click();
  await expect(season.locator("details")).not.toHaveAttribute("open");
  await season.getByRole("button", { name: "Staffel 1 komplett gesehen" }).click();
  await expect(season.getByRole("button", { name: "Staffel 1 komplett gesehen" })).toHaveAttribute("aria-pressed", "true");
  await expect(season.locator("details")).not.toHaveAttribute("open");
});

test("a failed setting says so next to it", async ({ page }) => {
  await page.goto("/settings");
  const appearance = page.locator("section", { has: page.getByRole("heading", { name: "Darstellung" }) });
  await expect(appearance).toBeVisible();
  await page.route("**/api/settings", (route) => (route.request().method() === "POST" ? route.abort() : route.continue()));
  await appearance.getByRole("button", { name: "Dunkel" }).click();
  await expect(appearance.getByRole("status")).toHaveText("Der Server ist nicht erreichbar.");
});

test("no findings by axe", async ({ page }) => {
  for (const path of ["/", `/library?open=show-${SHOW.id}`, "/discover", "/settings", "login"]) {
    if (path === "login") await page.context().clearCookies();
    await page.goto(path === "login" ? "/" : path);
    await expect(page.locator("h1")).toBeVisible();
    if (path === "login") await expect(page.getByLabel("Passwort")).toBeVisible();
    await page.waitForLoadState("networkidle");
    const { violations } = await new AxeBuilder({ page }).analyze();
    expect(violations.map(({ id, nodes }) => `${id}: ${nodes[0].html}`), path).toEqual([]);
  }
});

test("sorting by rating: the own ones first, the rest by TMDB's", async ({ page }) => {
  const names = ["A none", "B low", "C high", "D own 6", "E own 9", "F own 6, better on TMDB"];
  await tmdb({ movies: Object.fromEntries(names.map((name, index) => [index + 11, { id: index + 11, name }])) });
  for (const index of names.keys()) await page.request.post("/api/watchlist", { data: { itemType: "movie", id: index + 11 } });
  sql("UPDATE movies SET vote_average = ELT(tmdb_id - 10, 0, 5.1, 8.2, 7.0, 6.0, 7.5)");
  sql("INSERT INTO ratings (item_type, tmdb_id, rating, rated_at) VALUES ('movie', 14, 6, NOW()), ('movie', 15, 9, NOW()), ('movie', 16, 6, NOW())");
  const titles = page.locator("main .list .open");

  await page.goto("/library?type=movie&state=all&sort=rating");
  await expect(titles).toHaveText(["E own 9", "F own 6, better on TMDB", "D own 6", "C high", "B low", "A none"]);
  await page.goto("/library?type=movie&state=all&sort=rating&dir=asc");
  await expect(titles).toHaveText(["D own 6", "F own 6, better on TMDB", "E own 9", "B low", "C high", "A none"]);
});

test("the filter tabs fit into one line on an iPad in portrait", async ({ page }) => {
  await page.setViewportSize({ width: 820, height: 1180 });
  await page.goto("/library");
  const tabs = page.locator(".toolbar .choices").last().locator("button");
  await expect(tabs).toHaveCount(5);
  const tops = await tabs.evaluateAll((all) => all.map((tab) => tab.getBoundingClientRect().top));
  expect(new Set(tops).size).toBe(1);
});

test("the details tick the next episode and keep their marks in place", async ({ page }) => {
  await page.setViewportSize({ width: 820, height: 1180 });
  await page.goto(`/library?open=show-${SHOW.id}`);
  await page.getByRole("button", { name: /S1 E2.*abhaken/ }).click();
  await expect.poll(watched).toEqual(["1\t1", "1\t2"]);

  await page.request.post("/api/watchlist", { data: { itemType: "movie", id: MOVIE.id } });
  await page.goto(`/library?open=movie-${MOVIE.id}`);
  const chips = page.locator(".chips button");
  await expect(chips).toHaveText(["Merkliste", "Sammlung", "Streambar"]);
  const places = () => chips.evaluateAll((all) => all.map((chip) => [chip.getBoundingClientRect().left, chip.getBoundingClientRect().top]));
  const before = await places();
  expect(new Set(before.map(([, top]) => top)).size).toBe(1);
  const collection = page.getByRole("button", { name: "Sammlung", exact: true });
  await collection.click();
  await expect(collection).toHaveAttribute("aria-pressed", "true");
  await expect.poll(() => sql("SELECT COUNT(*) FROM collection_items")).toEqual(["1"]);
  expect(await places()).toEqual(before);
});

test("a person with several roles in one title", async ({ page }) => {
  await page.goto(`/library?open=show-${SHOW.id}`);
  await expect(page.locator(".detail")).toContainText("Twin A, Twin B");
  await page.goto("/library?open=person-7");
  await expect(page.locator(".detail").getByRole("link", { name: /Test (Show|Movie)/ })).toHaveCount(2);
});

test("the own rating opens the dialog to change it, a show can be stopped until it is finished", async ({ page }) => {
  await page.goto(`/library?open=show-${SHOW.id}`);
  const detail = page.locator(".detail");
  await detail.getByRole("button", { name: "Bewerten" }).click();
  await page.getByRole("button", { name: "Mit 6 von 10 bewerten" }).click();
  await detail.getByRole("button", { name: "6 von dir" }).click();
  await page.getByRole("button", { name: "Mit 8 von 10 bewerten" }).click();
  await expect(detail.getByRole("button", { name: "8 von dir" })).toBeVisible();

  const stop = detail.getByRole("button", { name: "Serie abbrechen" });
  await stop.click();
  await detail.getByRole("button", { name: "Wieder aufnehmen" }).click();
  await expect(stop).toBeVisible();
  await tmdb({ shows: { [SHOW.id]: { ...SHOW, status: "Ended" } } });
  sql("UPDATE shows SET status = 'ended'");
  for (const [season, number] of [[1, 2], [1, 3], [2, 1], [2, 2]]) {
    await page.request.post("/api/watch/episode", { data: { showId: SHOW.id, season, number } });
  }
  await page.reload();
  await expect(detail.getByText("Fertig", { exact: false }).first()).toBeVisible();
  await expect(stop).toHaveCount(0);
});

test("a note: add, edit, remove", async ({ page }) => {
  await page.goto(`/library?open=show-${SHOW.id}`);
  const detail = page.locator(".detail");
  const write = async (text: string) => {
    await page.getByRole("textbox", { name: "Private Notiz" }).fill(text);
    await page.getByRole("button", { name: "Speichern" }).click();
  };
  await detail.getByRole("button", { name: "Notiz hinzufügen" }).click();
  await write("First");
  await expect(detail.locator(".box")).toContainText("First");
  await detail.getByRole("button", { name: "Notiz bearbeiten" }).click();
  await write("Second");
  await expect(detail.locator(".box")).toContainText("Second");
  await expect.poll(() => sql("SELECT COUNT(*) FROM notes")).toEqual(["1"]);
  await detail.getByRole("button", { name: "Notiz bearbeiten" }).click();
  await write("");
  await expect(detail.getByRole("button", { name: "Notiz hinzufügen" })).toBeVisible();
  await expect(detail.locator(".box")).toHaveCount(0);
});

test("the library starts with the watchlist, a search covers everything", async ({ page }) => {
  await page.request.post("/api/watchlist", { data: { itemType: "movie", id: MOVIE.id } });
  await page.goto("/library");
  const rows = page.locator("main .list .open");
  const tab = (name: string) => page.locator(".toolbar .choices").last().getByRole("button", { name });
  const search = page.getByRole("searchbox");
  const pressed = (name: string) => expect(tab(name)).toHaveAttribute("aria-pressed", "true");
  await expect(rows).toHaveText(["Test Movie"]);

  await search.fill("test show");
  await expect(rows).toHaveText(["Test Show"]);
  await pressed("Alle");
  await page.reload();
  await expect(rows).toHaveText(["Test Show"]);
  await search.fill("");
  await pressed("Merkliste");
  await expect(rows).toHaveText(["Test Movie"]);

  // Another tab is returned to as well, one picked during the search stays.
  await tab("Läuft").click();
  await search.fill("test");
  await expect(rows).toHaveCount(2);
  await search.fill("");
  await pressed("Läuft");
  await search.fill("test");
  await tab("Merkliste").click();
  await page.reload();
  await pressed("Merkliste");
  await expect(rows).toHaveText(["Test Movie"]);
  await search.fill("");
  await pressed("Merkliste");

  sql("DELETE FROM watchlist_items");
  await page.goto("/library");
  await page.getByRole("button", { name: "Alle anzeigen" }).click();
  await expect(rows).toHaveCount(2);
});

test("results show the own rating or else TMDB's, and no button", async ({ page }) => {
  await tmdb({ movies: { 11: { id: 11, name: "Rated", vote: 7.25 }, 12: { id: 12, name: "Unrated" } } });
  await page.request.post("/api/rate", { data: { itemType: "show", id: SHOW.id, rating: 6 } });
  await page.goto("/library?open=person-7");
  const row = (name: string) => page.locator(".detail .list > li").filter({ hasText: name });
  await expect(row("Test Show").getByRole("img", { name: "Deine Bewertung: 6 von 10" })).toBeVisible();
  await expect(row("Rated").first().getByRole("img", { name: /Bewertung auf TMDB: 7,\d von 10/ })).toBeVisible();
  await expect(row("Unrated")).toBeVisible();
  await expect(row("Unrated").getByRole("img", { name: /Bewertung/ })).toHaveCount(0);
  await expect(page.locator(".detail .list button")).toHaveCount(0);
});

test("recommendations say which rated titles they are based on", async ({ page }) => {
  const other = (id: number, name: string) => ({ ...SHOW, id, name });
  await tmdb({ shows: { 1: SHOW, 2: other(2, "Second Show"), 3: other(3, "New Show") } });
  await page.request.post("/api/watchlist", { data: { itemType: "show", id: 2 } });
  await page.request.post("/api/rate", { data: { itemType: "show", id: 1, rating: 9 } });
  await page.goto("/discover");
  await expect(page.locator("main .list > li")).toHaveCount(1);
  await expect(page.locator("main .list > li")).toContainText("Weil dir Test Show gefällt");
  await page.request.post("/api/rate", { data: { itemType: "show", id: 2, rating: 8 } });
  await page.reload();
  await expect(page.locator("main .list > li")).toContainText("Weil dir Test Show und Second Show gefallen");
});

test("the navigation fits into one line in every language", async ({ page }) => {
  for (const language of ["de", "en"]) {
    sql(`UPDATE app_settings SET language = '${language}'`);
    for (const width of [390, 820, 1180, 1440]) {
      await page.setViewportSize({ width, height: 900 });
      await page.goto("/settings");
      await expect(page.locator("html")).toHaveAttribute("lang", language);
      const wrapped = await page.locator(".nav > *").evaluateAll((links) =>
        links.filter((link) => {
          const range = document.createRange();
          range.selectNodeContents([...link.childNodes].find((node) => node.nodeType === Node.TEXT_NODE && node.textContent?.trim())!);
          return new Set([...range.getClientRects()].map((rect) => rect.top)).size > 1;
        }).map((link) => link.textContent),
      );
      expect(wrapped, `${language} ${width}`).toEqual([]);
    }
  }
});
