// Lets the app start without a connection. Only its own files are kept here, the data comes from
// the query cache in IndexedDB. API and pictures always go straight to the network.
import { version } from "$app/env";
import { assets, immutable } from "$app/manifest";
import { resolve } from "$app/paths";
import { self } from "$app/service-worker";

/** The storage belongs to the whole domain, so other apps' caches must stay untouched. */
const PREFIX = "watchbaer-";
const CACHE = PREFIX + version;

/** On a bad connection the stored page beats waiting for the current one. */
const PATIENCE = 2000;

const toUrl = ({ path }: { path: string }) => resolve(`/${path.replace(/^\//, "")}` as "/");
const page = resolve("/");
// Apache refuses to deliver .htaccess, and one failure would cancel the whole installation.
const files = [...immutable, ...assets].map(toUrl).filter((url) => !url.split("/").pop()?.startsWith("."));
const stored = new Set<string>(files);

self.addEventListener("install", (event) => {
  const fresh = [page, ...files].map((url) => new Request(url, { cache: "reload" }));
  event.waitUntil(caches.open(CACHE).then((cache) => cache.addAll(fresh)));
});

self.addEventListener("activate", (event) => {
  const outdated = (key: string) => key.startsWith(PREFIX) && key !== CACHE;
  event.waitUntil(caches.keys().then((keys) => Promise.all(keys.filter(outdated).map((key) => caches.delete(key)))));
});

self.addEventListener("fetch", (event) => {
  const { request } = event;
  const url = new URL(request.url);
  if (request.method !== "GET" || url.origin !== location.origin || url.pathname.startsWith(`${page}api/`)) return;
  if (request.mode === "navigate") event.respondWith(loadPage(request));
  else if (stored.has(url.pathname)) event.respondWith(fromCache(url.pathname).then((response) => response ?? fetch(request)));
});

const fromCache = (url: string) => caches.open(CACHE).then((cache) => cache.match(url));

/** The network first, so a new release shows up with the next start. */
async function loadPage(request: Request): Promise<Response> {
  const loading = fetch(request);
  const late = new Promise<undefined>((done) => setTimeout(done, PATIENCE));
  const response = await Promise.race([loading, late]).catch(() => undefined);
  if (response?.ok) return response;
  return (await fromCache(page)) ?? loading;
}
