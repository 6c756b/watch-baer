<?php

declare(strict_types=1);

namespace WatchBaer\Db\Repositories;

use WatchBaer\Db\Database;
use WatchBaer\Db\FilterQueryBuilder;

final class MovieRepository
{
    use SyncedAtQueries;

    private const TABLE = 'movies';
    private const SETTLED_STATUSES = '"released", "canceled"';

    private const SORT_COLUMNS = [
        'title' => ['column' => 'm.title', 'defaultDir' => 'ASC'],
        'year' => ['column' => 'm.year', 'defaultDir' => 'DESC'],
        'rating' => ['column' => 'r.rating', 'defaultDir' => 'DESC'],
        'listed' => ['column' => 'wl.listed_at', 'defaultDir' => 'DESC'],
        'added' => ['column' => 'm.watched_at', 'defaultDir' => 'DESC'],
    ];

    // wl/ci/st are always LEFT JOINed (like ratings) so "is this on my watchlist"/"collected"/
    // "streamable" are generically available on every row, not just as a filter -- mirrors
    // ShowRepository's JOIN_LEFT. search()'s view/available filters turn them into filters via
    // a WHERE condition instead of a second, redundant JOIN.
    private const SELECT = "SELECT
            m.tmdb_id, m.slug, m.title, m.year, m.overview, m.status, m.genres,
            m.poster_url, m.backdrop_url, m.runtime, m.released, m.certification, m.translations,
            m.imdb_id, m.vote_average, m.vote_count, m.tmdb_collection,
            m.watched_at, wl.listed_at AS watchlist_listed_at, r.rating, ci.collected_at,
            st.added_at AS streaming_added_at, n.note
        FROM movies m
        LEFT JOIN watchlist_items wl ON wl.item_type = 'movie' AND wl.item_tmdb_id = m.tmdb_id
        LEFT JOIN ratings r ON r.item_type = 'movie' AND r.tmdb_id = m.tmdb_id
        LEFT JOIN collection_items ci ON ci.item_type = 'movie' AND ci.item_tmdb_id = m.tmdb_id AND ci.season_number = 0
        LEFT JOIN streaming_items st ON st.item_type = 'movie' AND st.item_tmdb_id = m.tmdb_id
        LEFT JOIN notes n ON n.item_type = 'movie' AND n.tmdb_id = m.tmdb_id";

