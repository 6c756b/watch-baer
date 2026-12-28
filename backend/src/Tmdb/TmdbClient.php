<?php

declare(strict_types=1);

namespace WatchBaer\Tmdb;

use WatchBaer\Support\Config;

final class TmdbClient
{
    private const API_BASE = 'https://api.themoviedb.org/3';
    private const IMAGE_BASE = 'https://image.tmdb.org/t/p';

    /** ISO 3166-1 country used to pick a single flat certification out of TMDB's
     *  per-country content_ratings/release_dates structure, and reused as the region for
     *  watch-provider availability (see getWatchProviders()) -- same single-region app. */
    private const CERTIFICATION_COUNTRY = 'DE';

    /** TMDB's genre id -> name lists (from /genre/tv/list, /genre/movie/list) -- fetched once
     *  and hardcoded here rather than called live on every discover request, since TMDB's
     *  genre lists have been stable for years and list-style endpoints (search/trending/
     *  similar/recommendations) only return numeric genre_ids, not names. */
    private const TV_GENRES = [
        10759 => 'Action & Adventure', 16 => 'Animation', 35 => 'Comedy', 80 => 'Crime',
        99 => 'Documentary', 18 => 'Drama', 10751 => 'Family', 10762 => 'Kids',
        9648 => 'Mystery', 10763 => 'News', 10764 => 'Reality', 10765 => 'Sci-Fi & Fantasy',
        10766 => 'Soap', 10767 => 'Talk', 10768 => 'War & Politics', 37 => 'Western',
    ];
    private const MOVIE_GENRES = [
        28 => 'Action', 12 => 'Adventure', 16 => 'Animation', 35 => 'Comedy', 80 => 'Crime',
        99 => 'Documentary', 18 => 'Drama', 10751 => 'Family', 14 => 'Fantasy', 36 => 'History',
        27 => 'Horror', 10402 => 'Music', 9648 => 'Mystery', 10749 => 'Romance',
        878 => 'Science Fiction', 10770 => 'TV Movie', 53 => 'Thriller', 10752 => 'War',
        37 => 'Western',
    ];

    private string $apiKey;
    private string $apiBase;

    public function __construct()
    {
        $config = Config::load()['tmdb'] ?? [];
        $this->apiKey = $config['api_key'] ?? '';
        // Only the automated tests point this somewhere else.
        $this->apiBase = $config['api_base'] ?? self::API_BASE;
    }

    public function isConfigured(): bool
    {
        return $this->apiKey !== '';
    }

    /**
     * Fetches poster/backdrop + localized title/description for the given TMDB locale
     * (e.g. 'de-DE'). If TMDB has no translation for a title, title/overview are an
     * empty string -- the caller should then fall back to the original-language values.
     *
     * @param int[] $tmdbIds
     * @param 'tv'|'movie' $mediaType
     * @return array<int, array{poster_url: ?string, backdrop_url: ?string, title: string, overview: string}>
     */
    public function getManyDetails(array $tmdbIds, string $mediaType, string $locale, int $concurrency = 8): array
    {
        if (!$this->isConfigured() || $tmdbIds === []) {
            return [];
        }

        $titleField = $mediaType === 'tv' ? 'name' : 'title';
        $results = [];
        foreach (array_chunk(array_unique($tmdbIds), $concurrency) as $batch) {
            $urls = [];
            foreach ($batch as $id) {
                $urls[$id] = $this->apiBase . "/{$mediaType}/{$id}?" . $this->query(['language' => $locale]);
            }
            $this->runBatch($urls, $results, fn (array $data) => [
                'poster_url' => self::imageUrl($data['poster_path'] ?? null, 'w500'),
                'backdrop_url' => self::imageUrl($data['backdrop_path'] ?? null, 'w1280'),
                'title' => trim($data[$titleField] ?? ''),
                'overview' => trim($data['overview'] ?? ''),
            ]);
        }
        return $results;
    }

