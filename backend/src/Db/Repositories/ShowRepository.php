<?php

declare(strict_types=1);

namespace WatchBaer\Db\Repositories;

use WatchBaer\Db\Database;
use WatchBaer\Db\FilterQueryBuilder;
use WatchBaer\Support\Clock;

final class ShowRepository
{
    use SyncedAtQueries;

    private const TABLE = 'shows';
    private const SETTLED_STATUSES = '"ended", "canceled"';

    private const SORT_COLUMNS = [
        'title' => ['column' => 's.title', 'defaultDir' => 'ASC'],
        'year' => ['column' => 's.year', 'defaultDir' => 'DESC'],
        'rating' => ['column' => 'r.rating', 'defaultDir' => 'DESC'],
        'added' => ['column' => 'sp.last_watched_at', 'defaultDir' => 'DESC'],
        'listed' => ['column' => 'wl.listed_at', 'defaultDir' => 'DESC'],
    ];

    // "Where am I with this show", from the user's own progress rather than TMDB's status alone.
    // Started shows without open episodes (those are Continue Watching, see
    // ContinueWatchingBuilder): waiting for more, or done. Self-canceled (hidden) shows are in
    // neither, they only show up unfiltered.
    private const HAS_OPEN = '(sp.completed < sp.aired AND sp.next_episode_first_aired IS NOT NULL AND sp.next_episode_first_aired <= CAST(@today AS DATE))';
    private const PROGRESS_CONDITIONS = [
        // Caught up, but the show is still running: waiting for new episodes/seasons.
        'waiting' => "sp.hidden = 0 AND sp.completed > 0 AND NOT " . self::HAS_OPEN . " AND s.status NOT IN ('ended', 'canceled')",
        'done' => "sp.hidden = 0 AND sp.completed > 0 AND NOT " . self::HAS_OPEN . " AND s.status IN ('ended', 'canceled')",
    ];
    public const PROGRESS_FILTERS = ['waiting', 'done'];

    // Available = owned (any collected season) or manually flagged as streamable. Public: Continue
    // Watching tints by the same rule. Expects the `s` (shows) and `st` (streaming_items) aliases.
    public const AVAILABLE = "(st.added_at IS NOT NULL OR EXISTS (SELECT 1 FROM collection_items ci WHERE ci.item_type = 'show' AND ci.item_tmdb_id = s.tmdb_id))";

    private const SELECT_COLUMNS = "SELECT
            s.tmdb_id, s.slug, s.title, s.year, s.overview, s.status, s.network, s.runtime,
            s.genres, s.poster_url, s.backdrop_url, s.aired_episodes, s.certification, s.translations,
            s.imdb_id, s.vote_average, s.vote_count,
            sp.aired, sp.completed, sp.last_watched_at, sp.hidden,
            sp.last_episode_season, sp.last_episode_number,
            sp.next_episode_season, sp.next_episode_number, sp.next_episode_title, sp.next_episode_first_aired,
            wl.listed_at AS watchlist_listed_at,
            st.added_at AS streaming_added_at,
            r.rating,
            (SELECT GROUP_CONCAT(season_number) FROM collection_items
             WHERE item_type = 'show' AND item_tmdb_id = s.tmdb_id) AS collected_seasons,
            n.note
        FROM shows s";

    // findOne() always uses this -- a show must be reachable by its detail page regardless
    // of watched status (e.g. clicked from the Watchlist), so it never filters on progress.
    // watchlist_items is always LEFT JOINed (like ratings) so "is this on my watchlist" is
    // generically available, not just as a filter -- search()'s watchlist_only mode below
    // turns it into a filter via a WHERE condition instead of a second, redundant JOIN.
    // collected_seasons is a correlated subquery in SELECT_COLUMNS above, not a JOIN --
    // a show can have several collected seasons (1:many), and a plain JOIN would duplicate
    // the show row once per collected season.
    private const JOIN_LEFT = "
        LEFT JOIN show_progress sp ON sp.show_tmdb_id = s.tmdb_id
        LEFT JOIN watchlist_items wl ON wl.item_type = 'show' AND wl.item_tmdb_id = s.tmdb_id
        LEFT JOIN streaming_items st ON st.item_type = 'show' AND st.item_tmdb_id = s.tmdb_id
        LEFT JOIN ratings r ON r.item_type = 'show' AND r.tmdb_id = s.tmdb_id
        LEFT JOIN notes n ON n.item_type = 'show' AND n.tmdb_id = s.tmdb_id";

