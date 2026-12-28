-- ============================================================================
-- TraktOr -- combined schema for a FRESH install (phpMyAdmin-friendly).
--
-- This file is a straight, in-order concatenation of every 00N_*.sql migration
-- in this directory. Import THIS ONE FILE in one go for a brand new, empty
-- database -- no need to run 001, 002, 003... one by one via a shell.
--
-- Already have an existing install? Do NOT run this file -- it would re-run
-- every CREATE TABLE from scratch. Apply only the individual 00N_*.sql files
-- you haven't applied yet (check which tables/columns you already have).
--
-- GENERATED FILE: this is a mechanical concatenation, not hand-maintained.
-- Whenever a new 00N_*.sql migration is added, regenerate this file (keep this
-- header, replace everything below it) with the individual files in numeric
-- order -- or just ask Claude to redo it.
-- ============================================================================

-- ---------------------------------------------------------------------------
-- 001_init.sql
-- ---------------------------------------------------------------------------

-- TraktOr initial schema
-- Single-user app: trakt_tokens/app_settings are singleton tables (always id=1).
-- The app password lives in config.php (app.password_hash), not in the DB --
-- a single static value doesn't need its own table.

CREATE TABLE app_settings (
    id TINYINT UNSIGNED NOT NULL PRIMARY KEY DEFAULT 1,
    -- ISO 639-1 code, e.g. 'en', 'de', 'es'. 'en' is always available (Trakt's original language),
    -- other languages are fetched on demand via TMDB (see shows.translations).
    language VARCHAR(5) NOT NULL DEFAULT 'en',
    updated_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    CONSTRAINT chk_app_settings_singleton CHECK (id = 1)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

CREATE TABLE trakt_tokens (
    id TINYINT UNSIGNED NOT NULL PRIMARY KEY DEFAULT 1,
    access_token VARCHAR(255) NOT NULL,
    refresh_token VARCHAR(255) NOT NULL,
    expires_at DATETIME NOT NULL,
    scope VARCHAR(100) NULL,
    connected_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    updated_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    CONSTRAINT chk_trakt_tokens_singleton CHECK (id = 1)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

CREATE TABLE sync_state (
    resource VARCHAR(50) NOT NULL PRIMARY KEY,
    status ENUM('idle', 'running', 'error') NOT NULL DEFAULT 'idle',
    last_synced_at DATETIME NULL,
    last_error TEXT NULL,
    updated_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

CREATE TABLE shows (
    trakt_id INT UNSIGNED NOT NULL PRIMARY KEY,
    slug VARCHAR(255) NOT NULL,
    title VARCHAR(255) NOT NULL,
    year SMALLINT UNSIGNED NULL,
    overview TEXT NULL,
    status VARCHAR(50) NULL,
    network VARCHAR(150) NULL,
    runtime SMALLINT UNSIGNED NULL,
    first_aired DATETIME NULL,
    genres JSON NULL,
    poster_url VARCHAR(500) NULL,
    backdrop_url VARCHAR(500) NULL,
    aired_episodes SMALLINT UNSIGNED NULL,
    certification VARCHAR(20) NULL,
    -- title/overview are always Trakt's original text (English) -- guaranteed fallback.
    -- translations holds additional languages: {"de": {"title": "...", "overview": "..."}, ...}
    -- Filled lazily: only languages that have been active at some point in app_settings.language.
    translations JSON NULL,
    raw_json JSON NULL,
    updated_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    INDEX idx_shows_status (status),
    INDEX idx_shows_year (year)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

CREATE TABLE movies (
    trakt_id INT UNSIGNED NOT NULL PRIMARY KEY,
    slug VARCHAR(255) NOT NULL,
    title VARCHAR(255) NOT NULL,
    year SMALLINT UNSIGNED NULL,
    overview TEXT NULL,
    status VARCHAR(50) NULL,
    genres JSON NULL,
    poster_url VARCHAR(500) NULL,
    backdrop_url VARCHAR(500) NULL,
    runtime SMALLINT UNSIGNED NULL,
    released DATE NULL,
    certification VARCHAR(20) NULL,
    translations JSON NULL,
    raw_json JSON NULL,
    updated_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    INDEX idx_movies_status (status),
    INDEX idx_movies_year (year)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

CREATE TABLE show_progress (
    trakt_show_id INT UNSIGNED NOT NULL PRIMARY KEY,
    aired SMALLINT UNSIGNED NOT NULL DEFAULT 0,
    completed SMALLINT UNSIGNED NOT NULL DEFAULT 0,
    last_watched_at DATETIME NULL,
    last_episode_season SMALLINT UNSIGNED NULL,
    last_episode_number SMALLINT UNSIGNED NULL,
    next_episode_season SMALLINT UNSIGNED NULL,
    next_episode_number SMALLINT UNSIGNED NULL,
    next_episode_title VARCHAR(255) NULL,
    next_episode_first_aired DATETIME NULL,
    reset_at DATETIME NULL,
    hidden TINYINT UNSIGNED NOT NULL DEFAULT 0,
    updated_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    CONSTRAINT fk_show_progress_show FOREIGN KEY (trakt_show_id) REFERENCES shows (trakt_id) ON DELETE CASCADE,
    INDEX idx_show_progress_weiterschauen (completed, aired, next_episode_first_aired)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

CREATE TABLE ratings (
    item_type ENUM('show', 'movie', 'episode') NOT NULL,
    trakt_id INT UNSIGNED NOT NULL,
    rating TINYINT UNSIGNED NOT NULL,
    rated_at DATETIME NOT NULL,
    PRIMARY KEY (item_type, trakt_id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

CREATE TABLE lists (
    trakt_list_id INT UNSIGNED NOT NULL PRIMARY KEY,
    name VARCHAR(255) NOT NULL,
    slug VARCHAR(255) NOT NULL,
    updated_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

CREATE TABLE list_items (
    list_id INT UNSIGNED NOT NULL,
    item_type ENUM('show', 'movie') NOT NULL,
    item_trakt_id INT UNSIGNED NOT NULL,
    PRIMARY KEY (list_id, item_type, item_trakt_id),
    CONSTRAINT fk_list_items_list FOREIGN KEY (list_id) REFERENCES lists (trakt_list_id) ON DELETE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

-- ---------------------------------------------------------------------------
-- 002_hardening.sql
-- ---------------------------------------------------------------------------

-- TraktOr hardening migration (review after phase 5, see tasks/improvements.md)

-- Login rate limiting: IP-based, survives cookie clearing unlike a
-- session counter. Single-user client only, row count stays trivially small --
-- no cleanup cronjob needed.
CREATE TABLE login_attempts (
    ip_address VARCHAR(45) NOT NULL PRIMARY KEY,
    attempts SMALLINT UNSIGNED NOT NULL DEFAULT 0,
    locked_until DATETIME NULL,
    updated_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

-- Visibility for shows silently skipped during /sync/full (see
-- SyncService::syncWatchedShows() -- shows whose metadata call fails get
-- skipped instead of blowing up the entire sync with an exception, but were previously
-- not visible anywhere).
ALTER TABLE sync_state ADD COLUMN last_warning TEXT NULL AFTER last_error;

-- Episode title cache (analogous to the existing translations field): this way, TMDB season
-- queries for the episode list only need to happen once per language instead of on every
-- page load. Structure: {"de": {"3": {"7": "Title"}, ...}, ...} (language -> season -> episode).
ALTER TABLE shows ADD COLUMN episode_translations JSON NULL AFTER translations;

-- ---------------------------------------------------------------------------
-- 003_theme.sql
-- ---------------------------------------------------------------------------

-- Dark/light mode preference. NULL means "follow the OS setting" (the CSS
-- @media (prefers-color-scheme: dark) default) -- only set once the user actually
-- flips the switch in Settings.
ALTER TABLE app_settings ADD COLUMN theme ENUM('light', 'dark') NULL DEFAULT NULL AFTER language;

-- ---------------------------------------------------------------------------
-- 004_watchlist.sql
-- ---------------------------------------------------------------------------

-- Watchlist: Trakt items marked "to watch" but not yet started (GET /sync/watchlist).
-- Distinct from `lists`/`list_items` (Trakt's custom/personal lists) -- unrelated concept.
-- No FK to shows/movies (same reasoning as list_items): rows are written in the same sync
-- pass that upserts the referenced shows/movies row, no ordering dependency needed.
CREATE TABLE watchlist_items (
    item_type ENUM('show', 'movie') NOT NULL,
    item_trakt_id INT UNSIGNED NOT NULL,
    listed_at DATETIME NOT NULL,
    PRIMARY KEY (item_type, item_trakt_id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

-- Watched marker for movies, mirrors what show_progress's presence already means for shows.
-- Needed once the watchlist sync starts upserting not-yet-watched movies into this table too --
-- without this column, "row exists in movies" no longer reliably means "watched".
ALTER TABLE movies ADD COLUMN watched_at DATETIME NULL AFTER released;
ALTER TABLE movies ADD INDEX idx_movies_watched_at (watched_at);

-- Backfill: every existing row in `movies` was inserted exclusively through
-- syncWatchedMovies(), so every existing row IS watched -- the precise per-movie timestamp
-- was previously discarded and can't be recovered, but the next full sync overwrites this
-- with the real Trakt value anyway. `updated_at` is just a safe non-null placeholder so
-- movies don't transiently vanish from the library between this migration and the next sync.
UPDATE movies SET watched_at = updated_at WHERE watched_at IS NULL;

-- ---------------------------------------------------------------------------
-- 005_season_structure.sql
-- ---------------------------------------------------------------------------

-- Structural episode-list cache (season/episode numbers + premiere year), decoupled from the
-- live per-episode watched-progress fetch (see SyncService::getSeasonShape()/getProgress()).
-- Deliberately does NOT store titles -- those stay in the existing per-language
-- episode_translations cache; this only defines "which episodes exist" + year, both of which
-- are language-independent and only change when Trakt adds new seasons/episodes.
-- Structure: {"airedEpisodes": 24, "seasons": [{"number":1,"year":2020,"episodeNumbers":[1,2,...]}]}
-- Never contains season 0 (specials) -- matches the old behavior where the episode list was
-- sourced from /progress/watched, which excludes specials by default.
-- "airedEpisodes" is a snapshot of Trakt's live progress "aired" count at build time, used as
-- a cheap staleness check in SyncService::getProgress() to detect newly aired episodes.
ALTER TABLE shows ADD COLUMN season_structure JSON NULL AFTER episode_translations;

-- ---------------------------------------------------------------------------
-- 006_collection.sql
-- ---------------------------------------------------------------------------

-- Collection: items the user owns (physically/digitally), tracked via Trakt's native
-- Collection concept (GET/POST /sync/collection) -- distinct from Watchlist ("to watch")
-- and watched_at/show_progress ("have watched"). Movies use season_number = 0 as a
-- "whole item" sentinel (MySQL PK columns can't be NULL); shows are tracked per season
-- since this app only offers a whole-season toggle, mirroring markSeasonWatched()'s
-- season-shorthand precedent. No FK to shows/movies, same reasoning as watchlist_items:
-- rows are written in the same sync pass that upserts the referenced show/movie.
CREATE TABLE collection_items (
    item_type ENUM('show', 'movie') NOT NULL,
    item_trakt_id INT UNSIGNED NOT NULL,
    season_number SMALLINT UNSIGNED NOT NULL DEFAULT 0,
    collected_at DATETIME NOT NULL,
    PRIMARY KEY (item_type, item_trakt_id, season_number)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

-- ---------------------------------------------------------------------------
-- 007_notes.sql
-- ---------------------------------------------------------------------------

-- Private local notes on movies/shows -- pure local data, deliberately never synced to/from
-- Trakt (Trakt's own "Notes" feature is VIP-only, which this app's user doesn't have/want).
-- Structurally mirrors `ratings` (same item_type/trakt_id PK shape), but unlike every other
-- table in this schema, nothing ever writes here via TraktClient -- this is the first
-- purely-local, non-synced per-item table.
CREATE TABLE notes (
    item_type ENUM('show', 'movie') NOT NULL,
    trakt_id INT UNSIGNED NOT NULL,
    note TEXT NOT NULL,
    updated_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    PRIMARY KEY (item_type, trakt_id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

-- ---------------------------------------------------------------------------
-- 008_tmdb_backfill.sql
-- ---------------------------------------------------------------------------

-- First step of dropping Trakt as a dependency (see 009_drop_trakt.sql for the destructive
-- half). Trakt now requires a paid VIP subscription just to register a new OAuth app, and
-- this app's own registration disappeared -- TMDB (flat API key, no OAuth, no per-account
-- connection limit) becomes the sole metadata source going forward.
--
-- On a fresh install (this file), shows/movies are empty, so the backfill UPDATEs below are
-- no-ops -- this migration only matters when applied to an existing database with real data.
ALTER TABLE shows ADD COLUMN tmdb_id INT UNSIGNED NULL AFTER trakt_id;
ALTER TABLE movies ADD COLUMN tmdb_id INT UNSIGNED NULL AFTER trakt_id;

UPDATE shows SET tmdb_id = JSON_EXTRACT(raw_json, '$.ids.tmdb') WHERE tmdb_id IS NULL;
UPDATE movies SET tmdb_id = JSON_EXTRACT(raw_json, '$.ids.tmdb') WHERE tmdb_id IS NULL;

CREATE TABLE episode_watches (
    show_tmdb_id INT UNSIGNED NOT NULL,
    season_number SMALLINT UNSIGNED NOT NULL,
    episode_number SMALLINT UNSIGNED NOT NULL,
    watched_at DATETIME NOT NULL,
    PRIMARY KEY (show_tmdb_id, season_number, episode_number)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

-- ---------------------------------------------------------------------------
-- 009_drop_trakt.sql
-- ---------------------------------------------------------------------------

-- Second, destructive half of dropping Trakt. Renames every trakt_id-family column to its
-- tmdb_id equivalent and drops Trakt-account-only tables (trakt_tokens, lists/list_items --
-- the Lists feature was a passive read-only mirror of Trakt's personal lists with no creation
-- UI in this app, dropped rather than rebuilt). On a fresh install everything below operates
-- on empty tables; the remap UPDATEs only matter when applied to an existing database.
ALTER TABLE show_progress DROP FOREIGN KEY fk_show_progress_show;

ALTER TABLE show_progress DROP PRIMARY KEY;
ALTER TABLE ratings DROP PRIMARY KEY;
ALTER TABLE notes DROP PRIMARY KEY;
ALTER TABLE watchlist_items DROP PRIMARY KEY;
ALTER TABLE collection_items DROP PRIMARY KEY;

UPDATE show_progress sp
    JOIN shows s ON s.trakt_id = sp.trakt_show_id
    SET sp.trakt_show_id = s.tmdb_id;

UPDATE ratings r JOIN shows s ON r.item_type = 'show' AND s.trakt_id = r.trakt_id
    SET r.trakt_id = s.tmdb_id;
UPDATE ratings r JOIN movies m ON r.item_type = 'movie' AND m.trakt_id = r.trakt_id
    SET r.trakt_id = m.tmdb_id;

UPDATE notes n JOIN shows s ON n.item_type = 'show' AND s.trakt_id = n.trakt_id
    SET n.trakt_id = s.tmdb_id;
UPDATE notes n JOIN movies m ON n.item_type = 'movie' AND m.trakt_id = n.trakt_id
    SET n.trakt_id = m.tmdb_id;

UPDATE watchlist_items w JOIN shows s ON w.item_type = 'show' AND s.trakt_id = w.item_trakt_id
    SET w.item_trakt_id = s.tmdb_id;
UPDATE watchlist_items w JOIN movies m ON w.item_type = 'movie' AND m.trakt_id = w.item_trakt_id
    SET w.item_trakt_id = m.tmdb_id;

UPDATE collection_items c JOIN shows s ON c.item_type = 'show' AND s.trakt_id = c.item_trakt_id
    SET c.item_trakt_id = s.tmdb_id;
UPDATE collection_items c JOIN movies m ON c.item_type = 'movie' AND m.trakt_id = c.item_trakt_id
    SET c.item_trakt_id = m.tmdb_id;

ALTER TABLE shows DROP PRIMARY KEY, ADD PRIMARY KEY (tmdb_id);
ALTER TABLE shows MODIFY COLUMN tmdb_id INT UNSIGNED NOT NULL;
ALTER TABLE shows DROP COLUMN trakt_id;

ALTER TABLE movies DROP PRIMARY KEY, ADD PRIMARY KEY (tmdb_id);
ALTER TABLE movies MODIFY COLUMN tmdb_id INT UNSIGNED NOT NULL;
ALTER TABLE movies DROP COLUMN trakt_id;

ALTER TABLE show_progress CHANGE COLUMN trakt_show_id show_tmdb_id INT UNSIGNED NOT NULL;
ALTER TABLE show_progress ADD PRIMARY KEY (show_tmdb_id);
ALTER TABLE show_progress
    ADD CONSTRAINT fk_show_progress_show FOREIGN KEY (show_tmdb_id) REFERENCES shows (tmdb_id) ON DELETE CASCADE;

ALTER TABLE ratings CHANGE COLUMN trakt_id tmdb_id INT UNSIGNED NOT NULL;
ALTER TABLE ratings ADD PRIMARY KEY (item_type, tmdb_id);

ALTER TABLE notes CHANGE COLUMN trakt_id tmdb_id INT UNSIGNED NOT NULL;
ALTER TABLE notes ADD PRIMARY KEY (item_type, tmdb_id);

ALTER TABLE watchlist_items CHANGE COLUMN item_trakt_id item_tmdb_id INT UNSIGNED NOT NULL;
ALTER TABLE watchlist_items ADD PRIMARY KEY (item_type, item_tmdb_id);

ALTER TABLE collection_items CHANGE COLUMN item_trakt_id item_tmdb_id INT UNSIGNED NOT NULL;
ALTER TABLE collection_items ADD PRIMARY KEY (item_type, item_tmdb_id, season_number);

ALTER TABLE episode_watches
    ADD CONSTRAINT fk_episode_watches_show FOREIGN KEY (show_tmdb_id) REFERENCES shows (tmdb_id) ON DELETE CASCADE;

DROP TABLE list_items;
DROP TABLE lists;
DROP TABLE trakt_tokens;

UPDATE sync_state SET status = 'idle', last_error = NULL, last_warning = NULL WHERE resource = 'full';

UPDATE shows SET season_structure = NULL;

-- ---------------------------------------------------------------------------
-- 010_season_overviews.sql
-- ---------------------------------------------------------------------------

-- Season overview (description) cache, analogous to episode_translations but one level
-- shallower (no per-episode dimension) -- TMDB's /tv/{id}/season/{n} endpoint returns a
-- localized `overview` per season alongside the episode list SyncService::buildSeasonStructure()
-- already fetches; that call previously discarded it. Fetched/cached per UI language the same
-- way episode titles are (see SyncService::resolveSeasonOverviews()) -- overviews set at/near a
-- season's premiere practically never change afterward, so there's no invalidation here either.
-- Structure: {"de": {"1": "overview text", "2": "..."}, "en": {...}} (language -> season -> overview).
ALTER TABLE shows ADD COLUMN season_overviews JSON NULL AFTER season_structure;

-- ---------------------------------------------------------------------------
-- 011_tmdb_extras.sql
-- ---------------------------------------------------------------------------

-- TMDB extras: IMDb deep link, TMDB's own rating, and franchise ("collection") grouping.
-- imdb_id/vote_average/vote_count/belongs_to_collection are already present in every
-- getShowDetails()/getMovieDetails() payload (previously discarded into raw_json only) --
-- except show imdb_id, which needs external_ids appended, see TmdbClient::getShowDetails().
-- Watch providers and keywords are NOT stored here -- fetched live per detail-page-view (see
-- SyncService::watchProvidersFor()/keywordsFor()), same reasoning as relatedShows()/castFor():
-- cheap per-view data that goes stale quickly (watch providers) or is low-value to cache
-- (keywords).
ALTER TABLE shows
    ADD COLUMN imdb_id VARCHAR(20) NULL AFTER certification,
    ADD COLUMN vote_average DECIMAL(5,3) UNSIGNED NULL AFTER imdb_id,
    ADD COLUMN vote_count INT UNSIGNED NULL AFTER vote_average;

ALTER TABLE movies
    ADD COLUMN imdb_id VARCHAR(20) NULL AFTER certification,
    ADD COLUMN vote_average DECIMAL(5,3) UNSIGNED NULL AFTER imdb_id,
    ADD COLUMN vote_count INT UNSIGNED NULL AFTER vote_average,
    -- Compact franchise info only (id/name/poster/backdrop) -- NOT the member list, which comes
    -- live via GET /collections/:id (SyncService::collectionFor()). "tmdb_collection", not
    -- "collection", to avoid colliding with the unrelated local collection_items table.
    ADD COLUMN tmdb_collection JSON NULL AFTER vote_count;

-- ---------------------------------------------------------------------------
-- 012_synced_at.sql
-- ---------------------------------------------------------------------------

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

-- ---------------------------------------------------------------------------
-- 013_streaming_providers.sql
-- ---------------------------------------------------------------------------

-- The user's own streaming subscriptions (TMDB provider ids, JSON array), picked in Settings.
-- Detail pages highlight these when a title streams on one of them (see MyProviders.svelte).
ALTER TABLE app_settings ADD COLUMN streaming_providers JSON NULL AFTER theme;

-- ---------------------------------------------------------------------------
-- 014_streaming_and_watchlist_cleanup.sql
-- ---------------------------------------------------------------------------

-- Manual "I can watch this via streaming" flag per title, set by the user on the detail page.
-- Deliberately not derived from TMDB's watch providers (those stay informational). Together
-- with collection_items it makes a title "available" (see the `available` list filter).
-- No FK to shows/movies, same as collection_items.
CREATE TABLE streaming_items (
    item_type ENUM('show', 'movie') NOT NULL,
    item_tmdb_id INT UNSIGNED NOT NULL,
    added_at DATETIME NOT NULL,
    PRIMARY KEY (item_type, item_tmdb_id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4;

-- The watchlist now means "want to see, not started yet": the first watched episode/movie takes
-- a title off it, and owning an unwatched title puts it on (see SyncService). Bring existing
-- data in line with that once.

-- Unstarted shows that were only "added to the library" (a concept that's gone).
INSERT IGNORE INTO watchlist_items (item_type, item_tmdb_id, listed_at)
SELECT 'show', sp.show_tmdb_id, NOW() FROM show_progress sp WHERE sp.completed = 0;

-- Collected but unwatched titles.
INSERT IGNORE INTO watchlist_items (item_type, item_tmdb_id, listed_at)
SELECT 'movie', m.tmdb_id, NOW()
FROM movies m JOIN collection_items ci ON ci.item_type = 'movie' AND ci.item_tmdb_id = m.tmdb_id
WHERE m.watched_at IS NULL;

INSERT IGNORE INTO watchlist_items (item_type, item_tmdb_id, listed_at)
SELECT DISTINCT 'show', ci.item_tmdb_id, NOW()
FROM collection_items ci LEFT JOIN show_progress sp ON sp.show_tmdb_id = ci.item_tmdb_id
WHERE ci.item_type = 'show' AND COALESCE(sp.completed, 0) = 0;

-- Already started/watched titles don't belong on the watchlist anymore.
DELETE wl FROM watchlist_items wl JOIN show_progress sp ON sp.show_tmdb_id = wl.item_tmdb_id
WHERE wl.item_type = 'show' AND sp.completed > 0;

DELETE wl FROM watchlist_items wl JOIN movies m ON m.tmdb_id = wl.item_tmdb_id
WHERE wl.item_type = 'movie' AND m.watched_at IS NOT NULL;

-- ---------------------------------------------------------------------------
-- 015_prune_watched_availability.sql
-- ---------------------------------------------------------------------------

-- "Owned" and "I can stream this" now only mean "still left to watch": SyncService drops a
-- season from the collection once it's fully watched, a watched movie's collection/streaming
-- marks, and an ended show's streaming mark once it's fully watched. Applies that to existing data.

-- Fully watched collected seasons (episode count from the cached season structure).
DELETE ci FROM collection_items ci
JOIN shows s ON s.tmdb_id = ci.item_tmdb_id
JOIN JSON_TABLE(s.season_structure, '$.seasons[*]' COLUMNS (
    season_number INT PATH '$.number',
    episodes JSON PATH '$.episodes'
)) jt ON jt.season_number = ci.season_number
WHERE ci.item_type = 'show'
  AND JSON_LENGTH(jt.episodes) > 0
  AND JSON_LENGTH(jt.episodes) <= (
      SELECT COUNT(*) FROM episode_watches ew
      WHERE ew.show_tmdb_id = ci.item_tmdb_id AND ew.season_number = ci.season_number
  );

-- Fully watched ended/canceled shows.
DELETE st FROM streaming_items st
JOIN shows s ON s.tmdb_id = st.item_tmdb_id
JOIN show_progress sp ON sp.show_tmdb_id = st.item_tmdb_id
WHERE st.item_type = 'show'
  AND s.status IN ('ended', 'canceled')
  AND sp.completed > 0 AND sp.completed >= sp.aired;

-- Watched movies.
DELETE ci FROM collection_items ci JOIN movies m ON m.tmdb_id = ci.item_tmdb_id
WHERE ci.item_type = 'movie' AND m.watched_at IS NOT NULL;

DELETE st FROM streaming_items st JOIN movies m ON m.tmdb_id = st.item_tmdb_id
WHERE st.item_type = 'movie' AND m.watched_at IS NOT NULL;

-- ---------------------------------------------------------------------------
-- 016_drop_raw_json.sql
-- ---------------------------------------------------------------------------

-- The complete TMDB payload of every title was stored here but never read. Run this
-- after updating the backend: versions up to 0.8.0 still write these columns and fail without them.
ALTER TABLE shows DROP COLUMN raw_json;
ALTER TABLE movies DROP COLUMN raw_json;
