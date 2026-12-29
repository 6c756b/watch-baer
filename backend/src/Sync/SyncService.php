<?php

declare(strict_types=1);

namespace WatchBaer\Sync;

use RuntimeException;
use Throwable;
use WatchBaer\Db\Database;
use WatchBaer\Db\Repositories\CollectionRepository;
use WatchBaer\Db\Repositories\EpisodeWatchRepository;
use WatchBaer\Db\Repositories\MovieRepository;
use WatchBaer\Db\Repositories\ProgressRepository;
use WatchBaer\Db\Repositories\RatingRepository;
use WatchBaer\Db\Repositories\SettingsRepository;
use WatchBaer\Db\Repositories\ShowRepository;
use WatchBaer\Db\Repositories\StreamingRepository;
use WatchBaer\Db\Repositories\SyncStateRepository;
use WatchBaer\Db\Repositories\WatchlistRepository;
use WatchBaer\Support\ApiException;
use WatchBaer\Support\Clock;
use WatchBaer\Support\Languages;
use WatchBaer\Tmdb\TmdbClient;
use WatchBaer\Tmdb\TmdbUnavailableException;

final class SyncService
{
    /** Only seed the recommendations approximation from ratings the user genuinely liked --
     *  a low rating carries no "more like this" signal. */
    private const RECOMMENDATION_MIN_RATING = 7;
    private const RECOMMENDATION_SEED_LIMIT = 20;
    /** What TMDB's users think. An average of only a few votes says nothing. */
    private const RECOMMENDATION_MIN_VOTE_AVERAGE = 6.5;
    private const RECOMMENDATION_MIN_VOTE_COUNT = 100;

    /** Max metadata age before an item counts as stale: opening its detail page always uses
     *  the short interval, the background refresh uses it only for still-running shows and
     *  unreleased movies (new episodes, air/release dates). Ended shows and released movies
     *  practically never change, so the background refresh only revisits them monthly. */
    private const REFRESH_ACTIVE_HOURS = 24;
    private const REFRESH_SETTLED_HOURS = 30 * 24;

    /** TMDB often corrects titles and dates shortly after an episode aired. */
    private const RECENT_EPISODE_DAYS = 30;

    /** Items per POST /sync/background call -- small enough to finish in a few seconds, the
     *  frontend keeps calling while `remaining` is > 0. */
    private const BACKGROUND_BATCH_SIZE = 15;

    private TmdbClient $tmdb;
    private ShowRepository $shows;
    private MovieRepository $movies;
    private ProgressRepository $progress;
    private RatingRepository $ratings;
    private WatchlistRepository $watchlist;
    private CollectionRepository $collection;
    private StreamingRepository $streaming;
    private EpisodeWatchRepository $episodeWatches;
    private SyncStateRepository $state;
    private string $language;

    public function __construct()
    {
        $this->tmdb = new TmdbClient();
        $this->shows = new ShowRepository();
        $this->movies = new MovieRepository();
        $this->progress = new ProgressRepository();
        $this->ratings = new RatingRepository();
        $this->watchlist = new WatchlistRepository();
        $this->collection = new CollectionRepository();
        $this->streaming = new StreamingRepository();
        $this->episodeWatches = new EpisodeWatchRepository();
        $this->state = new SyncStateRepository();
        $this->language = (new SettingsRepository())->getLanguage();
    }

    /** Refreshes the cached TMDB metadata (poster/backdrop/translations/season structure)
     *  for every locally-known show and movie. Since watched/ratings/watchlist/collection
     *  are all purely local state now (see the mutation methods below), this no longer
     *  imports anything from an external account -- it's a metadata cache refresh, not a
     *  history import. */
    public function fullSync(): array
    {
        // The background refresh fetches the same items, running both would double the TMDB load.
        if ($this->state->isRunning('background') || !$this->state->tryStartRunning('full')) {
            throw new RuntimeException('Sync läuft bereits.');
        }

        // A library-wide sync makes one or more TMDB requests per show/movie and easily runs
        // past PHP's default 30s max_execution_time, which would otherwise abort it mid-batch
        // (see the 2026-08-01 crash log: curl_multi_select() killed while fetching movie
        // translations). The CLI cron entry point already has no limit by default; this makes
        // the manually-triggered HTTP path (POST /sync/full) behave the same way. Some hosts
        // disable set_time_limit() entirely -- silently ignore that instead of failing sync.
        @set_time_limit(0);

        try {
            $result = $this->refreshMany($this->shows->allTmdbIds(), $this->movies->allTmdbIds(), allSeasons: true);
            $warning = $result['skipped'] > 0
                ? "{$result['skipped']} item(s) skipped during sync (TMDB metadata fetch failed)."
                : null;
            $this->state->markIdle('full', $warning);
            return $result;
        } catch (Throwable $e) {
            $this->state->markError('full', $e->getMessage());
            throw $e;
        }
    }

    /** Refreshes a small batch of items whose metadata is due (see REFRESH_*_HOURS) -- the
     *  cron-free replacement for a daily full sync. Called repeatedly by the frontend in the
     *  background while `remaining` is > 0, so each request stays short.
     *  @return array{shows:int, movies:int, skipped:int, remaining:int, busy:bool} */
    public function backgroundRefresh(): array
    {
        // A running full sync (manual or cron) refreshes everything anyway.
        if ($this->state->isRunning('full') || !$this->state->tryStartRunning('background')) {
            return ['shows' => 0, 'movies' => 0, 'skipped' => 0, 'remaining' => 0, 'busy' => true];
        }

        // Same safety net as fullSync(): a batch is normally done within seconds, but a host
        // killing the request mid-batch would leave the lock "running" for STALE_LOCK_MINUTES.
        @set_time_limit(0);

        try {
            // Shows first: they're what Continue Watching depends on (new episodes).
            $showIds = $this->shows->dueForRefresh(self::REFRESH_ACTIVE_HOURS, self::REFRESH_SETTLED_HOURS, self::BACKGROUND_BATCH_SIZE);
            $movieLimit = self::BACKGROUND_BATCH_SIZE - count($showIds);
            $movieIds = $movieLimit > 0
                ? $this->movies->dueForRefresh(self::REFRESH_ACTIVE_HOURS, self::REFRESH_SETTLED_HOURS, $movieLimit)
                : [];

            $result = $this->refreshMany($showIds, $movieIds);
            $result['remaining'] = $this->shows->countDueForRefresh(self::REFRESH_ACTIVE_HOURS, self::REFRESH_SETTLED_HOURS)
                + $this->movies->countDueForRefresh(self::REFRESH_ACTIVE_HOURS, self::REFRESH_SETTLED_HOURS);
            $result['busy'] = false;
            $this->state->markIdle('background');
            return $result;
        } catch (Throwable $e) {
            $this->state->markError('background', $e->getMessage());
            throw $e;
        }
    }

