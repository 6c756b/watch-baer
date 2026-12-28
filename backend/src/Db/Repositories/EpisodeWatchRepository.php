<?php

declare(strict_types=1);

namespace WatchBaer\Db\Repositories;

use WatchBaer\Db\Database;

/** Per-episode watched state -- the local replacement for what used to be a live Trakt
 *  `/shows/:id/progress/watched` call on every page view. show_progress still holds the
 *  cached aggregate counts (aired/completed/next episode) for fast listing queries, but this
 *  table is now the source of truth those aggregates are recomputed from. */
final class EpisodeWatchRepository
{
    /** Episodes that are already marked keep their date.
     *  @param array<int, int[]> $episodesBySeason [season => episode numbers] */
    public function markMany(int $showTmdbId, array $episodesBySeason, string $watchedAt): void
    {
        $stmt = Database::pdo()->prepare(
            'INSERT INTO episode_watches (show_tmdb_id, season_number, episode_number, watched_at)
             VALUES (:show_tmdb_id, :season_number, :episode_number, :watched_at)
             ON DUPLICATE KEY UPDATE watched_at = watched_at'
        );
        foreach ($episodesBySeason as $season => $numbers) {
            foreach ($numbers as $number) {
                $stmt->execute([
                    'show_tmdb_id' => $showTmdbId,
                    'season_number' => $season,
                    'episode_number' => $number,
                    'watched_at' => $watchedAt,
                ]);
            }
        }
    }

    public function unmark(int $showTmdbId, int $season, int $episodeNumber): void
    {
        Database::pdo()->prepare(
            'DELETE FROM episode_watches WHERE show_tmdb_id = :show_tmdb_id AND season_number = :season_number AND episode_number = :episode_number'
        )->execute(['show_tmdb_id' => $showTmdbId, 'season_number' => $season, 'episode_number' => $episodeNumber]);
    }

    /** @return array<int, array<int, string>> [season => [episode number => watched_at]] */
    public function allForShow(int $showTmdbId): array
    {
        $stmt = Database::pdo()->prepare(
            'SELECT season_number, episode_number, watched_at FROM episode_watches WHERE show_tmdb_id = :show_tmdb_id'
        );
        $stmt->execute(['show_tmdb_id' => $showTmdbId]);

        $result = [];
        foreach ($stmt->fetchAll() as $row) {
            $result[(int) $row['season_number']][(int) $row['episode_number']] = $row['watched_at'];
        }
        return $result;
    }
}
