import { execFileSync } from "node:child_process";
import { readFileSync, writeFileSync } from "node:fs";
import { fileURLToPath } from "node:url";
import { configure, expect, login, sql, test } from "../helpers.ts";

const path = (relative: string) => fileURLToPath(new URL(relative, import.meta.url));

/** Makes parallel logins overlap for certain, otherwise a race would only show up now and then. */
async function withSlowAttempts(work: () => Promise<void>) {
  sql("CREATE TRIGGER slow_attempts BEFORE INSERT ON login_attempts FOR EACH ROW DO SLEEP(0.1)");
  try {
    await work();
  } finally {
    sql("DROP TRIGGER slow_attempts");
  }
}

test("nothing is readable without a login", async ({ request }) => {
  for (const url of ["library", "shows/1", "settings", "search?q=x"]) expect((await request.get(url)).status(), url).toBe(401);
  expect((await login(request)).status()).toBe(200);
  expect((await request.get("library")).status()).toBe(200);
  await request.post("auth/logout");
  expect((await request.get("library")).status()).toBe(401);
});

test("locks after five wrong passwords, even if they arrive at once", async ({ request }) => {
  await withSlowAttempts(async () => {
    const answers = await Promise.all(Array.from({ length: 16 }, () => login(request, "wrong")));
    const statuses = answers.map((answer) => answer.status());
    expect(statuses.filter((status) => status === 401)).toHaveLength(5);
    expect(statuses.filter((status) => status === 429)).toHaveLength(11);
    expect((await login(request)).status()).toBe(429);

    sql("UPDATE login_attempts SET locked_until = UTC_TIMESTAMP() - INTERVAL 1 SECOND WHERE ip_address <> '*'");
    expect((await login(request)).status()).toBe(200);
    expect(sql("SELECT * FROM login_attempts")).toHaveLength(0);
  });
});

test("a login works after a long break, however many attempts failed before", async ({ request }) => {
  await login(request, "wrong");
  sql("UPDATE login_attempts SET attempts = 60000, locked_until = UTC_TIMESTAMP() - INTERVAL 1 DAY");
  expect((await login(request, "wrong")).status()).toBe(401);
  const [minutes] = sql("SELECT TIMESTAMPDIFF(MINUTE, UTC_TIMESTAMP(), locked_until) FROM login_attempts WHERE ip_address <> '*'");
  expect(Number(minutes)).toBeLessThanOrEqual(24 * 60);
});

test("several devices can log in at the same moment", async ({ request }) => {
  // An empty table is the normal case, a successful login clears it.
  sql("DELETE FROM login_attempts");
  await withSlowAttempts(async () => {
    const answers = await Promise.all(Array.from({ length: 4 }, () => login(request)));
    expect(answers.map((answer) => answer.status())).toEqual([200, 200, 200, 200]);
  });
});

test("limits attempts from many addresses together", async ({ request }) => {
  sql("INSERT INTO login_attempts (ip_address, attempts, locked_until) VALUES ('*', 50, UTC_TIMESTAMP() + INTERVAL 10 MINUTE)");
  expect((await login(request)).status()).toBe(429);
  sql("UPDATE login_attempts SET locked_until = UTC_TIMESTAMP() - INTERVAL 1 SECOND WHERE ip_address = '*'");
  expect((await login(request)).status()).toBe(200);
});

test("counts an IPv6 network as one client", () => {
  const code = `require $argv[1];
    $key = new ReflectionMethod(WatchBaer\\Auth\\AppAuth::class, 'clientKey');
    foreach (array_slice($argv, 2) as $ip) echo $key->invoke(null, $ip), "\\n";`;
  const addresses = ["2001:db8:1:2::1", "2001:db8:1:2:ffff::9", "2001:db8:1:3::1", "192.0.2.7", "::ffff:192.0.2.7", ""];
  const keys = execFileSync("php", ["-r", code, "--", path("../../backend/bootstrap.php"), ...addresses], { encoding: "utf-8" }).trim().split("\n");
  expect(keys).toEqual(["2001:db8:1:2::/64", "2001:db8:1:2::/64", "2001:db8:1:3::/64", "192.0.2.7", "192.0.2.7", "unknown"]);
});

test("renews the cookie once a day", async ({ request }) => {
  await login(request);
  expect((await request.get("library")).headers()["set-cookie"]).toBeUndefined();

  const { cookies } = await request.storageState();
  const file = path(`../.tmp/sess_${cookies[0].value}`);
  const yesterday = Math.floor(Date.now() / 1000) - 90_000;
  writeFileSync(file, readFileSync(file, "utf-8").replace(/renewed_at\|i:\d+/, `renewed_at|i:${yesterday}`));

  const renewed = (await request.get("library")).headers()["set-cookie"];
  expect(renewed).toContain(cookies[0].value);
  expect(renewed).toMatch(/Max-Age=2592000.*HttpOnly.*SameSite=Lax/i);
  expect((await request.get("library")).headers()["set-cookie"]).toBeUndefined();
});

test("keeps its session apart from other apps on the domain", async ({ request }) => {
  await login(request);
  const { cookies } = await request.storageState();
  expect(cookies).toHaveLength(1);
  expect(cookies[0]).toMatchObject({ name: "watchbaer", path: "/api", httpOnly: true, sameSite: "Lax" });

  // In a subfolder, and with an id the server never handed out.
  const response = await request.get("/some/folder/api/ping", { headers: { Cookie: "watchbaer=madeupbysomeoneelse" } });
  expect(response.status()).toBe(200);
  const cookie = response.headers()["set-cookie"];
  expect(cookie).toContain("path=/some/folder/api;");
  expect(cookie).not.toContain("madeupbysomeoneelse");
});

test("a new password ends every session", async ({ request }) => {
  await login(request);
  configure({ passwordChanged: true });
  expect((await request.get("library")).status()).toBe(401);
  expect((await login(request, "changed")).status()).toBe(200);
  expect((await request.get("library")).status()).toBe(200);
});