    // search() uses this by default (the library listing) -- "watched" is defined as
    // "has a show_progress row", which is only ever created by syncShow()/watch mutations.
    private const JOIN_INNER = "
        JOIN show_progress sp ON sp.show_tmdb_id = s.tmdb_id
        LEFT JOIN watchlist_items wl ON wl.item_type = 'show' AND wl.item_tmdb_id = s.tmdb_id
        LEFT JOIN streaming_items st ON st.item_type = 'show' AND st.item_tmdb_id = s.tmdb_id
        LEFT JOIN ratings r ON r.item_type = 'show' AND r.tmdb_id = s.tmdb_id
        LEFT JOIN notes n ON n.item_type = 'show' AND n.tmdb_id = s.tmdb_id";

    public function upsert(array $row): void
    {
        $stmt = Database::pdo()->prepare(
            'INSERT INTO shows (
                tmdb_id, slug, title, year, overview, status, network, runtime,
                first_aired, genres, poster_url, backdrop_url, aired_episodes, certification,
                imdb_id, vote_average, vote_count, synced_at
            ) VALUES (
                :tmdb_id, :slug, :title, :year, :overview, :status, :network, :runtime,
                :first_aired, :genres, :poster_url, :backdrop_url, :aired_episodes, :certification,
                :imdb_id, :vote_average, :vote_count, NOW()
            )
            ON DUPLICATE KEY UPDATE
                slug = VALUES(slug), title = VALUES(title), year = VALUES(year),
                overview = VALUES(overview), status = VALUES(status), network = VALUES(network),
                runtime = VALUES(runtime), first_aired = VALUES(first_aired), genres = VALUES(genres),
                poster_url = COALESCE(VALUES(poster_url), poster_url),
                backdrop_url = COALESCE(VALUES(backdrop_url), backdrop_url),
                aired_episodes = VALUES(aired_episodes), certification = VALUES(certification),
                imdb_id = VALUES(imdb_id), vote_average = VALUES(vote_average), vote_count = VALUES(vote_count),
                synced_at = NOW()'
        );
        $stmt->execute($row);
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
            'UPDATE shows SET translations = JSON_MERGE_PATCH(COALESCE(translations, "{}"), :fragment) WHERE tmdb_id = :id'
        )->execute(['fragment' => $fragment, 'id' => $tmdbId]);
    }

    /** @return array<int, array<int, string>> [season => [episode number => title]] for one language */
    public function getEpisodeTranslations(int $tmdbId, string $language): array
    {
        $stmt = Database::pdo()->prepare('SELECT episode_translations FROM shows WHERE tmdb_id = :id');
        $stmt->execute(['id' => $tmdbId]);
        $json = $stmt->fetchColumn();
        $all = $json ? (json_decode($json, true) ?? []) : [];
        return $all[$language] ?? [];
    }

    /**
     * Merges episode titles for one language into the episode_translations JSON column,
     * without overwriting other languages or already-cached seasons.
     *
     * @param array<int, array<int, string>> $titlesBySeasonAndEpisode
     */
    public function mergeEpisodeTranslations(int $tmdbId, string $language, array $titlesBySeasonAndEpisode): void
    {
        if ($titlesBySeasonAndEpisode === []) {
            return;
        }
        $fragment = json_encode([$language => $titlesBySeasonAndEpisode]);
        Database::pdo()->prepare(
            'UPDATE shows SET episode_translations = JSON_MERGE_PATCH(COALESCE(episode_translations, "{}"), :fragment) WHERE tmdb_id = :id'
        )->execute(['fragment' => $fragment, 'id' => $tmdbId]);
    }

    /** @return array<int, string> [season number => overview] for one language */
    public function getSeasonOverviews(int $tmdbId, string $language): array
    {
        $stmt = Database::pdo()->prepare('SELECT season_overviews FROM shows WHERE tmdb_id = :id');
        $stmt->execute(['id' => $tmdbId]);
        $json = $stmt->fetchColumn();
        $all = $json ? (json_decode($json, true) ?? []) : [];
        return $all[$language] ?? [];
    }

    /**
     * Merges season overviews for one language into the season_overviews JSON column, without
     * overwriting other languages or already-cached seasons.
     *
     * @param array<int, string> $overviewsBySeason [season number => overview]
     */
    public function mergeSeasonOverviews(int $tmdbId, string $language, array $overviewsBySeason): void
    {
        if ($overviewsBySeason === []) {
            return;
        }
        $fragment = json_encode([$language => $overviewsBySeason]);
        Database::pdo()->prepare(
            'UPDATE shows SET season_overviews = JSON_MERGE_PATCH(COALESCE(season_overviews, "{}"), :fragment) WHERE tmdb_id = :id'
        )->execute(['fragment' => $fragment, 'id' => $tmdbId]);
    }

    /** @return array{airedEpisodes: ?int, seasons: array<int, array{number:int, year:?int, episodes: array<int, array{number:int, firstAired:?string}>}>}|null */
    public function getSeasonStructure(int $tmdbId): ?array
    {
        $stmt = Database::pdo()->prepare('SELECT season_structure FROM shows WHERE tmdb_id = :id');
        $stmt->execute(['id' => $tmdbId]);
        $json = $stmt->fetchColumn();
        return $json ? json_decode($json, true) : null;
    }

    public function updateSeasonStructure(int $tmdbId, array $structure): void
    {
        Database::pdo()->prepare(
            'UPDATE shows SET season_structure = :structure WHERE tmdb_id = :id'
        )->execute(['structure' => json_encode($structure), 'id' => $tmdbId]);
    }

    /** @return int[] */
    public function allTmdbIds(): array
    {
        return array_map('intval', Database::pdo()->query('SELECT tmdb_id FROM shows')->fetchAll(\PDO::FETCH_COLUMN));
    }

    public function exists(int $tmdbId): bool
    {
        $stmt = Database::pdo()->prepare('SELECT 1 FROM shows WHERE tmdb_id = :id');
        $stmt->execute(['id' => $tmdbId]);
        return $stmt->fetchColumn() !== false;
    }

    public function getStatus(int $tmdbId): ?string
    {
        $stmt = Database::pdo()->prepare('SELECT status FROM shows WHERE tmdb_id = :id');
        $stmt->execute(['id' => $tmdbId]);
        $status = $stmt->fetchColumn();
        return $status !== false ? $status : null;
    }

    public function getAiredEpisodes(int $tmdbId): ?int
    {
        $stmt = Database::pdo()->prepare('SELECT aired_episodes FROM shows WHERE tmdb_id = :id');
        $stmt->execute(['id' => $tmdbId]);
        $value = $stmt->fetchColumn();
        return $value !== null && $value !== false ? (int) $value : null;
    }

    public function search(array $filters, string $sort = 'title', string $dir = '', string $language = 'en'): array
    {
        [$where, $params] = FilterQueryBuilder::build($filters, 's');
        $watchlistOnly = ($filters['view'] ?? null) === 'watchlist';
        $available = $filters['available'] ?? null;
        // available also needs JOIN_LEFT: an owned/streamable show that was never synced has no
        // show_progress row, so JOIN_INNER would silently exclude it.
        $joins = ($watchlistOnly || $available === 'yes') ? self::JOIN_LEFT : self::JOIN_INNER;

        if (isset($filters['rating_min'])) {
            $where[] = 'r.rating >= :rating_min';
            $params['rating_min'] = $filters['rating_min'];
        }

        if ($watchlistOnly) {
            $where[] = 'wl.listed_at IS NOT NULL';
        }

        if (isset($filters['progress'])) {
            $where[] = '(' . self::PROGRESS_CONDITIONS[$filters['progress']] . ')';
        }

        // Shows the user canceled themselves (hidden) only belong under "All": by TMDB status
        // they'd otherwise land under "Ongoing", which is exactly what they no longer are.
        // sp is NULL for never-watched watchlist shows (JOIN_LEFT), those count as not hidden.
        if (!empty($filters['statuses'])) {
            $where[] = '(sp.hidden IS NULL OR sp.hidden = 0)';
        }

        // EXISTS for the collection, not a join, to avoid duplicating the show row for
        // multi-season-collected shows.
        if ($available !== null) {
            $where[] = ($available === 'no' ? 'NOT ' : '') . self::AVAILABLE;
        }

        // 'listed' only resolves to a real column when watchlist_items is actually joined --
        // otherwise fall back to the default sort, same as any other unrecognized sort key.
        $sortKey = $sort === 'listed' && !$watchlistOnly ? 'title' : $sort;
        $sortDef = self::SORT_COLUMNS[$sortKey] ?? self::SORT_COLUMNS['title'];
        $direction = strtoupper($dir) === 'ASC' || strtoupper($dir) === 'DESC' ? strtoupper($dir) : $sortDef['defaultDir'];

        $sql = self::SELECT_COLUMNS . $joins
            . ($where !== [] ? ' WHERE ' . implode(' AND ', $where) : '')
            . " ORDER BY {$sortDef['column']} {$direction}";

        $stmt = Database::pdo()->prepare($sql);
        $stmt->execute($params);
        return array_map(fn ($row) => self::mapCard($row, $language), $stmt->fetchAll());
    }

    /** Every show at once, slim, for clients that filter and sort locally (GET /library). `state`
     *  is built from the same conditions as the list tabs, so both always agree.
     *  @return array<int, array<string, mixed>> */
    public function library(string $language): array
    {
        $state = "CASE
            WHEN " . self::PROGRESS_CONDITIONS['waiting'] . " THEN 'waiting'
            WHEN " . self::PROGRESS_CONDITIONS['done'] . " THEN 'done'
            WHEN sp.hidden = 0 AND sp.completed > 0 AND " . self::HAS_OPEN . " THEN 'watching'
            WHEN wl.listed_at IS NOT NULL THEN 'watchlist'
        END";
        $rows = Database::pdo()->query(
            "SELECT s.tmdb_id, s.title, s.translations, s.year, s.status, s.genres, s.poster_url, s.backdrop_url,
                s.vote_average, s.season_structure, sp.aired, sp.completed, sp.hidden, sp.last_watched_at,
                sp.next_episode_season, sp.next_episode_number, sp.next_episode_title, sp.next_episode_first_aired,
                wl.listed_at, r.rating, " . self::AVAILABLE . " AS available, {$state} AS state
            FROM shows s" . self::JOIN_LEFT
        )->fetchAll();
        return array_map(fn ($row) => self::mapLibraryItem($row, $language), $rows);
    }

    public function findOne(int $tmdbId, string $language = 'en'): ?array
    {
        $stmt = Database::pdo()->prepare(self::SELECT_COLUMNS . self::JOIN_LEFT . ' WHERE s.tmdb_id = :id');
        $stmt->execute(['id' => $tmdbId]);
        $row = $stmt->fetch();
        return $row ? self::mapRow($row, $language) : null;
    }

    /** @param string $view 'watchlist', anything else = all shows
     *  @return string[] */
    public function distinctGenres(string $view): array
    {
        $sql = $view === 'watchlist'
            ? "SELECT s.genres FROM shows s JOIN watchlist_items wi ON wi.item_type = 'show' AND wi.item_tmdb_id = s.tmdb_id"
            : 'SELECT s.genres FROM shows s JOIN show_progress sp ON sp.show_tmdb_id = s.tmdb_id';
        $raw = Database::pdo()->query($sql)->fetchAll(\PDO::FETCH_COLUMN);
        return FilterQueryBuilder::distinctGenres($raw);
    }

    /** The slim shape for list grids: only what a card renders (title, poster, meta line,
     *  progress bar, availability tint). Overview etc. come with the detail page's own fetch,
     *  dropping them roughly halves a list response. */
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
            'collectedSeasons' => $row['collected_seasons'] ? array_map('intval', explode(',', $row['collected_seasons'])) : [],
            'progress' => $row['aired'] !== null ? [
                'aired' => (int) $row['aired'],
                'completed' => (int) $row['completed'],
                'hidden' => (bool) $row['hidden'],
            ] : null,
        ];
    }

    private static function mapLibraryItem(array $row, string $language): array
    {
        $translations = json_decode($row['translations'] ?? '{}', true) ?? [];
        $structure = json_decode($row['season_structure'] ?? '{}', true) ?? [];

        // show_progress.aired also counts announced episodes, "still open" must not.
        $today = Clock::today();
        $out = 0;
        $episodes = [];
        foreach ($structure['seasons'] ?? [] as $season) {
            foreach ($season['episodes'] as $episode) {
                $firstAired = !empty($episode['firstAired']) ? substr($episode['firstAired'], 0, 10) : null;
                $out += $firstAired !== null && $firstAired <= $today ? 1 : 0;
                $episodes[] = [$season['number'], $episode['number'], $firstAired];
            }
        }

        return [
            'type' => 'show',
            'id' => (int) $row['tmdb_id'],
            'title' => $translations[$language]['title'] ?? $row['title'],
            'year' => $row['year'] !== null ? (int) $row['year'] : null,
            'status' => $row['status'],
            'genres' => json_decode($row['genres'] ?? '[]', true) ?? [],
            'posterUrl' => $row['poster_url'],
            'backdropUrl' => $row['backdrop_url'],
            'rating' => $row['rating'] !== null ? (int) $row['rating'] : null,
            'voteAverage' => $row['vote_average'] !== null ? (float) $row['vote_average'] : null,
            'available' => (bool) $row['available'],
            'listedAt' => $row['listed_at'],
            'lastWatchedAt' => $row['last_watched_at'],
            'state' => $row['state'],
            // Tuples instead of objects: with thousands of episodes the keys would triple the size.
            'episodes' => $episodes,
            'progress' => $row['aired'] !== null ? [
                'aired' => (int) $row['aired'],
                'completed' => (int) $row['completed'],
                'open' => max(0, $out - (int) $row['completed']),
                'hidden' => (bool) $row['hidden'],
                'nextEpisode' => $row['next_episode_season'] !== null ? [
                    'season' => (int) $row['next_episode_season'],
                    'number' => (int) $row['next_episode_number'],
                    'title' => $row['next_episode_title'],
                    'firstAired' => $row['next_episode_first_aired'],
                ] : null,
            ] : null,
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
            'network' => $row['network'],
            'runtime' => $row['runtime'] !== null ? (int) $row['runtime'] : null,
            'genres' => json_decode($row['genres'] ?? '[]', true) ?? [],
            'posterUrl' => $row['poster_url'],
            'backdropUrl' => $row['backdrop_url'],
            'airedEpisodes' => $row['aired_episodes'] !== null ? (int) $row['aired_episodes'] : null,
            'certification' => $row['certification'],
            'imdbId' => $row['imdb_id'],
            'voteAverage' => $row['vote_average'] !== null ? (float) $row['vote_average'] : null,
            'voteCount' => $row['vote_count'] !== null ? (int) $row['vote_count'] : null,
            'rating' => $row['rating'] !== null ? (int) $row['rating'] : null,
            'onWatchlist' => $row['watchlist_listed_at'] !== null,
            'streaming' => $row['streaming_added_at'] !== null,
            'collectedSeasons' => $row['collected_seasons'] ? array_map('intval', explode(',', $row['collected_seasons'])) : [],
            'note' => $row['note'],
            'inLibrary' => true,
            'progress' => $row['aired'] !== null ? [
                'aired' => (int) $row['aired'],
                'completed' => (int) $row['completed'],
                'lastWatchedAt' => $row['last_watched_at'],
                'hidden' => (bool) $row['hidden'],
                'lastEpisode' => $row['last_episode_season'] !== null ? [
                    'season' => (int) $row['last_episode_season'],
                    'number' => (int) $row['last_episode_number'],
                ] : null,
                'nextEpisode' => $row['next_episode_season'] !== null ? [
                    'season' => (int) $row['next_episode_season'],
                    'number' => (int) $row['next_episode_number'],
                    'title' => $row['next_episode_title'],
                    'firstAired' => $row['next_episode_first_aired'],
                ] : null,
            ] : null,
        ];
    }
}
