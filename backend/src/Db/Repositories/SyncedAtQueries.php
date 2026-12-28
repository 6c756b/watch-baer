<?php

declare(strict_types=1);

namespace WatchBaer\Db\Repositories;

use WatchBaer\Db\Database;

/**
 * Metadata freshness queries on `synced_at`, shared by ShowRepository and MovieRepository.
 * The using class defines TABLE and SETTLED_STATUSES (statuses that practically never change
 * anymore, refreshed on the long interval; everything else uses the short one).
 */
trait SyncedAtQueries
{
    /** true when the item is in the local library and its metadata is older than $maxAgeHours.
     *  false for items that aren't local at all (previews), there's nothing to refresh there. */
    public function isRefreshDue(int $tmdbId, int $maxAgeHours): bool
    {
        $stmt = Database::pdo()->prepare(
            'SELECT 1 FROM ' . self::TABLE . '
             WHERE tmdb_id = :id AND (synced_at IS NULL OR synced_at < NOW() - INTERVAL :hours HOUR)'
        );
        $stmt->execute(['id' => $tmdbId, 'hours' => $maxAgeHours]);
        return $stmt->fetchColumn() !== false;
    }

    /** Ids whose metadata is due for a background refresh, never-synced first, then oldest.
     *  @return int[] */
    public function dueForRefresh(int $activeHours, int $settledHours, int $limit): array
    {
        return array_map('intval', Database::pdo()->query(
            'SELECT tmdb_id FROM ' . self::TABLE . ' WHERE ' . self::refreshDueCondition($activeHours, $settledHours)
            . ' ORDER BY synced_at IS NOT NULL, synced_at LIMIT ' . max(1, $limit)
        )->fetchAll(\PDO::FETCH_COLUMN));
    }

    public function countDueForRefresh(int $activeHours, int $settledHours): int
    {
        return (int) Database::pdo()
            ->query('SELECT COUNT(*) FROM ' . self::TABLE . ' WHERE ' . self::refreshDueCondition($activeHours, $settledHours))
            ->fetchColumn();
    }

    /** Marks items as refreshed without new data -- only for ids TMDB answered 404 for (deleted
     *  or merged entries), so they can't occupy a slot in every background batch. They're tried
     *  again once their regular refresh interval has passed. @param int[] $tmdbIds */
    public function touchSynced(array $tmdbIds): void
    {
        if ($tmdbIds === []) {
            return;
        }
        $placeholders = implode(',', array_fill(0, count($tmdbIds), '?'));
        Database::pdo()
            ->prepare('UPDATE ' . self::TABLE . " SET synced_at = NOW() WHERE tmdb_id IN ($placeholders)")
            ->execute(array_values($tmdbIds));
    }

    /** Both values are ints, inlined because the interval length depends on each row's status. */
    private static function refreshDueCondition(int $activeHours, int $settledHours): string
    {
        return sprintf(
            '(synced_at IS NULL OR synced_at < NOW() - INTERVAL IF(status IN (%s), %d, %d) HOUR)',
            self::SETTLED_STATUSES,
            $settledHours,
            $activeHours
        );
    }
}
