-- First step of dropping Trakt as a dependency (see 009_drop_trakt.sql for the destructive
-- half). Trakt now requires a paid VIP subscription just to register a new OAuth app, and
-- this app's own registration disappeared -- TMDB (flat API key, no OAuth, no per-account
-- connection limit) becomes the sole metadata source going forward.
--
-- This migration is purely additive and safe to re-run: it adds a tmdb_id column next to
-- the existing trakt_id and backfills it from raw_json, which already contains Trakt's full
-- API payload (including ids.tmdb) for every row synced so far.
ALTER TABLE shows ADD COLUMN tmdb_id INT UNSIGNED NULL AFTER trakt_id;
ALTER TABLE movies ADD COLUMN tmdb_id INT UNSIGNED NULL AFTER trakt_id;

UPDATE shows SET tmdb_id = JSON_EXTRACT(raw_json, '$.ids.tmdb') WHERE tmdb_id IS NULL;
UPDATE movies SET tmdb_id = JSON_EXTRACT(raw_json, '$.ids.tmdb') WHERE tmdb_id IS NULL;

-- Before running 009_drop_trakt.sql, confirm both of these return 0:
--   SELECT COUNT(*) FROM shows WHERE tmdb_id IS NULL;
--   SELECT COUNT(*) FROM movies WHERE tmdb_id IS NULL;
-- A nonzero count means that row has no TMDB match in its raw_json at all (rare) -- resolve
-- it by hand (delete the row, or look up its TMDB id via search and UPDATE it manually)
-- before 009 runs, since it makes tmdb_id the new NOT NULL primary key.

-- New local watch-history table -- per-episode "watched" state was never stored locally
-- before this (SyncService::getProgress() asked Trakt live on every request). Left EMPTY
-- here; backfilled from show_progress's aggregate last_episode pointer in a one-off script
-- (009b_backfill_episode_watches.php) run AFTER the SyncService rewrite lands, since that
-- backfill needs TMDB-sourced season/episode structure to know what episodes exist.
CREATE TABLE episode_watches (
    show_tmdb_id INT UNSIGNED NOT NULL,
    season_number SMALLINT UNSIGNED NOT NULL,
    episode_number SMALLINT UNSIGNED NOT NULL,
    watched_at DATETIME NOT NULL,
    PRIMARY KEY (show_tmdb_id, season_number, episode_number)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;