    /** Refreshes a single library item if its metadata is older than REFRESH_ACTIVE_HOURS --
     *  called when its detail page is opened. false when it was still fresh or isn't in the
     *  library at all (preview). @param 'show'|'movie' $type */
    public function refreshIfStale(string $type, int $tmdbId): bool
    {
        $repository = $type === 'show' ? $this->shows : $this->movies;
        if (!$repository->isRefreshDue($tmdbId, self::REFRESH_ACTIVE_HOURS)) {
            return false;
        }
        $type === 'show' ? $this->syncShow($tmdbId) : $this->syncMovie($tmdbId);
        return true;
    }

    /** Re-fetches metadata for the given items. Details are fetched concurrently per type
     *  instead of one show/movie at a time -- a large library would otherwise pay for N
     *  sequential round-trips (see 2026-08-01 review finding). Only items TMDB answers 404 for
     *  are still marked as synced (see touchSynced()): a transient outage must not push the
     *  whole library's next refresh out by up to a month.
     *  @param int[] $showIds @param int[] $movieIds
     *  @param bool $allSeasons see loadSeasons()
     *  @return array{shows:int, movies:int, skipped:int} */
    private function refreshMany(array $showIds, array $movieIds, bool $allSeasons = false): array
    {
        $showsNotFound = [];
        $moviesNotFound = [];
        $showDetails = $showIds !== [] ? $this->tmdb->getManyRawDetails($showIds, 'tv', 'en-US', notFound: $showsNotFound) : [];
        $movieDetails = $movieIds !== [] ? $this->tmdb->getManyRawDetails($movieIds, 'movie', 'en-US', notFound: $moviesNotFound) : [];
        $showTranslations = $this->loadTranslations('tv', $showIds);
        $movieTranslations = $this->loadTranslations('movie', $movieIds);

        $shows = 0;
        $failedShows = [];
        foreach ($showIds as $tmdbId) {
            $show = $showDetails[$tmdbId] ?? null;
            try {
                if ($show === null) {
                    throw new RuntimeException('not returned by TMDB');
                }
                $this->storeShow($show, $showTranslations[$tmdbId] ?? null, $allSeasons);
                $shows++;
            } catch (Throwable $e) {
                error_log("Refresh of show {$tmdbId} skipped: " . $e->getMessage());
                $failedShows[] = $tmdbId;
            }
        }

        $movies = 0;
        $failedMovies = [];
        foreach ($movieIds as $tmdbId) {
            $movie = $movieDetails[$tmdbId] ?? null;
            try {
                if ($movie === null) {
                    throw new RuntimeException('not returned by TMDB');
                }
                $this->storeMovie($movie, $movieTranslations[$tmdbId] ?? null);
                $movies++;
            } catch (Throwable $e) {
                error_log("Refresh of movie {$tmdbId} skipped: " . $e->getMessage());
                $failedMovies[] = $tmdbId;
            }
        }

        $this->shows->touchSynced($showsNotFound);
        $this->movies->touchSynced($moviesNotFound);

        return ['shows' => $shows, 'movies' => $movies, 'skipped' => count($failedShows) + count($failedMovies)];
    }

    /** Marks an episode as watched -- together with any earlier episode in the same season
     *  that isn't marked watched yet, matching how people actually watch shows (ticking off
     *  episode 5 after a binge implies 1-4 were seen too). */
    public function markEpisodeWatched(int $showTmdbId, int $season, int $number): void
    {
        $known = $this->requireSeason($showTmdbId, $season);
        self::requireEpisodes([$number], $known);
        $this->storeWatched($showTmdbId, [$season => array_filter($known, fn ($n) => $n <= $number)]);
    }

    /** Marks an episode as unwatched again. */
    public function unmarkEpisodeWatched(int $showTmdbId, int $season, int $number): void
    {
        $structure = $this->seasonStructure($showTmdbId);
        Database::transaction(function () use ($showTmdbId, $season, $number, $structure) {
            $this->episodeWatches->unmark($showTmdbId, $season, $number);
            $this->recomputeProgress($showTmdbId, $structure);
        });
    }

    /** Marks an entire season as watched. */
    public function markSeasonWatched(int $showTmdbId, int $season): void
    {
        $this->storeWatched($showTmdbId, [$season => $this->requireSeason($showTmdbId, $season)]);
    }

    /** Marks an arbitrary set of episodes (any seasons) as watched in one pass -- used for
     *  earlier-unwatched episodes the user confirmed marking alongside the episode/season
     *  they actually clicked (markEpisodeWatched()'s own cascade only covers gaps within the
     *  same season).
     * @param array<int, array{season:int, number:int}> $episodes */
    public function markEpisodesWatched(int $showTmdbId, array $episodes): void
    {
        $bySeason = [];
        foreach ($episodes as $episode) {
            $bySeason[$episode['season']][] = $episode['number'];
        }
        foreach ($bySeason as $season => $numbers) {
            self::requireEpisodes($numbers, $this->requireSeason($showTmdbId, $season));
        }
        $this->storeWatched($showTmdbId, $bySeason);
    }

    /** @param array<int, int[]> $episodesBySeason */
    private function storeWatched(int $showTmdbId, array $episodesBySeason): void
    {
        $structure = $this->seasonStructure($showTmdbId);
        Database::transaction(function () use ($showTmdbId, $episodesBySeason, $structure) {
            $this->episodeWatches->markMany($showTmdbId, $episodesBySeason, date('Y-m-d H:i:s'));
            $this->recomputeProgress($showTmdbId, $structure);
        });
    }

    /** @return int[] the episode numbers of a season that has to exist */
    private function requireSeason(int $showTmdbId, int $season): array
    {
        $this->ensureLocal('show', $showTmdbId);
        foreach ($this->seasonStructure($showTmdbId)['seasons'] as $known) {
            if ($known['number'] === $season) {
                return array_column($known['episodes'], 'number');
            }
        }
        throw new ApiException(400, 'unknown_season');
    }

    /** @param int[] $numbers @param int[] $known */
    private static function requireEpisodes(array $numbers, array $known): void
    {
        if (array_diff($numbers, $known) !== []) {
            throw new ApiException(400, 'unknown_episode');
        }
    }

    /** Season/episode shape for the episode list -- cacheable, rarely changes. Episode titles
     *  come from the per-language cache (see seasonTexts()); watched status
     *  is computed live from episode_watches (see getProgress()). */
    public function getSeasonShape(int $showTmdbId): array
    {
        $structure = $this->seasonStructure($showTmdbId);
        ['titles' => $titles, 'overviews' => $overviews] = $this->seasonTexts($showTmdbId, $structure['seasons']);

        return array_map(fn ($season) => [
            'number' => $season['number'],
            'year' => $season['year'],
            'overview' => $overviews[$season['number']] ?? null,
            'episodes' => array_map(fn ($episode) => [
                'number' => $episode['number'],
                'title' => $titles[$season['number']][$episode['number']] ?? null,
            ], $season['episodes']),
        ], $structure['seasons']);
    }

