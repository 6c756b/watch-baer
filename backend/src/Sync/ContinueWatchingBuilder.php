<?php

declare(strict_types=1);

namespace WatchBaer\Sync;

use WatchBaer\Db\Database;
use WatchBaer\Db\Repositories\SettingsRepository;
use WatchBaer\Db\Repositories\ShowRepository;

final class ContinueWatchingBuilder
{
    private const BASE_QUERY = "SELECT
            s.tmdb_id, s.slug, s.title, s.translations, s.poster_url, s.backdrop_url, s.genres,
            sp.aired, sp.completed, sp.last_watched_at,
            sp.next_episode_season, sp.next_episode_number,
            sp.next_episode_title, sp.next_episode_first_aired,
            " . ShowRepository::AVAILABLE . " AS available
        FROM show_progress sp
        JOIN shows s ON s.tmdb_id = sp.show_tmdb_id
        LEFT JOIN streaming_items st ON st.item_type = 'show' AND st.item_tmdb_id = s.tmdb_id
        -- completed > 0: only shows actually started. Watchlisted or library-only shows also
        -- get a show_progress row (with 0 watched), but they aren't something to continue.
        WHERE sp.completed > 0
          AND sp.completed < sp.aired
          AND sp.next_episode_first_aired IS NOT NULL
          AND sp.next_episode_first_aired <= CAST(@today AS DATE)
          AND sp.hidden = 0";

    public function build(string $sort = 'new'): array
    {
        $language = (new SettingsRepository())->getLanguage();

        $orderBy = $sort === 'waiting'
            ? 'sp.last_watched_at ASC'
            : 'sp.next_episode_first_aired DESC';

        $stmt = Database::pdo()->query(self::BASE_QUERY . " ORDER BY {$orderBy}");

        return array_map(fn ($row) => self::mapRow($row, $language), $stmt->fetchAll());
    }

    /** A single show, e.g. to return the current card state after a watch mutation. */
    public function buildOne(int $showTmdbId): ?array
    {
        $language = (new SettingsRepository())->getLanguage();
        $stmt = Database::pdo()->prepare(self::BASE_QUERY . ' AND s.tmdb_id = :id');
        $stmt->execute(['id' => $showTmdbId]);
        $row = $stmt->fetch();
        return $row ? self::mapRow($row, $language) : null;
    }

    private static function mapRow(array $row, string $language): array
    {
        $translations = json_decode($row['translations'] ?? '{}', true) ?? [];
        $title = $translations[$language]['title'] ?? $row['title'];

        return [
            'id' => (int) $row['tmdb_id'],
            'slug' => $row['slug'],
            'title' => $title,
            'posterUrl' => $row['poster_url'],
            'backdropUrl' => $row['backdrop_url'],
            'genres' => json_decode($row['genres'] ?? '[]', true) ?? [],
            'aired' => (int) $row['aired'],
            'completed' => (int) $row['completed'],
            'available' => (bool) $row['available'],
            'lastWatchedAt' => $row['last_watched_at'],
            'nextEpisode' => [
                'season' => (int) $row['next_episode_season'],
                'number' => (int) $row['next_episode_number'],
                'title' => $row['next_episode_title'],
                'firstAired' => $row['next_episode_first_aired'],
            ],
        ];
    }
}
