<?php

declare(strict_types=1);

namespace WatchBaer\Db\Repositories;

use WatchBaer\Db\Database;

final class WatchlistRepository
{
    public function upsertOne(string $itemType, int $tmdbId, string $listedAt): void
    {
        $stmt = Database::pdo()->prepare(
            'INSERT INTO watchlist_items (item_type, item_tmdb_id, listed_at) VALUES (:item_type, :item_tmdb_id, :listed_at)
             ON DUPLICATE KEY UPDATE listed_at = VALUES(listed_at)'
        );
        $stmt->execute(['item_type' => $itemType, 'item_tmdb_id' => $tmdbId, 'listed_at' => $listedAt]);
    }

    /** Adds the item unless it's already listed -- keeps an existing listed_at, so automatic
     *  additions don't reorder the "recently added" sort. @param 'show'|'movie' $itemType */
    public function addIfMissing(string $itemType, int $tmdbId, string $listedAt): void
    {
        Database::pdo()->prepare(
            'INSERT IGNORE INTO watchlist_items (item_type, item_tmdb_id, listed_at) VALUES (:item_type, :item_tmdb_id, :listed_at)'
        )->execute(['item_type' => $itemType, 'item_tmdb_id' => $tmdbId, 'listed_at' => $listedAt]);
    }

    /** @param 'show'|'movie' $itemType @param int[] $tmdbIds @return int[] the subset already on the watchlist */
    public function watchlistedTmdbIds(string $itemType, array $tmdbIds): array
    {
        if ($tmdbIds === []) {
            return [];
        }
        $placeholders = implode(',', array_fill(0, count($tmdbIds), '?'));
        $stmt = Database::pdo()->prepare(
            "SELECT item_tmdb_id FROM watchlist_items WHERE item_type = ? AND item_tmdb_id IN ({$placeholders})"
        );
        $stmt->execute([$itemType, ...$tmdbIds]);
        return array_map('intval', $stmt->fetchAll(\PDO::FETCH_COLUMN));
    }

    public function deleteOne(string $itemType, int $tmdbId): void
    {
        Database::pdo()->prepare('DELETE FROM watchlist_items WHERE item_type = :item_type AND item_tmdb_id = :tmdb_id')
            ->execute(['item_type' => $itemType, 'tmdb_id' => $tmdbId]);
    }
}