    /** Per-episode watched status, computed from the local episode_watches table (there's no
     *  more external account to ask live -- this table IS the source of truth now). */
    public function getProgress(int $showTmdbId): array
    {
        $structure = $this->seasonStructure($showTmdbId);
        $watchedBySeason = $this->episodeWatches->allForShow($showTmdbId);

        return array_map(function ($season) use ($watchedBySeason) {
            $episodes = array_map(fn ($episode) => [
                'number' => $episode['number'],
                'completed' => isset($watchedBySeason[$season['number']][$episode['number']]),
                'lastWatchedAt' => $watchedBySeason[$season['number']][$episode['number']] ?? null,
            ], $season['episodes']);

            return [
                'number' => $season['number'],
                'aired' => count($episodes),
                'completed' => count(array_filter($episodes, fn ($e) => $e['completed'])),
                'episodes' => $episodes,
            ];
        }, $structure['seasons']);
    }

    /** Public wrapper around the cached season/episode structure -- used by the one-off
     *  episode-history reconstruction script (see migrations/009b_backfill_episode_watches.php).
     *  @internal */
    public function ensureSeasonStructure(int $showTmdbId): array
    {
        return $this->seasonStructure($showTmdbId);
    }

    /** Public wrapper to recompute show_progress's aggregates after directly writing to
     *  episode_watches (used by the same reconstruction script).
     *  @internal */
    public function refreshProgress(int $showTmdbId): void
    {
        $this->recomputeProgress($showTmdbId, $this->seasonStructure($showTmdbId));
    }

    /** Cached season/episode structure. Every refresh of the show updates it (see storeShow()),
     *  so TMDB is only asked here if there is none yet. */
    private function seasonStructure(int $showTmdbId): array
    {
        $cached = $this->shows->getSeasonStructure($showTmdbId);
        // No seasons although there are episodes: older versions stored that after a TMDB outage.
        $isBroken = ($cached['seasons'] ?? []) === [] && $this->shows->getAiredEpisodes($showTmdbId) > 0;
        if ($cached !== null && !$isBroken) {
            return $cached;
        }

        $show = $this->tmdb->getShowDetails($showTmdbId, 'en-US') ?? throw new ApiException(404, 'show_not_found');
        $seasons = $this->loadSeasons($show, true);
        // Previews of titles outside the library are never stored.
        if ($this->shows->exists($showTmdbId)) {
            Database::transaction(fn () => $this->storeSeasons($showTmdbId, $seasons));
        }
        return $seasons['structure'];
    }

    /**
     * Season/episode structure plus titles and overviews in the current language. All of it is
     * in one TMDB payload per season, numbers and air dates are the same in every language.
     * Specials (season 0) are dropped.
     *
     * A season is complete once its last episode aired a while ago, so a normal refresh only
     * fetches the ones that can still change (see mayHaveChanged()) and keeps the others.
     *
     * @param array $show getShowDetails() payload
     * @param bool $all fetch every season, also catches late corrections and a new language
     * @return array{structure: array, titles: array<int, array<int, string>>, overviews: array<int, string>}
     * @throws TmdbUnavailableException if anything is missing, so nothing incomplete gets stored
     */
    private function loadSeasons(array $show, bool $all): array
    {
        $listed = array_column($show['seasons'] ?? [], null, 'season_number');
        unset($listed[0]);
        ksort($listed);
        $cached = array_column($this->shows->getSeasonStructure($show['id'])['seasons'] ?? [], null, 'number');

        $wanted = $all ? $listed : array_filter(
            $listed,
            fn ($season, $number) => $number === array_key_last($listed) || self::mayHaveChanged($season, $cached[$number] ?? null),
            ARRAY_FILTER_USE_BOTH
        );
        $fetched = $this->tmdb->getManySeasons($show['id'], array_keys($wanted), Languages::locale($this->language));

        $seasons = [];
        foreach (array_keys($listed) as $number) {
            $season = isset($fetched[$number]) ? self::mapSeason($number, $fetched[$number]) : ($cached[$number] ?? null);
            if ($season !== null) {
                $seasons[] = $season;
            }
        }

        return [
            'structure' => ['airedEpisodes' => $show['number_of_episodes'] ?? null, 'seasons' => $seasons],
            'titles' => TmdbClient::extractEpisodeTitles($fetched),
            'overviews' => TmdbClient::extractSeasonOverviews($fetched),
        ];
    }

    /** @param array $listed the season as listed in the show's details @param ?array $cached mapSeason() result */
    private static function mayHaveChanged(array $listed, ?array $cached): bool
    {
        if ($cached === null || count($cached['episodes']) !== ($listed['episode_count'] ?? null)) {
            return true;
        }
        $recent = date('Y-m-d', strtotime(Clock::today() . ' -' . self::RECENT_EPISODE_DAYS . ' days'));
        foreach ($cached['episodes'] as $episode) {
            if (empty($episode['firstAired']) || $episode['firstAired'] >= $recent) {
                return true;
            }
        }
        return false;
    }

    /** @return array{number:int, year:?int, episodes: array<int, array{number:int, firstAired:?string}>} */
    private static function mapSeason(int $number, array $season): array
    {
        return [
            'number' => $number,
            'year' => self::yearFrom($season['air_date'] ?? null),
            'episodes' => array_map(fn ($episode) => [
                'number' => $episode['episode_number'],
                'firstAired' => ($episode['air_date'] ?? '') !== '' ? $episode['air_date'] : null,
            ], $season['episodes'] ?? []),
        ];
    }

    /** @param array{structure: array, titles: array, overviews: array} $seasons loadSeasons() result */
    private function storeSeasons(int $showTmdbId, array $seasons): void
    {
        $this->shows->updateSeasonStructure($showTmdbId, $seasons['structure']);
        $this->shows->mergeEpisodeTranslations($showTmdbId, $this->language, $seasons['titles']);
        $this->shows->mergeSeasonOverviews($showTmdbId, $this->language, $seasons['overviews']);
        $this->recomputeProgress($showTmdbId, $seasons['structure']);
    }

    /**
     * Episode titles and season overviews in the current language. Normally all cached, only
     * titles still missing (e.g. right after switching the language) are fetched here. Without
     * TMDB the list still works, just without those titles.
     *
     * @param array<int, array{number:int, year:?int, episodes: array<int, array{number:int, firstAired:?string}>}> $seasons from seasonStructure()
     * @return array{titles: array<int, array<int, string>>, overviews: array<int, string>}
     */
    private function seasonTexts(int $showTmdbId, array $seasons): array
    {
        $titles = $this->shows->getEpisodeTranslations($showTmdbId, $this->language);
        $overviews = $this->shows->getSeasonOverviews($showTmdbId, $this->language);

        $missing = array_filter($seasons, fn ($season) => array_diff(
            array_column($season['episodes'], 'number'),
            array_keys($titles[$season['number']] ?? [])
        ) !== []);
        if ($missing === []) {
            return ['titles' => $titles, 'overviews' => $overviews];
        }

        try {
            $fetched = $this->tmdb->getManySeasons($showTmdbId, array_column($missing, 'number'), Languages::locale($this->language));
        } catch (TmdbUnavailableException $e) {
            error_log($e->getMessage());
            return ['titles' => $titles, 'overviews' => $overviews];
        }

        $newTitles = TmdbClient::extractEpisodeTitles($fetched);
        $newOverviews = TmdbClient::extractSeasonOverviews($fetched);
        $this->shows->mergeEpisodeTranslations($showTmdbId, $this->language, $newTitles);
        $this->shows->mergeSeasonOverviews($showTmdbId, $this->language, $newOverviews);
        return ['titles' => $newTitles + $titles, 'overviews' => $newOverviews + $overviews];
    }

