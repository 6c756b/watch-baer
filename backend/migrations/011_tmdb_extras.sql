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