    /**
     * Batched equivalent of getShowDetails()/getMovieDetails() -- same append_to_response
     * params and flattened 'certification' field, just fetched concurrently for many ids at
     * once via runBatch() instead of one singleRequest() per id. Used by fullSync() so a
     * library-wide sync doesn't pay for N round-trips in sequence.
     *
     * @param int[] $tmdbIds
     * @param 'tv'|'movie' $mediaType
     * @param array<int, int|string>|null $notFound filled with the ids TMDB answered 404 for (deleted/merged
     *                   entries), as opposed to ids that are only missing due to a transient error
     * @return array<int, array> raw TMDB payloads, keyed by id
     */
    public function getManyRawDetails(array $tmdbIds, string $mediaType, string $locale, int $concurrency = 8, ?array &$notFound = null): array
    {
        if (!$this->isConfigured() || $tmdbIds === []) {
            return [];
        }

        $appendToResponse = $mediaType === 'tv' ? 'content_ratings,external_ids' : 'release_dates';
        $results = [];
        foreach (array_chunk(array_unique($tmdbIds), $concurrency) as $batch) {
            $urls = [];
            foreach ($batch as $id) {
                $urls[$id] = $this->apiBase . "/{$mediaType}/{$id}?"
                    . $this->query(['language' => $locale, 'append_to_response' => $appendToResponse]);
            }
            $this->runBatch($urls, $results, function (array $data) use ($mediaType) {
                $data['certification'] = $mediaType === 'tv'
                    ? self::extractShowCertification($data)
                    : self::extractMovieCertification($data);
                return $data;
            }, notFound: $notFound);
        }
        return $results;
    }

    /**
     * Extracts episode titles out of an already-fetched getManySeasons() result -- a pure
     * extraction, no TMDB call of its own. Episode titles and season overviews both live in
     * the same /tv/{id}/season/{n} payload, so callers needing both fetch once via
     * getManySeasons() and run both extractors over the same result instead of fetching twice.
     *
     * @param array<int, array> $seasons getManySeasons()'s result
     * @return array<int, array<int, string>> [season => [episode number => title]]
     */
    public static function extractEpisodeTitles(array $seasons): array
    {
        $results = [];
        foreach ($seasons as $number => $season) {
            $titles = [];
            foreach ($season['episodes'] ?? [] as $episode) {
                $name = trim($episode['name'] ?? '');
                if ($name !== '') {
                    $titles[$episode['episode_number']] = $name;
                }
            }
            if ($titles !== []) {
                $results[$number] = $titles;
            }
        }
        return $results;
    }

    /**
     * Extracts season overviews out of an already-fetched getManySeasons() result -- see
     * extractEpisodeTitles()'s docblock for why this doesn't fetch on its own.
     *
     * @param array<int, array> $seasons getManySeasons()'s result
     * @return array<int, string> [season number => overview]
     */
    public static function extractSeasonOverviews(array $seasons): array
    {
        $results = [];
        foreach ($seasons as $number => $season) {
            $overview = trim($season['overview'] ?? '');
            if ($overview !== '') {
                $results[$number] = $overview;
            }
        }
        return $results;
    }

    /**
     * Fetches full season/episode structure (numbers, titles, air dates) for multiple
     * seasons of a show in one batched pass.
     *
     * All or nothing: a partial answer must never be mistaken for the complete show.
     *
     * @param int[] $seasonNumbers
     * @return array<int, array> [season number => TMDB season payload], without seasons TMDB
     *                           answers 404 for
     * @throws TmdbUnavailableException
     */
    public function getManySeasons(int $tmdbId, array $seasonNumbers, string $locale, int $concurrency = 8): array
    {
        $paths = [];
        foreach ($seasonNumbers as $season) {
            $paths[$season] = "/tv/{$tmdbId}/season/{$season}";
        }
        return $this->getAll($paths, $locale, $concurrency);
    }

