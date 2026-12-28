// Goes live as service-worker.js when the old frontend is deployed. Browsers that used the new one
// fetch it on their next visit: it removes the stored app files and itself.
self.addEventListener("install", () => self.skipWaiting());

self.addEventListener("activate", (event) => {
  event.waitUntil(
    (async () => {
      const keys = await caches.keys();
      await Promise.all(keys.filter((key) => key.startsWith("watchbaer-")).map((key) => caches.delete(key)));
      await self.registration.unregister();
    })(),
  );
});