    /** Recomputes show_progress's cached aggregate columns (aired/completed/last+next
     *  episode) from episode_watches + the season structure -- called after every watch
     *  mutation and refresh. Works on local data only, a click must not wait for TMDB. */
    private function recomputeProgress(int $showTmdbId, array $structure): void
    {
        $completedBefore = $this->progress->getCompleted($showTmdbId);
        $watchedBySeason = $this->episodeWatches->allForShow($showTmdbId);
        $titles = $this->shows->getEpisodeTranslations($showTmdbId, $this->language);

        $aired = 0;
        $completed = 0;
        $lastEpisode = null;
        $lastWatchedAt = null;
        $nextEpisode = null;

        foreach ($structure['seasons'] as $season) {
            foreach ($season['episodes'] as $episode) {
                $aired++;
                $watchedAt = $watchedBySeason[$season['number']][$episode['number']] ?? null;
                if ($watchedAt !== null) {
                    $completed++;
                    // >=, not >: seasons/episodes are iterated in ascending broadcast order,
                    // so on a tied watched_at (e.g. a whole season/history batch-marked with
                    // one timestamp, as the episode-history reconstruction does) the LATER
                    // episode in that tie should win -- that's the one actually "last watched"
                    // chronologically within the show, even though the DB timestamp is equal.
                    if ($lastWatchedAt === null || $watchedAt >= $lastWatchedAt) {
                        $lastWatchedAt = $watchedAt;
                        $lastEpisode = ['season' => $season['number'], 'number' => $episode['number']];
                    }
                } elseif ($nextEpisode === null) {
                    $nextEpisode = [
                        'season' => $season['number'],
                        'number' => $episode['number'],
                        'title' => $titles[$season['number']][$episode['number']] ?? null,
                        'firstAired' => $episode['firstAired'],
                    ];
                }
            }
        }

        $this->progress->upsert([
            'show_tmdb_id' => $showTmdbId,
            'aired' => $aired,
            'completed' => $completed,
            'last_watched_at' => $lastWatchedAt,
            'last_episode_season' => $lastEpisode['season'] ?? null,
            'last_episode_number' => $lastEpisode['number'] ?? null,
            'next_episode_season' => $nextEpisode['season'] ?? null,
            'next_episode_number' => $nextEpisode['number'] ?? null,
            'next_episode_title' => $nextEpisode['title'] ?? null,
            'next_episode_first_aired' => self::toDatetime($nextEpisode['firstAired'] ?? null),
            'reset_at' => null,
        ]);

        // The watchlist means "want to see, not started yet". Every watch mutation ends up here,
        // so this is the one place keeping that true: the first watched episode takes the show off
        // the watchlist, unmarking everything again puts it back (instead of leaving it orphaned).
        if ($completed > 0) {
            $this->watchlist->deleteOne('show', $showTmdbId);
        } elseif ($completedBefore > 0) {
            $this->watchlist->upsertOne('show', $showTmdbId, date('Y-m-d H:i:s'));
        }

        $this->pruneShowAvailability($showTmdbId, $structure, $watchedBySeason);
    }

    /** Owned/streamable only matters for what's still left to watch: a fully watched season
     *  leaves the collection, and once an ended show is fully watched its streaming flag goes
     *  too (a running show keeps it, new episodes will land on the same service).
     *  $structure/$watchedBySeason can be passed when the caller already has them. */
    private function pruneShowAvailability(int $showTmdbId, ?array $structure = null, ?array $watchedBySeason = null): void
    {
        $structure ??= $this->seasonStructure($showTmdbId);
        $watchedBySeason ??= $this->episodeWatches->allForShow($showTmdbId);

        $allWatched = true;
        $watchedSeasons = [];
        foreach ($structure['seasons'] as $season) {
            $watched = array_filter($season['episodes'], fn ($e) => isset($watchedBySeason[$season['number']][$e['number']]));
            if ($season['episodes'] !== [] && count($watched) === count($season['episodes'])) {
                $watchedSeasons[] = $season['number'];
            } else {
                $allWatched = false;
            }
        }

        $this->collection->deleteSeasons('show', $showTmdbId, $watchedSeasons);
        if ($allWatched && $watchedSeasons !== [] && in_array($this->shows->getStatus($showTmdbId), ['ended', 'canceled'], true)) {
            $this->streaming->deleteOne('show', $showTmdbId);
        }
    }

    /** Movie counterpart of pruneShowAvailability(): a watched movie is neither "owned, still to
     *  watch" nor "streamable, still to watch" anymore. */
    private function pruneMovieAvailability(int $tmdbId): void
    {
        if ($this->movies->isWatched($tmdbId)) {
            $this->collection->deleteOne('movie', $tmdbId, 0);
            $this->streaming->deleteOne('movie', $tmdbId);
        }
    }

    /** @param 'show'|'movie' $itemType */
    public function rateItem(string $itemType, int $tmdbId, int $rating): void
    {
        $this->ratings->upsertOne($itemType, $tmdbId, $rating, date('Y-m-d H:i:s'));
    }

    /** @param 'show'|'movie' $itemType */
    public function unrateItem(string $itemType, int $tmdbId): void
    {
        $this->ratings->deleteOne($itemType, $tmdbId);
    }

    /** @param 'show'|'movie' $itemType */
    public function removeFromWatchlist(string $itemType, int $tmdbId): void
    {
        $this->watchlist->deleteOne($itemType, $tmdbId);
    }

    /** @param 'show'|'movie' $itemType */
    public function addToWatchlist(string $itemType, int $tmdbId): void
    {
        $this->ensureLocal($itemType, $tmdbId);
        $this->watchlist->upsertOne($itemType, $tmdbId, date('Y-m-d H:i:s'));
    }

    /** Movie-only in this app's UI (no whole-show collect button, only per-season --
     *  see collectSeason() below). */
    public function addToCollection(int $tmdbId): void
    {
        $this->ensureLocal('movie', $tmdbId);
        $this->collection->upsertOne('movie', $tmdbId, 0, date('Y-m-d H:i:s'));
        $this->watchlistIfUnwatched('movie', $tmdbId);
        $this->pruneMovieAvailability($tmdbId);
    }

    public function removeFromCollection(int $tmdbId): void
    {
        $this->collection->deleteOne('movie', $tmdbId, 0);
    }

    /** Collects an entire season -- direct boolean per season, no confirm-dialog interaction
     *  needed on the frontend, unlike markEpisodeWatched()'s cascade. */
    public function collectSeason(int $showTmdbId, int $season): void
    {
        $this->requireSeason($showTmdbId, $season);
        $this->collection->upsertOne('show', $showTmdbId, $season, date('Y-m-d H:i:s'));
        $this->watchlistIfUnwatched('show', $showTmdbId);
        $this->pruneShowAvailability($showTmdbId);
    }