    public function upsert(array $row): void
    {
        $stmt = Database::pdo()->prepare(
            'INSERT INTO movies (
                tmdb_id, slug, title, year, overview, status, genres,
                poster_url, backdrop_url, runtime, released, certification,
                imdb_id, vote_average, vote_count, tmdb_collection, watched_at, synced_at
            ) VALUES (
                :tmdb_id, :slug, :title, :year, :overview, :status, :genres,
                :poster_url, :backdrop_url, :runtime, :released, :certification,
                :imdb_id, :vote_average, :vote_count, :tmdb_collection, :watched_at, NOW()
            )
            ON DUPLICATE KEY UPDATE
                slug = VALUES(slug), title = VALUES(title), year = VALUES(year),
                overview = VALUES(overview), status = VALUES(status), genres = VALUES(genres),
                poster_url = COALESCE(VALUES(poster_url), poster_url),
                backdrop_url = COALESCE(VALUES(backdrop_url), backdrop_url),
                runtime = VALUES(runtime), released = VALUES(released),
                certification = VALUES(certification),
                imdb_id = VALUES(imdb_id), vote_average = VALUES(vote_average), vote_count = VALUES(vote_count),
                tmdb_collection = VALUES(tmdb_collection),
                watched_at = COALESCE(VALUES(watched_at), watched_at),
                synced_at = NOW()'
        );
        $stmt->execute($row);
    }

    /** @return int[] */
    public function allTmdbIds(): array
    {
        return array_map('intval', Database::pdo()->query('SELECT tmdb_id FROM movies')->fetchAll(\PDO::FETCH_COLUMN));
    }

    /** @param int[] $tmdbIds @return int[] the subset that's marked watched */
    public function watchedTmdbIds(array $tmdbIds): array
    {
        if ($tmdbIds === []) {
            return [];
        }
        $placeholders = implode(',', array_fill(0, count($tmdbIds), '?'));
        $stmt = Database::pdo()->prepare(
            "SELECT tmdb_id FROM movies WHERE watched_at IS NOT NULL AND tmdb_id IN ({$placeholders})"
        );
        $stmt->execute(array_values($tmdbIds));
        return array_map('intval', $stmt->fetchAll(\PDO::FETCH_COLUMN));
    }

    public function exists(int $tmdbId): bool
    {
        $stmt = Database::pdo()->prepare('SELECT 1 FROM movies WHERE tmdb_id = :id');
        $stmt->execute(['id' => $tmdbId]);
        return $stmt->fetchColumn() !== false;
    }

    public function isWatched(int $tmdbId): bool
    {
        $stmt = Database::pdo()->prepare('SELECT watched_at IS NOT NULL FROM movies WHERE tmdb_id = :id');
        $stmt->execute(['id' => $tmdbId]);
        return (bool) $stmt->fetchColumn();
    }

    /** @param ?string $watchedAt null = not watched */
    public function setWatchedAt(int $tmdbId, ?string $watchedAt): void
    {
        Database::pdo()->prepare(
            'UPDATE movies SET watched_at = :watched_at WHERE tmdb_id = :id'
        )->execute(['watched_at' => $watchedAt, 'id' => $tmdbId]);
    }

    /** Merges one language into the translations JSON column, without overwriting other languages. */
    public function mergeTranslation(int $tmdbId, string $language, ?string $title, ?string $overview): void
    {
        if ($title === null && $overview === null) {
            return;
        }
        $fragment = json_encode([$language => array_filter([
            'title' => $title,
            'overview' => $overview,
        ], fn ($v) => $v !== null)]);

        Database::pdo()->prepare(
            'UPDATE movies SET translations = JSON_MERGE_PATCH(COALESCE(translations, "{}"), :fragment) WHERE tmdb_id = :id'
        )->execute(['fragment' => $fragment, 'id' => $tmdbId]);
    }

    public function search(array $filters, string $sort = 'title', string $dir = '', string $language = 'en'): array
    {
        [$where, $params] = FilterQueryBuilder::build($filters, 'm');
        $view = $filters['view'] ?? 'all';
        $available = $filters['available'] ?? null;
        $joins = '';

        if (isset($filters['rating_min'])) {
            $where[] = 'r.rating >= :rating_min';
            $params['rating_min'] = $filters['rating_min'];
        }

        if ($view === 'watchlist') {
            $where[] = 'wl.listed_at IS NOT NULL';
        } elseif ($view === 'watched') {
            $where[] = 'm.watched_at IS NOT NULL';
        }

        // Available = owned or manually flagged as streamable.
        if ($available === 'yes') {
            $where[] = '(ci.collected_at IS NOT NULL OR st.added_at IS NOT NULL)';
        } elseif ($available === 'no') {
            $where[] = 'ci.collected_at IS NULL AND st.added_at IS NULL';
        }

        // 'listed' only resolves to a real column when watchlist_items is actually joined --
        // otherwise fall back to the default sort, same as any other unrecognized sort key.
        $sortKey = $sort === 'listed' && $view !== 'watchlist' ? 'title' : $sort;
        $sortDef = self::SORT_COLUMNS[$sortKey] ?? self::SORT_COLUMNS['title'];
        $direction = strtoupper($dir) === 'ASC' || strtoupper($dir) === 'DESC' ? strtoupper($dir) : $sortDef['defaultDir'];

        $sql = self::SELECT . $joins
            . ($where !== [] ? ' WHERE ' . implode(' AND ', $where) : '')
            . " ORDER BY {$sortDef['column']} {$direction}";

        $stmt = Database::pdo()->prepare($sql);
        $stmt->execute($params);
        return array_map(fn ($row) => self::mapCard($row, $language), $stmt->fetchAll());
    }

    /** Movie counterpart of ShowRepository::library(). @return array<int, array<string, mixed>> */
    public function library(string $language): array
    {
        $rows = Database::pdo()->query(self::SELECT)->fetchAll();
        return array_map(fn ($row) => self::mapLibraryItem($row, $language), $rows);
    }

    public function findOne(int $tmdbId, string $language = 'en'): ?array
    {
        $stmt = Database::pdo()->prepare(self::SELECT . ' WHERE m.tmdb_id = :id');
        $stmt->execute(['id' => $tmdbId]);
        $row = $stmt->fetch();
        return $row ? self::mapRow($row, $language) : null;
    }

    /** @param string $view 'watchlist' | 'watched' | anything else = all movies
     *  @return string[] */
    public function distinctGenres(string $view): array
    {
        $sql = match ($view) {
            'watchlist' => "SELECT m.genres FROM movies m JOIN watchlist_items wi ON wi.item_type = 'movie' AND wi.item_tmdb_id = m.tmdb_id",
            'watched' => 'SELECT genres FROM movies WHERE watched_at IS NOT NULL',
            default => 'SELECT genres FROM movies',
        };
        $raw = Database::pdo()->query($sql)->fetchAll(\PDO::FETCH_COLUMN);
        return FilterQueryBuilder::distinctGenres($raw);
    }

    /** The slim shape for list grids, see ShowRepository::mapCard(). */
    private static function mapCard(array $row, string $language): array
    {
        $translations = json_decode($row['translations'] ?? '{}', true) ?? [];

        return [
            'id' => (int) $row['tmdb_id'],
            'title' => $translations[$language]['title'] ?? $row['title'],
            'year' => $row['year'] !== null ? (int) $row['year'] : null,
            'status' => $row['status'],
            'genres' => json_decode($row['genres'] ?? '[]', true) ?? [],
            'posterUrl' => $row['poster_url'],
            'rating' => $row['rating'] !== null ? (int) $row['rating'] : null,
            'streaming' => $row['streaming_added_at'] !== null,
            'inCollection' => $row['collected_at'] !== null,
        ];
    }

    private static function mapLibraryItem(array $row, string $language): array
    {
        $listed = $row['watchlist_listed_at'] !== null;
        return [
            'type' => 'movie',
            ...array_diff_key(self::mapCard($row, $language), ['streaming' => 0, 'inCollection' => 0]),
            'backdropUrl' => $row['backdrop_url'],
            'voteAverage' => $row['vote_average'] !== null ? (float) $row['vote_average'] : null,
            'available' => $row['collected_at'] !== null || $row['streaming_added_at'] !== null,
            'listedAt' => $row['watchlist_listed_at'],
            'lastWatchedAt' => $row['watched_at'],
            'state' => $row['watched_at'] !== null ? 'done' : ($listed ? 'watchlist' : null),
            'episodes' => [],
            'progress' => null,
        ];
    }

    private static function mapRow(array $row, string $language = 'en'): array
    {
        $translations = json_decode($row['translations'] ?? '{}', true) ?? [];
        $translation = $translations[$language] ?? [];

        return [
            'id' => (int) $row['tmdb_id'],
            'slug' => $row['slug'],
            'title' => $translation['title'] ?? $row['title'],
            'year' => $row['year'] !== null ? (int) $row['year'] : null,
            'overview' => $translation['overview'] ?? $row['overview'],
            'status' => $row['status'],
            'genres' => json_decode($row['genres'] ?? '[]', true) ?? [],
            'posterUrl' => $row['poster_url'],
            'backdropUrl' => $row['backdrop_url'],
            'runtime' => $row['runtime'] !== null ? (int) $row['runtime'] : null,
            'released' => $row['released'],
            'certification' => $row['certification'],
            'imdbId' => $row['imdb_id'],
            'voteAverage' => $row['vote_average'] !== null ? (float) $row['vote_average'] : null,
            'voteCount' => $row['vote_count'] !== null ? (int) $row['vote_count'] : null,
            'tmdbCollection' => $row['tmdb_collection'] ? json_decode($row['tmdb_collection'], true) : null,
            'rating' => $row['rating'] !== null ? (int) $row['rating'] : null,
            'watchedAt' => $row['watched_at'],
            'onWatchlist' => $row['watchlist_listed_at'] !== null,
            'inCollection' => $row['collected_at'] !== null,
            'streaming' => $row['streaming_added_at'] !== null,
            'note' => $row['note'],
            'inLibrary' => true,
        ];
    }
}
