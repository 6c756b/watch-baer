<?php

declare(strict_types=1);

namespace WatchBaer\Db\Repositories;

use WatchBaer\Db\Database;

final class ProgressRepository
{
    public function upsert(array $row): void
    {
        $stmt = Database::pdo()->prepare(
            'INSERT INTO show_progress (
                show_tmdb_id, aired, completed, last_watched_at,
                last_episode_season, last_episode_number,
                next_episode_season, next_episode_number, next_episode_title, next_episode_first_aired,
                reset_at
            ) VALUES (
                :show_tmdb_id, :aired, :completed, :last_watched_at,
                :last_episode_season, :last_episode_number,
                :next_episode_season, :next_episode_number, :next_episode_title, :next_episode_first_aired,
                :reset_at
            )
            ON DUPLICATE KEY UPDATE
                aired = VALUES(aired), completed = VALUES(completed), last_watched_at = VALUES(last_watched_at),
                last_episode_season = VALUES(last_episode_season), last_episode_number = VALUES(last_episode_number),
                next_episode_season = VALUES(next_episode_season), next_episode_number = VALUES(next_episode_number),
                next_episode_title = VALUES(next_episode_title), next_episode_first_aired = VALUES(next_episode_first_aired),
                reset_at = VALUES(reset_at)'
        );
        $stmt->execute($row);
    }

    /** Watched episode count, 0 for a show without a progress row yet. */
    public function getCompleted(int $showTmdbId): int
    {
        $stmt = Database::pdo()->prepare('SELECT completed FROM show_progress WHERE show_tmdb_id = :id');
        $stmt->execute(['id' => $showTmdbId]);
        return (int) $stmt->fetchColumn();
    }

    /** @param int[] $showTmdbIds @return int[] the subset with any watched progress */
    public function watchedShowIds(array $showTmdbIds): array
    {
        if ($showTmdbIds === []) {
            return [];
        }
        $placeholders = implode(',', array_fill(0, count($showTmdbIds), '?'));
        $stmt = Database::pdo()->prepare(
            "SELECT show_tmdb_id FROM show_progress WHERE completed > 0 AND show_tmdb_id IN ({$placeholders})"
        );
        $stmt->execute(array_values($showTmdbIds));
        return array_map('intval', $stmt->fetchAll(\PDO::FETCH_COLUMN));
    }

    public function setHidden(int $showTmdbId, bool $hidden): void
    {
        Database::pdo()->prepare('UPDATE show_progress SET hidden = :hidden WHERE show_tmdb_id = :id')
            ->execute(['hidden' => $hidden ? 1 : 0, 'id' => $showTmdbId]);
    }
}
