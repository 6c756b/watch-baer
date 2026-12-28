<?php

declare(strict_types=1);

namespace WatchBaer\Db\Repositories;

use WatchBaer\Db\Database;

/** The user's manual "I can watch this via streaming" flag, see 014_streaming_and_watchlist_cleanup.sql. */
final class StreamingRepository
{
    /** @param 'show'|'movie' $itemType */
    public function upsertOne(string $itemType, int $tmdbId, string $addedAtIso): void
    {
        Database::pdo()->prepare(
            'INSERT INTO streaming_items (item_type, item_tmdb_id, added_at) VALUES (:item_type, :item_tmdb_id, :added_at)
             ON DUPLICATE KEY UPDATE added_at = VALUES(added_at)'
        )->execute(['item_type' => $itemType, 'item_tmdb_id' => $tmdbId, 'added_at' => $addedAtIso]);
    }

    /** @param 'show'|'movie' $itemType */
    public function deleteOne(string $itemType, int $tmdbId): void
    {
        Database::pdo()->prepare('DELETE FROM streaming_items WHERE item_type = :item_type AND item_tmdb_id = :tmdb_id')
            ->execute(['item_type' => $itemType, 'tmdb_id' => $tmdbId]);
    }
}