    /**
     * What TMDB recommends to somebody who likes these titles, fetched at the same time. In the
     * order of the ids, so those of the best rated title come first.
     *
     * @param int[] $tmdbIds
     * @param 'tv'|'movie' $mediaType
     * @throws TmdbUnavailableException
     */
    public function getManyRecommendations(array $tmdbIds, string $mediaType, string $locale): array
    {
        $paths = [];
        foreach ($tmdbIds as $id) {
            $paths[$id] = "/{$mediaType}/{$id}/recommendations";
        }
        $answers = $this->getAll($paths, $locale);
        return array_merge(...array_map(fn (int $id) => $answers[$id]['results'] ?? [], array_values($tmdbIds)));
    }

    /**
     * Fetches several paths at the same time, all or nothing.
     *
     * @param array<int, string> $paths
     * @return array<int, array> under the keys of $paths, without those TMDB answers 404 for
     * @throws TmdbUnavailableException
     */
    private function getAll(array $paths, string $locale, int $concurrency = 8): array
    {
        if ($paths === []) {
            return [];
        }
        $this->requireConfigured();

        $results = [];
        $notFound = [];
        foreach (array_chunk($paths, $concurrency, true) as $batch) {
            $urls = array_map(fn (string $path) => $this->apiBase . $path . '?' . $this->query(['language' => $locale]), $batch);
            $this->runBatch($urls, $results, fn (array $data) => $data, notFound: $notFound);
        }
        $missing = array_diff_key($paths, $results, array_flip($notFound));
        if ($missing !== []) {
            throw new TmdbUnavailableException('no answer for ' . implode(', ', $missing));
        }
        return $results;
    }

    public function searchShows(string $query, string $locale = 'en-US'): array
    {
        $data = $this->singleRequest('/search/tv', ['query' => $query, 'language' => $locale]);
        return $data['results'] ?? [];
    }

    public function searchMovies(string $query, string $locale = 'en-US'): array
    {
        $data = $this->singleRequest('/search/movie', ['query' => $query, 'language' => $locale]);
        return $data['results'] ?? [];
    }

    public function getShowDetails(int $tmdbId, string $locale): ?array
    {
        $data = $this->singleRequest("/tv/{$tmdbId}", [
            'language' => $locale,
            'append_to_response' => 'content_ratings,external_ids',
        ]);
        if ($data === null) {
            return null;
        }
        $data['certification'] = self::extractShowCertification($data);
        return $data;
    }

    public function getMovieDetails(int $tmdbId, string $locale): ?array
    {
        $data = $this->singleRequest("/movie/{$tmdbId}", [
            'language' => $locale,
            'append_to_response' => 'release_dates',
        ]);
        if ($data === null) {
            return null;
        }
        $data['certification'] = self::extractMovieCertification($data);
        return $data;
    }

    public function getSeason(int $tmdbId, int $season, string $locale): ?array
    {
        return $this->singleRequest("/tv/{$tmdbId}/season/{$season}", ['language' => $locale]);
    }

    public function getShowCredits(int $tmdbId, string $locale = 'en-US'): ?array
    {
        return $this->singleRequest("/tv/{$tmdbId}/credits", ['language' => $locale]);
    }

    public function getMovieCredits(int $tmdbId, string $locale = 'en-US'): ?array
    {
        return $this->singleRequest("/movie/{$tmdbId}/credits", ['language' => $locale]);
    }

    public function getPerson(int $personId, string $locale = 'en-US'): ?array
    {
        return $this->singleRequest("/person/{$personId}", ['language' => $locale]);
    }

    public function getPersonCredits(int $personId, string $locale = 'en-US'): ?array
    {
        return $this->singleRequest("/person/{$personId}/combined_credits", ['language' => $locale]);
    }

    public function getTrendingShows(string $locale = 'en-US'): array
    {
        $data = $this->singleRequest('/trending/tv/week', ['language' => $locale]);
        return $data['results'] ?? [];
    }