    public function uncollectSeason(int $showTmdbId, int $season): void
    {
        $this->collection->deleteOne('show', $showTmdbId, $season);
    }

    /** "I can watch this via streaming" -- a manual flag, independent of TMDB's provider data.
     *  @param 'show'|'movie' $itemType */
    public function setStreaming(string $itemType, int $tmdbId): void
    {
        $this->ensureLocal($itemType, $tmdbId);
        $this->streaming->upsertOne($itemType, $tmdbId, date('Y-m-d H:i:s'));
        $this->watchlistIfUnwatched($itemType, $tmdbId);
        $itemType === 'movie' ? $this->pruneMovieAvailability($tmdbId) : $this->pruneShowAvailability($tmdbId);
    }

    /** @param 'show'|'movie' $itemType */
    public function unsetStreaming(string $itemType, int $tmdbId): void
    {
        $this->streaming->deleteOne($itemType, $tmdbId);
    }

    /** Syncs an item only if it isn't in the local DB yet (e.g. straight from search), so its
     *  local state never refers to a missing row. For everything else the regular refresh is
     *  enough: no action on a known title waits for TMDB or fails with it.
     *  @param 'show'|'movie' $itemType */
    private function ensureLocal(string $itemType, int $tmdbId): void
    {
        if ($itemType === 'movie' && !$this->movies->exists($tmdbId)) {
            $this->syncMovie($tmdbId);
        } elseif ($itemType === 'show' && !$this->shows->exists($tmdbId)) {
            $this->syncShow($tmdbId);
        }
    }

    /** A title the user can watch (owned or streamable) but hasn't started belongs on the
     *  watchlist. Must run after the item's sync, so the watched state checked here is current.
     *  @param 'show'|'movie' $itemType */
    private function watchlistIfUnwatched(string $itemType, int $tmdbId): void
    {
        $watched = $itemType === 'movie'
            ? $this->movies->isWatched($tmdbId)
            : $this->progress->getCompleted($tmdbId) > 0;
        if (!$watched) {
            $this->watchlist->addIfMissing($itemType, $tmdbId, date('Y-m-d H:i:s'));
        }
    }

    /** Marks a movie as watched, syncing its metadata first if it isn't local yet (e.g. a
     *  fresh search result). $watchedAt defaults to now. */
    public function markMovieWatched(int $tmdbId, ?string $watchedAt = null): void
    {
        $this->ensureLocal('movie', $tmdbId);
        Database::transaction(function () use ($tmdbId, $watchedAt) {
            $this->movies->setWatchedAt($tmdbId, $watchedAt ?? date('Y-m-d H:i:s'));
            // Watched movies leave the watchlist, same as started shows (see recomputeProgress()).
            $this->watchlist->deleteOne('movie', $tmdbId);
            $this->pruneMovieAvailability($tmdbId);
        });
    }

    /** Marks a movie as not watched. It goes back to the watchlist, same as a show without
     *  watched episodes. */
    public function unmarkMovieWatched(int $tmdbId): void
    {
        if (!$this->movies->isWatched($tmdbId)) {
            return;
        }
        Database::transaction(function () use ($tmdbId) {
            $this->movies->setWatchedAt($tmdbId, null);
            $this->watchlist->addIfMissing('movie', $tmdbId, date('Y-m-d H:i:s'));
        });
    }

    /** TMDB search across shows and movies, already returned in the active language --
     *  unlike the old Trakt+TMDB combo, there's no separate enrichment pass needed. Read-only:
     *  no local DB writes, results only get persisted once the user adds one via
     *  addToWatchlist()/markMovieWatched(). */
    public function searchTmdb(string $query): array
    {
        $locale = Languages::locale($this->language);
        return array_merge(
            $this->mapDiscoverList($this->tmdb->searchShows($query, $locale), 'show'),
            $this->mapDiscoverList($this->tmdb->searchMovies($query, $locale), 'movie')
        );
    }

    public function recommendedShows(): array
    {
        return $this->recommended('show') ?: $this->trendingShows();
    }

    public function recommendedMovies(): array
    {
        return $this->recommended('movie') ?: $this->popularMovies();
    }

    /** TMDB only knows what goes with a single title, not what the user likes. So it is asked about
     *  each of the best rated ones: the more of them lead to a title, the better they are rated and
     *  the higher TMDB lists it, the further up it goes. Known, badly rated and obscure titles are
     *  left out. 'because' holds the ids of the rated titles that count most for a result.
     *  @param 'show'|'movie' $type @return array empty without good ratings to start from */
    private function recommended(string $type): array
    {
        $ratings = $this->ratings->topRated($type, self::RECOMMENDATION_SEED_LIMIT, self::RECOMMENDATION_MIN_RATING);
        $answers = $this->tmdb->getManyRecommendations(array_keys($ratings), $type === 'show' ? 'tv' : 'movie', Languages::locale($this->language));

        $items = [];
        $scores = [];
        $because = [];
        foreach ($ratings as $seedId => $rating) {
            foreach ($answers[$seedId] ?? [] as $position => $item) {
                $id = $item['id'];
                $items[$id] = $item;
                // The last of the usual 20 still counts about half as much as the first.
                $scores[$id] = ($scores[$id] ?? 0) + ($rating - self::RECOMMENDATION_MIN_RATING + 1) * (1 - $position / 40);
                $because[$id][] = $seedId;
            }
        }

        $ids = array_keys($items);
        $known = array_flip([
            ...($type === 'show' ? $this->progress->watchedShowIds($ids) : $this->movies->watchedTmdbIds($ids)),
            ...$this->watchlist->watchlistedTmdbIds($type, $ids),
            ...$this->ratings->ratedTmdbIds($type),
        ]);
        $items = array_filter($items, fn (array $item) => !isset($known[$item['id']])
            && ($item['vote_average'] ?? 0) >= self::RECOMMENDATION_MIN_VOTE_AVERAGE
            && ($item['vote_count'] ?? 0) >= self::RECOMMENDATION_MIN_VOTE_COUNT);
        usort($items, fn (array $a, array $b) => $scores[$b['id']] <=> $scores[$a['id']]);

        return array_map(
            // The ratings are sorted, so the first ones are the best rated.
            fn (array $result) => $result + ['because' => array_slice($because[$result['id']], 0, 2)],
            $this->mapDiscoverList(array_slice($items, 0, 30), $type)
        );
    }

    /** @param array<int, array<string, mixed>> $items @return array<int, array<string, mixed>> first occurrence wins */
    private static function dedupeById(array $items): array
    {
        return array_values(array_column($items, null, 'id'));
    }

    public function trendingShows(): array
    {
        return $this->mapDiscoverList($this->tmdb->getTrendingShows(Languages::locale($this->language)), 'show');
    }

    public function popularMovies(): array
    {
        return $this->mapDiscoverList($this->tmdb->getPopularMovies(Languages::locale($this->language)), 'movie');
    }

