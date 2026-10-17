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