    public function getPopularMovies(string $locale = 'en-US'): array
    {
        $data = $this->singleRequest('/movie/popular', ['language' => $locale]);
        return $data['results'] ?? [];
    }

    public function getSimilarShows(int $tmdbId, string $locale = 'en-US'): array
    {
        $data = $this->singleRequest("/tv/{$tmdbId}/similar", ['language' => $locale]);
        return $data['results'] ?? [];
    }

    public function getSimilarMovies(int $tmdbId, string $locale = 'en-US'): array
    {
        $data = $this->singleRequest("/movie/{$tmdbId}/similar", ['language' => $locale]);
        return $data['results'] ?? [];
    }

    /** Streaming/rent/buy availability for CERTIFICATION_COUNTRY (region drives this endpoint,
     *  not language -- same region assumption as certification). Null if TMDB has no data at
     *  all for that region (a real, fairly common case). @param 'tv'|'movie' $mediaType */
    public function getWatchProviders(int $tmdbId, string $mediaType): ?array
    {
        $data = $this->singleRequest("/{$mediaType}/{$tmdbId}/watch/providers");
        return ($data['results'] ?? [])[self::CERTIFICATION_COUNTRY] ?? null;
    }

    /** Every streaming/rent/buy provider TMDB knows for CERTIFICATION_COUNTRY, with its
     *  display priority there. @param 'tv'|'movie' $mediaType */
    public function getProviderCatalog(string $mediaType, string $locale): array
    {
        $data = $this->singleRequest("/watch/providers/{$mediaType}", [
            'watch_region' => self::CERTIFICATION_COUNTRY,
            'language' => $locale,
        ]);
        return array_map(fn ($p) => $p + ['priority' => $p['display_priorities'][self::CERTIFICATION_COUNTRY] ?? PHP_INT_MAX], $data['results'] ?? []);
    }

    /** TMDB's keyword list -- note the endpoint's response key differs by media type
     *  ('keywords' for movies, 'results' for tv). @param 'tv'|'movie' $mediaType
     *  @return array<int, array{id:int, name:string}> */
    public function getKeywords(int $tmdbId, string $mediaType): array
    {
        $data = $this->singleRequest("/{$mediaType}/{$tmdbId}/keywords");
        if ($data === null) {
            return [];
        }
        return $mediaType === 'movie' ? ($data['keywords'] ?? []) : ($data['results'] ?? []);
    }

    /** Franchise/saga grouping (e.g. "The Matrix Collection") -- movie-only TMDB concept. */
    public function getCollection(int $collectionId, string $locale): ?array
    {
        return $this->singleRequest("/collection/{$collectionId}", ['language' => $locale]);
    }

    /** Genre names for list-endpoint results, which only carry numeric genre_ids.
     *  @param int[] $genreIds @param 'tv'|'movie' $mediaType @return string[] */
    public static function genreNames(array $genreIds, string $mediaType): array
    {
        $map = $mediaType === 'tv' ? self::TV_GENRES : self::MOVIE_GENRES;
        return array_values(array_filter(array_map(fn ($id) => $map[$id] ?? null, $genreIds)));
    }

    public static function imageUrl(?string $path, string $size): ?string
    {
        return ($path === null || $path === '') ? null : self::IMAGE_BASE . '/' . $size . $path;
    }

    /** content_ratings is per-country -- pick CERTIFICATION_COUNTRY, no fallback to another
     *  country since certification systems aren't comparable across countries. */
    private static function extractShowCertification(array $showData): ?string
    {
        foreach ($showData['content_ratings']['results'] ?? [] as $entry) {
            if ($entry['iso_3166_1'] === self::CERTIFICATION_COUNTRY) {
                return $entry['rating'] !== '' ? $entry['rating'] : null;
            }
        }
        return null;
    }