    /** "More like this" row for the show/movie detail pages. */
    public function relatedShows(int $tmdbId): array
    {
        return $this->mapDiscoverList($this->tmdb->getSimilarShows($tmdbId, Languages::locale($this->language)), 'show');
    }

    public function relatedMovies(int $tmdbId): array
    {
        return $this->mapDiscoverList($this->tmdb->getSimilarMovies($tmdbId, Languages::locale($this->language)), 'movie');
    }

    /** Cast row for a movie/show detail page -- capped at 20 to keep the row a reasonable
     *  size on heavily-cast titles. Several roles of one person become one entry. @param 'movie'|'show' $type */
    public function castFor(string $type, int $tmdbId): array
    {
        $credits = $type === 'show' ? $this->tmdb->getShowCredits($tmdbId) : $this->tmdb->getMovieCredits($tmdbId);
        $cast = $credits['cast'] ?? [];
        $characters = [];
        foreach ($cast as $c) {
            $characters[$c['id']][] = $c['character'] ?? '';
        }

        return array_map(fn ($c) => [
            'personId' => $c['id'],
            'name' => $c['name'],
            'character' => implode(', ', array_unique(array_filter($characters[$c['id']]))),
            'photoUrl' => TmdbClient::imageUrl($c['profile_path'] ?? null, 'w300'),
        ], array_slice(self::dedupeById($cast), 0, 20));
    }

    /** Watch-provider availability for the detail page -- live per-view, not cached (see the
     *  011_tmdb_extras.sql migration comment: this data changes monthly).
     *  @param 'show'|'movie' $type */
    public function watchProvidersFor(string $type, int $tmdbId): ?array
    {
        $mediaType = $type === 'show' ? 'tv' : 'movie';
        $data = $this->tmdb->getWatchProviders($tmdbId, $mediaType);
        if ($data === null) {
            return null;
        }
        $result = [
            'link' => $data['link'] ?? null,
            'flatrate' => self::mapProviders($data['flatrate'] ?? []),
            // Free and ad-supported offers are both "included", no purchase needed -- merged into
            // one list, a provider listed under both shows up once.
            'free' => self::dedupeById(self::mapProviders([...$data['free'] ?? [], ...$data['ads'] ?? []])),
            'rent' => self::mapProviders($data['rent'] ?? []),
            'buy' => self::mapProviders($data['buy'] ?? []),
        ];
        $isEmpty = $result['flatrate'] === [] && $result['free'] === [] && $result['rent'] === [] && $result['buy'] === [];
        return $isEmpty ? null : $result;
    }

    /** All providers the user can pick as their own subscriptions in Settings -- the tv and
     *  movie catalogs merged (most providers are in both), most popular in the region first. */
    public function watchProviderCatalog(): array
    {
        $locale = Languages::locale($this->language);
        $all = [...$this->tmdb->getProviderCatalog('tv', $locale), ...$this->tmdb->getProviderCatalog('movie', $locale)];

        $byId = [];
        foreach ($all as $provider) {
            $id = $provider['provider_id'];
            if (!isset($byId[$id]) || $provider['priority'] < $byId[$id]['priority']) {
                $byId[$id] = $provider;
            }
        }
        usort($byId, fn ($a, $b) => [$a['priority'], $a['provider_name']] <=> [$b['priority'], $b['provider_name']]);
        return self::mapProviders($byId);
    }

    private static function mapProviders(array $providers): array
    {
        return array_map(fn ($p) => [
            'id' => $p['provider_id'],
            'name' => $p['provider_name'],
            'logoUrl' => TmdbClient::imageUrl($p['logo_path'] ?? null, 'w92'),
        ], $providers);
    }

    /** @param 'show'|'movie' $type @return array<int, array{id:int, name:string}> */
    public function keywordsFor(string $type, int $tmdbId): array
    {
        $mediaType = $type === 'show' ? 'tv' : 'movie';
        return $this->tmdb->getKeywords($tmdbId, $mediaType);
    }

    /** Collection detail incl. member list for the "Part of X" section -- reuses
     *  mapDiscoverList() since /collection/{id}'s parts[] are structurally identical to any
     *  other discover-style movie list result. */
    public function collectionFor(int $collectionId): ?array
    {
        $collection = $this->tmdb->getCollection($collectionId, Languages::locale($this->language));
        if ($collection === null) {
            return null;
        }
        return [
            'id' => $collection['id'],
            'name' => $collection['name'],
            'posterUrl' => TmdbClient::imageUrl($collection['poster_path'] ?? null, 'w500'),
            'backdropUrl' => TmdbClient::imageUrl($collection['backdrop_path'] ?? null, 'w1280'),
            'parts' => $this->mapDiscoverList($collection['parts'] ?? [], 'movie'),
        ];
    }

    /** Person bio/photo for the /person/:id page header. */
    public function personDetail(int $personId): ?array
    {
        $person = $this->tmdb->getPerson($personId, Languages::locale($this->language));
        if ($person === null) {
            return null;
        }

        return [
            'id' => $personId,
            'name' => $person['name'],
            'biography' => $person['biography'] ?: null,
            'birthday' => $person['birthday'] ?? null,
            'birthplace' => $person['place_of_birth'] ?? null,
            'photoUrl' => TmdbClient::imageUrl($person['profile_path'] ?? null, 'w300'),
        ];
    }

    /** This person's acting filmography -- movies and shows merged, newest first, capped at 40.
     *  Sorted and capped BEFORE the mapDiscoverList() enrichment pass (not after) -- a prolific
     *  actor can have hundreds of credits, and that pass fires local DB lookups per item. */
    public function personCredits(int $personId): array
    {
        $credits = $this->tmdb->getPersonCredits($personId, Languages::locale($this->language));
        $cast = $credits['cast'] ?? [];

        // combined_credits mixes movie and tv cast entries in one 'cast' array, distinguished
        // by TMDB's own 'media_type' field.
        // Several roles in one title are several entries, so they are merged before the cap.
        $movieItems = array_map(fn ($i) => $i + ['_type' => 'movie'], self::dedupeById(array_filter($cast, fn ($i) => $i['media_type'] === 'movie')));
        $showItems = array_map(fn ($i) => $i + ['_type' => 'show'], self::dedupeById(array_filter($cast, fn ($i) => $i['media_type'] === 'tv')));

        $items = array_merge($movieItems, $showItems);
        usort($items, fn ($a, $b) => (self::yearFrom($b['release_date'] ?? $b['first_air_date'] ?? null) ?? 0)
            <=> (self::yearFrom($a['release_date'] ?? $a['first_air_date'] ?? null) ?? 0));
        $items = array_slice($items, 0, 40);

        $result = array_merge(
            $this->mapDiscoverList(array_values(array_filter($items, fn ($i) => $i['_type'] === 'movie')), 'movie'),
            $this->mapDiscoverList(array_values(array_filter($items, fn ($i) => $i['_type'] === 'show')), 'show')
        );
        usort($result, fn ($a, $b) => ($b['year'] ?? 0) <=> ($a['year'] ?? 0));
        return $result;
    }

