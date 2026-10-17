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
