<?php

declare(strict_types=1);

namespace WatchBaer\Db\Repositories;

use WatchBaer\Db\Database;

final class CollectionRepository
{
    /** @param 'show'|'movie' $itemType -- season_number is always 0 for movies. */
    public function upsertOne(string $itemType, int $tmdbId, int $seasonNumber, string $collectedAtIso): void
    {
        $stmt = Database::pdo()->prepare(
            'INSERT INTO collection_items (item_type, item_tmdb_id, season_number, collected_at)
             VALUES (:item_type, :item_tmdb_id, :season_number, :collected_at)
             ON DUPLICATE KEY UPDATE collected_at = VALUES(collected_at)'
        );
        $stmt->execute([
            'item_type' => $itemType,
            'item_tmdb_id' => $tmdbId,
            'season_number' => $seasonNumber,
            'collected_at' => $collectedAtIso,
        ]);
    }

    public function deleteOne(string $itemType, int $tmdbId, int $seasonNumber): void
    {
        Database::pdo()->prepare(
            'DELETE FROM collection_items WHERE item_type = :item_type AND item_tmdb_id = :tmdb_id AND season_number = :season_number'
        )->execute(['item_type' => $itemType, 'tmdb_id' => $tmdbId, 'season_number' => $seasonNumber]);
    }

    /** @param 'show'|'movie' $itemType @param int[] $seasonNumbers */
    public function deleteSeasons(string $itemType, int $tmdbId, array $seasonNumbers): void
    {
        if ($seasonNumbers === []) {
            return;
        }
        $placeholders = implode(',', array_fill(0, count($seasonNumbers), '?'));
        Database::pdo()->prepare(
            "DELETE FROM collection_items WHERE item_type = ? AND item_tmdb_id = ? AND season_number IN ({$placeholders})"
        )->execute([$itemType, $tmdbId, ...$seasonNumbers]);
    }

    /** @param int[] $tmdbIds @return int[] the subset of movie tmdb IDs that are collected */
    public function collectedTmdbIds(array $tmdbIds): array
    {
        if ($tmdbIds === []) {
            return [];
        }
        $placeholders = implode(',', array_fill(0, count($tmdbIds), '?'));
        $stmt = Database::pdo()->prepare(
            "SELECT item_tmdb_id FROM collection_items
             WHERE item_type = 'movie' AND season_number = 0 AND item_tmdb_id IN ({$placeholders})"
        );
        $stmt->execute(array_values($tmdbIds));
        return array_map('intval', $stmt->fetchAll(\PDO::FETCH_COLUMN));
    }

    /** @return int[] collected season numbers for one show */
    public function collectedSeasons(int $showTmdbId): array
    {
        $stmt = Database::pdo()->prepare(
            "SELECT season_number FROM collection_items WHERE item_type = 'show' AND item_tmdb_id = :id ORDER BY season_number"
        );
        $stmt->execute(['id' => $showTmdbId]);
        return array_map('intval', $stmt->fetchAll(\PDO::FETCH_COLUMN));
    }
}
