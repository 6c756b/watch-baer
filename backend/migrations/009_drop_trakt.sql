-- Second, destructive half of dropping Trakt (see 008_tmdb_backfill.sql for context and the
-- required pre-check: both shows.tmdb_id and movies.tmdb_id must be fully backfilled with no
-- NULLs before running this file).
--
-- Every trakt_id-family column elsewhere in the schema (show_progress, ratings, notes,
-- watchlist_items, collection_items) stores a Trakt show/movie id, NOT a TMDB one -- the two
-- ID spaces are unrelated numbers (e.g. Breaking Bad is Trakt id 1388 but TMDB id 1396), so a
-- plain column rename would silently corrupt every reference. Each of those tables gets its
-- values REMAPPED via a JOIN against shows/movies (which still have both trakt_id and
-- tmdb_id at this point, courtesy of 008's backfill) before its column is renamed, and
-- before shows.trakt_id/movies.trakt_id themselves are dropped.

-- Drop the FK before mutating the column it targets.
ALTER TABLE show_progress DROP FOREIGN KEY fk_show_progress_show;

-- Every remap below mutates a column that's part of a PRIMARY KEY. A single UPDATE can
-- legitimately fail with a transient "duplicate entry" even when the FINAL result has no
-- duplicates at all: if show A's old id happens to equal show B's new (remapped) id, the two
-- values "cross" and InnoDB checks uniqueness per-row as it writes, not after the whole
-- statement finishes. Dropping the PK before the remap and re-adding it after sidesteps this
-- entirely -- there is no meaningful PK to violate mid-update once dropped.
ALTER TABLE show_progress DROP PRIMARY KEY;
ALTER TABLE ratings DROP PRIMARY KEY;
ALTER TABLE notes DROP PRIMARY KEY;
ALTER TABLE watchlist_items DROP PRIMARY KEY;
ALTER TABLE collection_items DROP PRIMARY KEY;

-- Remap every trakt-id-space reference to the matching tmdb id, while shows/movies still
-- carry both id columns side by side.
UPDATE show_progress sp
    JOIN shows s ON s.trakt_id = sp.trakt_show_id
    SET sp.trakt_show_id = s.tmdb_id;

UPDATE ratings r JOIN shows s ON r.item_type = 'show' AND s.trakt_id = r.trakt_id
    SET r.trakt_id = s.tmdb_id;
UPDATE ratings r JOIN movies m ON r.item_type = 'movie' AND m.trakt_id = r.trakt_id
    SET r.trakt_id = m.tmdb_id;
-- Note: ratings.item_type also allows 'episode', but there are no such rows today (0 in the
-- live dataset) and Trakt's flat episode ids have no direct TMDB analog -- if any ever exist
-- they're left as-is here (out of scope, would need per-episode id remapping).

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

-- Now safe to promote tmdb_id to the primary key and drop trakt_id -- every other table's
-- references have already been remapped above.
-- raw_json is KEPT -- still a useful raw-payload cache, but its meaning changes from
-- "Trakt's payload" to "TMDB's payload" now that SyncService's rewritten mapShow()/mapMovie()
-- json_encode()s the TMDB response into it instead.
ALTER TABLE shows DROP PRIMARY KEY, ADD PRIMARY KEY (tmdb_id);
ALTER TABLE shows MODIFY COLUMN tmdb_id INT UNSIGNED NOT NULL;
ALTER TABLE shows DROP COLUMN trakt_id;

ALTER TABLE movies DROP PRIMARY KEY, ADD PRIMARY KEY (tmdb_id);
ALTER TABLE movies MODIFY COLUMN tmdb_id INT UNSIGNED NOT NULL;
ALTER TABLE movies DROP COLUMN trakt_id;

-- Column renames -- values are already correct tmdb ids at this point, this only fixes names
-- -- followed by restoring each PRIMARY KEY dropped further up.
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

-- episode_watches (created empty in 008): FK now that shows.tmdb_id is the stable PK.
ALTER TABLE episode_watches
    ADD CONSTRAINT fk_episode_watches_show FOREIGN KEY (show_tmdb_id) REFERENCES shows (tmdb_id) ON DELETE CASCADE;

-- Everything Trakt-account-specific goes away: no more OAuth state, no more Lists.
DROP TABLE list_items;   -- must drop before lists (FK dependency)
DROP TABLE lists;
DROP TABLE trakt_tokens;

-- Clear the stale "Trakt 403" error left over from the last failed sync attempt so Settings
-- doesn't show a scary leftover error message after this migration.
UPDATE sync_state SET status = 'idle', last_error = NULL, last_warning = NULL WHERE resource = 'full';

-- season_structure's cached JSON shape changed (flat "episodeNumbers": [1,2,3] became
-- "episodes": [{"number":1,"firstAired":...}] -- SyncService needs each episode's air date
-- now to compute show_progress.next_episode_first_aired locally instead of asking Trakt for
-- it). Any structure cached under the old shape must be cleared so it rebuilds from TMDB.
UPDATE shows SET season_structure = NULL;
