-- Per-item metadata freshness, replacing the library-wide "last full sync" timestamp as the
-- trigger for TMDB refreshes. Without a reliable cron, a full sync on the first visit of the day
-- re-fetched every show/movie even though most of them (ended shows, released movies) practically
-- never change. Items are now refreshed individually instead: when their detail page is opened
-- and in small background batches (see SyncService::refreshIfStale()/backgroundRefresh()).
-- Deliberately NOT the existing updated_at column -- that one also moves on every translation/
-- season-structure cache write, not only on an actual metadata refresh.
ALTER TABLE shows
    ADD COLUMN synced_at DATETIME NULL AFTER raw_json,
    ADD INDEX idx_shows_synced_at (synced_at);

ALTER TABLE movies
    ADD COLUMN synced_at DATETIME NULL AFTER raw_json,
    ADD INDEX idx_movies_synced_at (synced_at);

-- Seeds from the last full sync so existing installs don't refresh their whole library at once
-- right after upgrading. A NULL result (no full sync ever ran) simply leaves everything due.
UPDATE shows SET synced_at = (SELECT last_synced_at FROM sync_state WHERE resource = 'full');
UPDATE movies SET synced_at = (SELECT last_synced_at FROM sync_state WHERE resource = 'full');