    /** Live, non-persisting show detail for an item not yet in the local library (e.g. a
     *  Recommendations/Trending/Related click) -- same shape as ShowRepository::findOne(),
     *  but nothing is written to the DB. Only an explicit watchlist/watch action persists it
     *  (see addToWatchlist()/markEpisodeWatched(), both already sync-on-demand). */
    public function previewShow(int $tmdbId): ?array
    {
        $show = $this->tmdb->getShowDetails($tmdbId, Languages::locale($this->language));
        if ($show === null) {
            return null;
        }

        return [
            'id' => $tmdbId,
            'slug' => self::slugify(($show['name'] ?? '') . '-' . self::yearFrom($show['first_air_date'] ?? null)),
            'title' => $show['name'] ?? '',
            'year' => self::yearFrom($show['first_air_date'] ?? null),
            'overview' => $show['overview'] ?? null,
            'status' => strtolower($show['status'] ?? ''),
            'network' => $show['networks'][0]['name'] ?? null,
            'runtime' => $show['episode_run_time'][0] ?? ($show['last_episode_to_air']['runtime'] ?? null),
            // Genre names come from TmdbClient::genreNames()'s hardcoded English map, keyed by
            // genre id, NOT $show['genres'][*]['name'] -- that field is localized to whatever
            // locale this request used, and slugify() mangles non-ASCII characters (e.g. the
            // German "Komödie") into stray hyphens, producing slugs the (English-keyed) genre
            // translation table can never match.
            'genres' => array_map([self::class, 'slugifyGenre'], TmdbClient::genreNames(array_column($show['genres'] ?? [], 'id'), 'tv')),
            'posterUrl' => TmdbClient::imageUrl($show['poster_path'] ?? null, 'w500'),
            'backdropUrl' => TmdbClient::imageUrl($show['backdrop_path'] ?? null, 'w1280'),
            'airedEpisodes' => $show['number_of_episodes'] ?? null,
            'certification' => $show['certification'] ?? null,
            'imdbId' => $show['external_ids']['imdb_id'] ?? null,
            'voteAverage' => $show['vote_average'] ?? null,
            'voteCount' => $show['vote_count'] ?? null,
            'rating' => null,
            'onWatchlist' => $this->watchlist->watchlistedTmdbIds('show', [$tmdbId]) !== [],
            'streaming' => false,
            'progress' => null,
            'inLibrary' => false,
        ];
    }

    /** Movie counterpart of previewShow(). */
    public function previewMovie(int $tmdbId): ?array
    {
        $movie = $this->tmdb->getMovieDetails($tmdbId, Languages::locale($this->language));
        if ($movie === null) {
            return null;
        }

        return [
            'id' => $tmdbId,
            'slug' => self::slugify(($movie['title'] ?? '') . '-' . self::yearFrom($movie['release_date'] ?? null)),
            'title' => $movie['title'] ?? '',
            'year' => self::yearFrom($movie['release_date'] ?? null),
            'overview' => $movie['overview'] ?? null,
            'status' => strtolower($movie['status'] ?? ''),
            // See previewShow()'s comment -- genre names must come from the English id->name
            // map, not the (possibly localized) 'name' field.
            'genres' => array_map([self::class, 'slugifyGenre'], TmdbClient::genreNames(array_column($movie['genres'] ?? [], 'id'), 'movie')),
            'posterUrl' => TmdbClient::imageUrl($movie['poster_path'] ?? null, 'w500'),
            'backdropUrl' => TmdbClient::imageUrl($movie['backdrop_path'] ?? null, 'w1280'),
            'runtime' => $movie['runtime'] ?? null,
            'released' => $movie['release_date'] ?? null,
            'certification' => $movie['certification'] ?? null,
            'imdbId' => $movie['imdb_id'] ?? null,
            'voteAverage' => $movie['vote_average'] ?? null,
            'voteCount' => $movie['vote_count'] ?? null,
            'tmdbCollection' => self::mapTmdbCollection($movie['belongs_to_collection'] ?? null),
            'rating' => null,
            'watchedAt' => null,
            'onWatchlist' => $this->watchlist->watchlistedTmdbIds('movie', [$tmdbId]) !== [],
            'streaming' => false,
            'inLibrary' => false,
        ];
    }

    /** TMDB-enriches + watched-flags a flat list of same-type raw TMDB show/movie list items
     *  (search/trending/popular/similar/recommendations all share this shape) into the
     *  SearchResult card shape. List items already carry poster/overview/genre_ids in the
     *  active language -- no separate detail lookup needed. TMDB repeats titles in some lists,
     *  the result has each one once. @param 'show'|'movie' $type */
    private function mapDiscoverList(array $items, string $type): array
    {
        $items = self::dedupeById($items);
        $tmdbIds = array_map(fn ($i) => $i['id'], $items);
        // "Already watched"/"already on watchlist" are judged from the local DB (same source
        // the rest of the app trusts), not a live call per result.
        $watchedIds = array_flip($type === 'show' ? $this->progress->watchedShowIds($tmdbIds) : $this->movies->watchedTmdbIds($tmdbIds));
        $onWatchlistIds = array_flip($this->watchlist->watchlistedTmdbIds($type, $tmdbIds));

        return array_map(fn ($item) => $this->mapDiscoverItem($item, $type, $watchedIds, $onWatchlistIds), $items);
    }

    /** @param 'show'|'movie' $type */
    private function mapDiscoverItem(array $item, string $type, array $watchedIds, array $onWatchlistIds): array
    {
        $tmdbId = $item['id'];
        $genreIds = $item['genre_ids'] ?? array_column($item['genres'] ?? [], 'id');
        return [
            'type' => $type,
            'id' => $tmdbId,
            'title' => $type === 'show' ? ($item['name'] ?? '') : ($item['title'] ?? ''),
            'year' => self::yearFrom($type === 'show' ? ($item['first_air_date'] ?? null) : ($item['release_date'] ?? null)),
            'overview' => $item['overview'] ?? null,
            'genres' => array_map([self::class, 'slugifyGenre'], TmdbClient::genreNames($genreIds, $type === 'show' ? 'tv' : 'movie')),
            'posterUrl' => TmdbClient::imageUrl($item['poster_path'] ?? null, 'w500'),
            'voteAverage' => $item['vote_average'] ?? null,
            'watched' => isset($watchedIds[$tmdbId]),
            'onWatchlist' => isset($onWatchlistIds[$tmdbId]),
        ];
    }

    /** "Cancel" a show -- hides it from the Continue Watching calculation, without touching
     *  watch history or collection. */
    public function hideShow(int $showTmdbId): void
    {
        $this->progress->setHidden($showTmdbId, true);
    }

    public function unhideShow(int $showTmdbId): void
    {
        $this->progress->setHidden($showTmdbId, false);
    }

    /** Resyncs metadata + progress for a single show. */
    public function syncShow(int $tmdbId): void
    {
        $show = $this->tmdb->getShowDetails($tmdbId, 'en-US') ?? throw new ApiException(404, 'show_not_found');
        $this->storeShow($show, $this->loadTranslations('tv', [$tmdbId])[$tmdbId] ?? null, false);
    }

