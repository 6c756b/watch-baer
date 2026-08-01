<?php

namespace WatchBaer\Db\Repositories;

use WatchBaer\Db\Database;
use WatchBaer\Db\FilterQueryBuilder;

final class MovieRepository
{
    private const SORT_COLUMNS = [
        'title' => ['column' => 'm.title', 'defaultDir' => 'ASC'],
        'year' => ['column' => 'm.year', 'defaultDir' => 'DESC'],
        'rating' => ['column' => 'r.rating', 'defaultDir' => 'DESC'],
        'listed' => ['column' => 'wl.listed_at', 'defaultDir' => 'DESC'],
    ];

    // wl/ci are always LEFT JOINed (like ratings) so "is this on my watchlist"/"is this
    // collected" are generically available on every row, not just as a filter -- mirrors
    // ShowRepository's JOIN_LEFT. search()'s watchlist_only/collection_only modes turn them
    // into filters via a WHERE condition instead of a second, redundant JOIN.
    private const SELECT = "SELECT
            m.tmdb_id, m.slug, m.title, m.year, m.overview, m.status, m.genres,
            m.poster_url, m.backdrop_url, m.runtime, m.released, m.certification, m.translations,
            m.imdb_id, m.vote_average, m.vote_count, m.tmdb_collection,
            m.watched_at, wl.listed_at AS watchlist_listed_at, r.rating, ci.collected_at, n.note
        FROM movies m
        LEFT JOIN watchlist_items wl ON wl.item_type = 'movie' AND wl.item_tmdb_id = m.tmdb_id
        LEFT JOIN ratings r ON r.item_type = 'movie' AND r.tmdb_id = m.tmdb_id
        LEFT JOIN collection_items ci ON ci.item_type = 'movie' AND ci.item_tmdb_id = m.tmdb_id AND ci.season_number = 0
        LEFT JOIN notes n ON n.item_type = 'movie' AND n.tmdb_id = m.tmdb_id";

    public function upsert(array $row): void
    {
        $stmt = Database::pdo()->prepare(
            'INSERT INTO movies (
                tmdb_id, slug, title, year, overview, status, genres,
                poster_url, backdrop_url, runtime, released, certification,
                imdb_id, vote_average, vote_count, tmdb_collection, raw_json, watched_at
            ) VALUES (
                :tmdb_id, :slug, :title, :year, :overview, :status, :genres,
                :poster_url, :backdrop_url, :runtime, :released, :certification,
                :imdb_id, :vote_average, :vote_count, :tmdb_collection, :raw_json, :watched_at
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
                raw_json = VALUES(raw_json),
                watched_at = COALESCE(VALUES(watched_at), watched_at)'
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

    public function markWatched(int $tmdbId, string $watchedAtIso): void
    {
        Database::pdo()->prepare(
            'UPDATE movies SET watched_at = :watched_at WHERE tmdb_id = :id'
        )->execute(['watched_at' => $watchedAtIso, 'id' => $tmdbId]);
    }

    public function updateImages(int $tmdbId, ?string $posterUrl, ?string $backdropUrl): void
    {
        Database::pdo()->prepare(
            'UPDATE movies SET
                poster_url = COALESCE(:poster_url, poster_url),
                backdrop_url = COALESCE(:backdrop_url, backdrop_url)
             WHERE tmdb_id = :id'
        )->execute(['poster_url' => $posterUrl, 'backdrop_url' => $backdropUrl, 'id' => $tmdbId]);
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
        $watchlistOnly = !empty($filters['watchlist_only']);
        $collectionOnly = !empty($filters['collection_only']);
        $joins = '';

        if (isset($filters['rating_min'])) {
            $where[] = 'r.rating >= :rating_min';
            $params['rating_min'] = $filters['rating_min'];
        }

        if ($watchlistOnly) {
            $where[] = 'wl.listed_at IS NOT NULL';
        } elseif ($collectionOnly) {
            $where[] = 'ci.collected_at IS NOT NULL';
        } else {
            $where[] = 'm.watched_at IS NOT NULL';
        }

        // 'listed' only resolves to a real column when watchlist_items is actually joined --
        // otherwise fall back to the default sort, same as any other unrecognized sort key.
        $sortKey = $sort === 'listed' && !$watchlistOnly ? 'title' : $sort;
        $sortDef = self::SORT_COLUMNS[$sortKey] ?? self::SORT_COLUMNS['title'];
        $direction = strtoupper($dir) === 'ASC' || strtoupper($dir) === 'DESC' ? strtoupper($dir) : $sortDef['defaultDir'];

        $sql = self::SELECT . $joins
            . ($where !== [] ? ' WHERE ' . implode(' AND ', $where) : '')
            . " ORDER BY {$sortDef['column']} {$direction}";

        $stmt = Database::pdo()->prepare($sql);
        $stmt->execute($params);
        return array_map(fn ($row) => self::mapRow($row, $language), $stmt->fetchAll());
    }

    public function findOne(int $tmdbId, string $language = 'en'): ?array
    {
        $stmt = Database::pdo()->prepare(self::SELECT . ' WHERE m.tmdb_id = :id');
        $stmt->execute(['id' => $tmdbId]);
        $row = $stmt->fetch();
        return $row ? self::mapRow($row, $language) : null;
    }

    /** @return string[] */
    public function distinctGenres(bool $watchlistOnly = false, bool $collectionOnly = false): array
    {
        $sql = match (true) {
            $watchlistOnly => "SELECT m.genres FROM movies m JOIN watchlist_items wi ON wi.item_type = 'movie' AND wi.item_tmdb_id = m.tmdb_id",
            $collectionOnly => "SELECT m.genres FROM movies m JOIN collection_items ci ON ci.item_type = 'movie' AND ci.item_tmdb_id = m.tmdb_id AND ci.season_number = 0",
            default => 'SELECT genres FROM movies WHERE watched_at IS NOT NULL',
        };
        $raw = Database::pdo()->query($sql)->fetchAll(\PDO::FETCH_COLUMN);
        return FilterQueryBuilder::distinctGenres($raw);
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
            'note' => $row['note'],
            'inLibrary' => true,
        ];
    }
}