    private static function extractMovieCertification(array $movieData): ?string
    {
        foreach ($movieData['release_dates']['results'] ?? [] as $entry) {
            if ($entry['iso_3166_1'] !== self::CERTIFICATION_COUNTRY) {
                continue;
            }
            foreach ($entry['release_dates'] ?? [] as $release) {
                if (($release['certification'] ?? '') !== '') {
                    return $release['certification'];
                }
            }
        }
        return null;
    }

    private function query(array $params): string
    {
        return http_build_query(['api_key' => $this->apiKey] + $params);
    }

    private function requireConfigured(): void
    {
        if (!$this->isConfigured()) {
            throw new TmdbUnavailableException('api_key is missing in config.php');
        }
    }

    /** @return array|null null if TMDB doesn't know the id
     *  @throws TmdbUnavailableException */
    private function singleRequest(string $path, array $query = []): ?array
    {
        $this->requireConfigured();

        $ch = curl_init($this->apiBase . $path . '?' . $this->query($query));
        curl_setopt_array($ch, [
            CURLOPT_RETURNTRANSFER => true,
            CURLOPT_USERAGENT => 'WatchBaer/1.0',
            CURLOPT_CONNECTTIMEOUT => 5,
            CURLOPT_TIMEOUT => 20,
        ]);
        $response = curl_exec($ch);
        $status = curl_getinfo($ch, CURLINFO_HTTP_CODE);

        if ($status === 404) {
            return null;
        }
        $data = is_string($response) && $status >= 200 && $status < 300 ? json_decode($response, true) : null;
        if (!is_array($data)) {
            // Only the path: the full url contains the api key.
            throw new TmdbUnavailableException($path . ': ' . (curl_error($ch) ?: "HTTP {$status}"));
        }
        return $data;
    }

    /**
     * Fetches every URL in $urlsByKey concurrently, decodes each successful (2xx) JSON
     * response, applies $mapper to it, and stores the result under the matching key. A 429
     * (rate limit) or 5xx (transient server error) gets one retry after a short backoff
     * instead of being dropped outright -- a genuine 404 etc. is left alone, that means the
     * id doesn't exist, not "try again". Still-failed requests after the retry are omitted
     * from $results.
     *
     * @param array<int|string, string> $urlsByKey
     * @param array<int|string, mixed> $results
     * @param array<int, int|string>|null $notFound collects the keys answered with 404, if given
     */
    private function runBatch(array $urlsByKey, array &$results, callable $mapper, int $attempt = 1, ?array &$notFound = null): void
    {
        $multi = curl_multi_init();
        $handles = [];

        foreach ($urlsByKey as $key => $url) {
            $ch = curl_init($url);
            curl_setopt_array($ch, [
                CURLOPT_RETURNTRANSFER => true,
                CURLOPT_USERAGENT => 'WatchBaer/1.0',
                CURLOPT_CONNECTTIMEOUT => 5,
                CURLOPT_TIMEOUT => 20,
            ]);
            curl_multi_add_handle($multi, $ch);
            $handles[$key] = $ch;
        }

        $running = null;
        do {
            curl_multi_exec($multi, $running);
            if (curl_multi_select($multi) === -1) {
                usleep(10_000);
            }
        } while ($running > 0);

        $retryUrls = [];
        foreach ($handles as $key => $ch) {
            $status = curl_getinfo($ch, CURLINFO_HTTP_CODE);
            if ($status >= 200 && $status < 300) {
                $data = json_decode((string) curl_multi_getcontent($ch), true);
                if (is_array($data)) {
                    $results[$key] = $mapper($data);
                }
            } elseif ($attempt === 1 && ($status === 429 || $status >= 500)) {
                $retryUrls[$key] = $urlsByKey[$key];
            } elseif ($status === 404 && $notFound !== null) {
                $notFound[] = $key;
            }
            curl_multi_remove_handle($multi, $ch);
        }
        curl_multi_close($multi);

        if ($retryUrls !== []) {
            usleep(500_000);
            $this->runBatch($retryUrls, $results, $mapper, $attempt + 1, $notFound);
        }
    }
}