    /** Resyncs metadata for a single movie -- syncShow()'s movie counterpart. */
    public function syncMovie(int $tmdbId): void
    {
        $movie = $this->tmdb->getMovieDetails($tmdbId, 'en-US') ?? throw new ApiException(404, 'movie_not_found');
        $this->storeMovie($movie, $this->loadTranslations('movie', [$tmdbId])[$tmdbId] ?? null);
    }

    /** Everything is fetched before the first write: if TMDB fails halfway, the show keeps its
     *  complete old state and stays due for the next refresh.
     *  @param array $show getShowDetails() payload in en-US
     *  @param ?array $translation from loadTranslations()
     *  @param bool $allSeasons see loadSeasons() */
    private function storeShow(array $show, ?array $translation, bool $allSeasons): void
    {
        $seasons = $this->loadSeasons($show, $allSeasons);
        Database::transaction(function () use ($show, $seasons, $translation) {
            $this->shows->upsert($this->mapShow($show));
            $this->shows->mergeTranslation($show['id'], $this->language, $translation['title'] ?? null, $translation['overview'] ?? null);
            $this->storeSeasons($show['id'], $seasons);
        });
    }

    /** @param array $movie getMovieDetails() payload in en-US @param ?array $translation from loadTranslations() */
    private function storeMovie(array $movie, ?array $translation): void
    {
        Database::transaction(function () use ($movie, $translation) {
            $this->movies->upsert($this->mapMovie($movie));
            $this->movies->mergeTranslation($movie['id'], $this->language, $translation['title'] ?? null, $translation['overview'] ?? null);
        });
    }

    /** title/overview are always TMDB's English (en-US) text -- guaranteed baseline, see
     *  loadTranslations() for the per-language overlay. */
    private function mapShow(array $show): array
    {
        $year = self::yearFrom($show['first_air_date'] ?? null);
        return [
            'tmdb_id' => $show['id'],
            'slug' => self::slugify(($show['name'] ?? '') . '-' . $year),
            'title' => $show['name'] ?? '',
            'year' => $year,
            'overview' => $show['overview'] ?? null,
            'status' => strtolower($show['status'] ?? ''),
            'network' => $show['networks'][0]['name'] ?? null,
            'runtime' => $show['episode_run_time'][0] ?? ($show['last_episode_to_air']['runtime'] ?? null),
            'first_aired' => self::toDatetime($show['first_air_date'] ?? null),
            // See previewShow()'s comment -- genre names must come from the English id->name
            // map, not the 'name' field (this call happens to always be en-US already, but
            // keying by id keeps slug generation independent of whatever locale TMDB used).
            'genres' => json_encode(array_map([self::class, 'slugifyGenre'], TmdbClient::genreNames(array_column($show['genres'] ?? [], 'id'), 'tv'))),
            // Language-independent, so set directly from this canonical en-US payload.
            'poster_url' => TmdbClient::imageUrl($show['poster_path'] ?? null, 'w500'),
            'backdrop_url' => TmdbClient::imageUrl($show['backdrop_path'] ?? null, 'w1280'),
            'aired_episodes' => $show['number_of_episodes'] ?? null,
            'certification' => $show['certification'] ?? null,
            'imdb_id' => $show['external_ids']['imdb_id'] ?? null,
            'vote_average' => $show['vote_average'] ?? null,
            'vote_count' => $show['vote_count'] ?? null,
        ];
    }

    private function mapMovie(array $movie): array
    {
        return [
            'tmdb_id' => $movie['id'],
            'slug' => self::slugify(($movie['title'] ?? '') . '-' . self::yearFrom($movie['release_date'] ?? null)),
            'title' => $movie['title'] ?? '',
            'year' => self::yearFrom($movie['release_date'] ?? null),
            'overview' => $movie['overview'] ?? null,
            'status' => strtolower($movie['status'] ?? ''),
            // See previewShow()'s comment.
            'genres' => json_encode(array_map([self::class, 'slugifyGenre'], TmdbClient::genreNames(array_column($movie['genres'] ?? [], 'id'), 'movie'))),
            // Language-independent, so set directly from this canonical en-US payload.
            'poster_url' => TmdbClient::imageUrl($movie['poster_path'] ?? null, 'w500'),
            'backdrop_url' => TmdbClient::imageUrl($movie['backdrop_path'] ?? null, 'w1280'),
            'runtime' => $movie['runtime'] ?? null,
            'released' => ($movie['release_date'] ?? '') ?: null,
            'certification' => $movie['certification'] ?? null,
            'imdb_id' => $movie['imdb_id'] ?? null,
            'vote_average' => $movie['vote_average'] ?? null,
            'vote_count' => $movie['vote_count'] ?? null,
            'tmdb_collection' => json_encode(self::mapTmdbCollection($movie['belongs_to_collection'] ?? null)),
            // watched_at intentionally omitted (defaults to null/preserved) -- upsert()'s
            // COALESCE guard means this never clobbers an already-watched item's watched_at.
            'watched_at' => null,
        ];
    }

    /** Compact franchise ("collection") info -- id/name/poster/backdrop only, not the member
     *  list (see collectionFor() for that, fetched live). Shared between mapMovie() and
     *  previewMovie() to avoid duplicating the poster/backdrop URL resolution. */
    private static function mapTmdbCollection(?array $collection): ?array
    {
        if ($collection === null) {
            return null;
        }
        return [
            'id' => $collection['id'],
            'name' => $collection['name'],
            'posterUrl' => TmdbClient::imageUrl($collection['poster_path'] ?? null, 'w500'),
            'backdropUrl' => TmdbClient::imageUrl($collection['backdrop_path'] ?? null, 'w1280'),
        ];
    }

    /** Title/overview in the current language, null where TMDB has none (the English text stays
     *  then). Titles TMDB didn't answer for are left out, the next refresh tries again.
     *  @param 'tv'|'movie' $mediaType @param int[] $tmdbIds
     *  @return array<int, array{title: ?string, overview: ?string}> keyed by id */
    private function loadTranslations(string $mediaType, array $tmdbIds): array
    {
        if ($this->language === 'en') {
            return [];
        }
        return array_map(
            fn ($detail) => ['title' => $detail['title'] ?: null, 'overview' => $detail['overview'] ?: null],
            $this->tmdb->getManyDetails($tmdbIds, $mediaType, Languages::locale($this->language))
        );
    }

    private static function yearFrom(?string $isoDate): ?int
    {
        return !empty($isoDate) ? (int) substr($isoDate, 0, 4) : null;
    }

    private static function slugifyGenre(string $name): string
    {
        return self::slugify($name);
    }

    private static function slugify(string $text): string
    {
        $slug = strtolower(trim(preg_replace('/[^a-z0-9]+/i', '-', $text) ?? '', '-'));
        return $slug !== '' ? $slug : 'untitled';
    }

    private static function toDatetime(?string $iso): ?string
    {
        if (!$iso) {
            return null;
        }
        $timestamp = strtotime($iso);
        return $timestamp ? date('Y-m-d H:i:s', $timestamp) : null;
    }
}
