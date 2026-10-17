<?php

declare(strict_types=1);

require __DIR__ . '/bootstrap.php';

use WatchBaer\Auth\AppAuth;
use WatchBaer\Db\Repositories\MovieRepository;
use WatchBaer\Db\Repositories\NotesRepository;
use WatchBaer\Db\Repositories\SettingsRepository;
use WatchBaer\Db\Repositories\ProgressRepository;
use WatchBaer\Db\Repositories\ShowRepository;
use WatchBaer\Db\Repositories\SyncStateRepository;
use WatchBaer\Http\Request;
use WatchBaer\Http\Router;
use WatchBaer\Http\Response;
use WatchBaer\Sync\SyncService;
use WatchBaer\Sync\ContinueWatchingBuilder;
use WatchBaer\Support\Languages;
use WatchBaer\Support\Version;

function parseLibraryFilters(Request $request): array
{
    $filters = [];
    $q = $request->query;

    if (!empty($q['genres'])) {
        $filters['genres'] = array_filter(array_map('trim', explode(',', $q['genres'])));
    }
    if (!empty($q['statuses'])) {
        $filters['statuses'] = array_filter(array_map('trim', explode(',', $q['statuses'])));
    }
    if (isset($q['year_min']) && $q['year_min'] !== '') {
        $filters['year_min'] = (int) $q['year_min'];
    }
    if (isset($q['year_max']) && $q['year_max'] !== '') {
        $filters['year_max'] = (int) $q['year_max'];
    }
    if (isset($q['rating_min']) && $q['rating_min'] !== '') {
        $filters['rating_min'] = (int) $q['rating_min'];
    }
    if (!empty($q['search'])) {
        $filters['search'] = $q['search'];
    }
    // Base set: 'watchlist' | 'watched' (movies only) | 'all' (default).
    if (in_array($q['view'] ?? null, ['watchlist', 'watched', 'all'], true)) {
        $filters['view'] = $q['view'];
    }
    if (in_array($q['progress'] ?? null, ShowRepository::PROGRESS_FILTERS, true)) {
        $filters['progress'] = $q['progress'];
    }
    // Owned or flagged as streamable: 'yes' / 'no'.
    if (in_array($q['available'] ?? null, ['yes', 'no'], true)) {
        $filters['available'] = $q['available'];
    }

    return $filters;
}

// A single-user, password-protected app opened as a homescreen webapp -- a session-only
// cookie (no lifetime) gets discarded whenever iOS/Android fully closes the standalone app
// instead of just backgrounding it, forcing a fresh login far more often than in a normal
// browser tab. 30 days matches typical "remember me" duration; gc_maxlifetime (PHP's default
// is 1440s = 24 minutes) must be raised to match, or the server-side session file expires
// long before the cookie does.
$sessionLifetimeSeconds = 60 * 60 * 24 * 30;
ini_set('session.gc_maxlifetime', (string) $sessionLifetimeSeconds);
session_set_cookie_params([
    'lifetime' => $sessionLifetimeSeconds,
    'path' => '/',
    'httponly' => true,
    'samesite' => 'Lax',
    'secure' => !empty($_SERVER['HTTPS']),
]);
session_start();

$router = new Router();

$router->get('/ping', function () {
    Response::json(['status' => 'ok', 'message' => 'Der Waschbär ist wach.', 'version' => Version::current()]);
});

$router->post('/auth/login', function (Request $request) {
    $password = $request->json()['password'] ?? '';
    $result = AppAuth::login($password);
    if ($result === AppAuth::LOGIN_RATE_LIMITED) {
        Response::error(429, 'rate_limited');
    }
    if ($result !== AppAuth::LOGIN_OK) {
        Response::error(401, 'wrong_password');
    }
    Response::json(['authenticated' => true]);
});

$router->post('/auth/logout', function () {
    AppAuth::logout();
    Response::noContent();
});

$router->get('/auth/session', function () {
    Response::json([
        'authenticated' => AppAuth::isAuthenticated(),
    ]);
});

$router->post('/sync/full', function () {
    AppAuth::requireAuth();
    $result = (new SyncService())->fullSync();
    Response::json($result);
});

$router->post('/sync/background', function () {
    AppAuth::requireAuth();
    Response::json((new SyncService())->backgroundRefresh());
});

$router->get('/sync/status', function () {
    AppAuth::requireAuth();
    Response::json((new SyncStateRepository())->all());
});

$router->get('/continue-watching', function (Request $request) {
    AppAuth::requireAuth();
    $sort = $request->query['sort'] ?? 'new';
    Response::json(['items' => (new ContinueWatchingBuilder())->build($sort)]);
});

$router->post('/watch/episode', function (Request $request) {
    AppAuth::requireAuth();
    $body = $request->json();
    $showId = (int) ($body['showId'] ?? 0);
    $season = (int) ($body['season'] ?? -1);
    $number = (int) ($body['number'] ?? -1);
    if ($showId <= 0 || $season < 0 || $number < 0) {
        Response::error(400, 'missing_fields');
    }

    (new SyncService())->markEpisodeWatched($showId, $season, $number);
    Response::json(['item' => (new ContinueWatchingBuilder())->buildOne($showId)]);
});

$router->post('/unwatch/episode', function (Request $request) {
    AppAuth::requireAuth();
    $body = $request->json();
    $showId = (int) ($body['showId'] ?? 0);
    $season = (int) ($body['season'] ?? -1);
    $number = (int) ($body['number'] ?? -1);
    if ($showId <= 0 || $season < 0 || $number < 0) {
        Response::error(400, 'missing_fields');
    }

    (new SyncService())->unmarkEpisodeWatched($showId, $season, $number);
    Response::json(['item' => (new ContinueWatchingBuilder())->buildOne($showId)]);
});

$router->post('/watch/season', function (Request $request) {
    AppAuth::requireAuth();
    $body = $request->json();
    $showId = (int) ($body['showId'] ?? 0);
    $season = (int) ($body['season'] ?? -1);
    if ($showId <= 0 || $season < 0) {
        Response::error(400, 'missing_fields');
    }

    (new SyncService())->markSeasonWatched($showId, $season);
    Response::json(['item' => (new ContinueWatchingBuilder())->buildOne($showId)]);
});

$router->post('/watch/episodes', function (Request $request) {
    AppAuth::requireAuth();
    $body = $request->json();
    $showId = (int) ($body['showId'] ?? 0);
    $episodes = $body['episodes'] ?? [];
    if ($showId <= 0 || !is_array($episodes) || $episodes === []) {
        Response::error(400, 'missing_fields');
    }

    (new SyncService())->markEpisodesWatched($showId, array_map(
        fn ($e) => ['season' => (int) $e['season'], 'number' => (int) $e['number']],
        $episodes
    ));
    Response::json(['item' => (new ContinueWatchingBuilder())->buildOne($showId)]);
});

$router->post('/shows/:id/hide', function (Request $request, array $params) {
    AppAuth::requireAuth();
    (new SyncService())->hideShow((int) $params['id']);
    Response::noContent();
});

$router->post('/shows/:id/unhide', function (Request $request, array $params) {
    AppAuth::requireAuth();
    (new SyncService())->unhideShow((int) $params['id']);
    Response::noContent();
});

$router->post('/shows/:id/refresh', function (Request $request, array $params) {
    AppAuth::requireAuth();
    Response::json(['refreshed' => (new SyncService())->refreshIfStale('show', (int) $params['id'])]);
});

$router->get('/shows/:id/season-shape', function (Request $request, array $params) {
    AppAuth::requireAuth();
    Response::json((new SyncService())->getSeasonShape((int) $params['id']));
});

$router->get('/shows/:id/progress', function (Request $request, array $params) {
    AppAuth::requireAuth();
    Response::json((new SyncService())->getProgress((int) $params['id']));
});

$router->post('/rate', function (Request $request) {
    AppAuth::requireAuth();
    $body = $request->json();
    $itemType = $body['itemType'] ?? '';
    $id = (int) ($body['id'] ?? 0);
    $rating = (int) ($body['rating'] ?? 0);
    if (!in_array($itemType, ['show', 'movie'], true) || $id <= 0 || $rating < 1 || $rating > 10) {
        Response::error(400, 'missing_fields');
    }

    (new SyncService())->rateItem($itemType, $id, $rating);
    Response::json(['rating' => $rating]);
});

$router->delete('/rate/:itemType/:id', function (Request $request, array $params) {
    AppAuth::requireAuth();
    $itemType = $params['itemType'];
    $id = (int) $params['id'];
    if (!in_array($itemType, ['show', 'movie'], true) || $id <= 0) {
        Response::error(400, 'invalid_item_type');
    }

    (new SyncService())->unrateItem($itemType, $id);
    Response::noContent();
});

// Private local note. An empty/whitespace note deletes the row instead of storing an empty
// string, so "no note" and "cleared note" are the same state.
$router->post('/note', function (Request $request) {
    AppAuth::requireAuth();
    $body = $request->json();
    $itemType = $body['itemType'] ?? '';
    $id = (int) ($body['id'] ?? 0);
    $note = trim((string) ($body['note'] ?? ''));
    if (!in_array($itemType, ['show', 'movie'], true) || $id <= 0) {
        Response::error(400, 'invalid_item_type');
    }

    if ($note === '') {
        (new NotesRepository())->delete($itemType, $id);
    } else {
        (new NotesRepository())->upsert($itemType, $id, $note);
    }
    Response::noContent();
});

$router->get('/shows', function (Request $request) {
    AppAuth::requireAuth();
    $filters = parseLibraryFilters($request);
    $sort = $request->query['sort'] ?? 'title';
    $dir = $request->query['dir'] ?? '';
    $language = (new SettingsRepository())->getLanguage();
    Response::json((new ShowRepository())->search($filters, $sort, $dir, $language));
});

$router->get('/shows/:id', function (Request $request, array $params) {
    AppAuth::requireAuth();
    $id = (int) $params['id'];
    $language = (new SettingsRepository())->getLanguage();
    $show = (new ShowRepository())->findOne($id, $language);
    if (!$show) {
        // Not synced yet -- e.g. a Recommendations/Trending/Related click. Falls back to a
        // live, non-persisting TMDB fetch instead of 404ing; nothing is written to the
        // DB until the user explicitly watchlists/watches it.
        $show = (new SyncService())->previewShow($id);
    }
    if (!$show) {
        Response::error(404, 'show_not_found');
    }
    Response::json($show);
});

$router->get('/movies', function (Request $request) {
    AppAuth::requireAuth();
    $filters = parseLibraryFilters($request);
    $sort = $request->query['sort'] ?? 'title';
    $dir = $request->query['dir'] ?? '';
    $language = (new SettingsRepository())->getLanguage();
    Response::json((new MovieRepository())->search($filters, $sort, $dir, $language));
});

$router->post('/movies/:id/refresh', function (Request $request, array $params) {
    AppAuth::requireAuth();
    Response::json(['refreshed' => (new SyncService())->refreshIfStale('movie', (int) $params['id'])]);
});

$router->get('/movies/:id', function (Request $request, array $params) {
    AppAuth::requireAuth();
    $id = (int) $params['id'];
    $language = (new SettingsRepository())->getLanguage();
    $movie = (new MovieRepository())->findOne($id, $language);
    if (!$movie) {
        $movie = (new SyncService())->previewMovie($id);
    }
    if (!$movie) {
        Response::error(404, 'movie_not_found');
    }
    Response::json($movie);
});

$router->get('/genres', function (Request $request) {
    AppAuth::requireAuth();
    $type = $request->query['type'] ?? 'shows';
    $view = $request->query['view'] ?? 'all';
    $genres = $type === 'movies'
        ? (new MovieRepository())->distinctGenres($view)
        : (new ShowRepository())->distinctGenres($view);
    Response::json($genres);
});

$router->delete('/watchlist/:itemType/:id', function (Request $request, array $params) {
    AppAuth::requireAuth();
    $itemType = $params['itemType'];
    $id = (int) $params['id'];
    if (!in_array($itemType, ['show', 'movie'], true) || $id <= 0) {
        Response::error(400, 'invalid_item_type');
    }

    (new SyncService())->removeFromWatchlist($itemType, $id);
    Response::noContent();
});

$router->post('/watchlist', function (Request $request) {
    AppAuth::requireAuth();
    $body = $request->json();
    $itemType = $body['itemType'] ?? '';
    $id = (int) ($body['id'] ?? 0);
    if (!in_array($itemType, ['show', 'movie'], true) || $id <= 0) {
        Response::error(400, 'invalid_item_type');
    }
    // The watchlist is "not started yet", recomputeProgress() would take a started show off again.
    if ($itemType === 'show' && (new ProgressRepository())->getCompleted($id) > 0) {
        Response::error(409, 'show_already_started');
    }

    (new SyncService())->addToWatchlist($itemType, $id);
    Response::noContent();
});

$router->post('/streaming', function (Request $request) {
    AppAuth::requireAuth();
    $body = $request->json();
    $itemType = $body['itemType'] ?? '';
    $id = (int) ($body['id'] ?? 0);
    if (!in_array($itemType, ['show', 'movie'], true) || $id <= 0) {
        Response::error(400, 'invalid_item_type');
    }

    (new SyncService())->setStreaming($itemType, $id);
    Response::noContent();
});

$router->delete('/streaming/:itemType/:id', function (Request $request, array $params) {
    AppAuth::requireAuth();
    $itemType = $params['itemType'];
    $id = (int) $params['id'];
    if (!in_array($itemType, ['show', 'movie'], true) || $id <= 0) {
        Response::error(400, 'invalid_item_type');
    }

    (new SyncService())->unsetStreaming($itemType, $id);
    Response::noContent();
});

$router->post('/collection', function (Request $request) {
    AppAuth::requireAuth();
    $id = (int) ($request->json()['id'] ?? 0);
    if ($id <= 0) {
        Response::error(400, 'missing_fields');
    }

    (new SyncService())->addToCollection($id);
    Response::noContent();
});

$router->delete('/collection/:id', function (Request $request, array $params) {
    AppAuth::requireAuth();
    $id = (int) $params['id'];
    if ($id <= 0) {
        Response::error(400, 'missing_fields');
    }

    (new SyncService())->removeFromCollection($id);
    Response::noContent();
});

$router->post('/collection/season', function (Request $request) {
    AppAuth::requireAuth();
    $body = $request->json();
    $showId = (int) ($body['showId'] ?? 0);
    $season = (int) ($body['season'] ?? -1);
    if ($showId <= 0 || $season < 0) {
        Response::error(400, 'missing_fields');
    }

    (new SyncService())->collectSeason($showId, $season);
    Response::noContent();
});

$router->delete('/collection/season/:showId/:season', function (Request $request, array $params) {
    AppAuth::requireAuth();
    $showId = (int) $params['showId'];
    $season = (int) $params['season'];
    if ($showId <= 0 || $season < 0) {
        Response::error(400, 'missing_fields');
    }

    (new SyncService())->uncollectSeason($showId, $season);
    Response::noContent();
});

$router->get('/search', function (Request $request) {
    AppAuth::requireAuth();
    $query = trim($request->query['q'] ?? '');
    Response::json($query === '' ? [] : (new SyncService())->searchTmdb($query));
});

$router->get('/recommendations/shows', function () {
    AppAuth::requireAuth();
    Response::json((new SyncService())->recommendedShows());
});

$router->get('/recommendations/movies', function () {
    AppAuth::requireAuth();
    Response::json((new SyncService())->recommendedMovies());
});

$router->get('/trending/shows', function () {
    AppAuth::requireAuth();
    Response::json((new SyncService())->trendingShows());
});

$router->get('/popular/movies', function () {
    AppAuth::requireAuth();
    Response::json((new SyncService())->popularMovies());
});

$router->get('/shows/:id/related', function (Request $request, array $params) {
    AppAuth::requireAuth();
    Response::json((new SyncService())->relatedShows((int) $params['id']));
});

$router->get('/movies/:id/related', function (Request $request, array $params) {
    AppAuth::requireAuth();
    Response::json((new SyncService())->relatedMovies((int) $params['id']));
});

$router->get('/shows/:id/cast', function (Request $request, array $params) {
    AppAuth::requireAuth();
    Response::json((new SyncService())->castFor('show', (int) $params['id']));
});

$router->get('/movies/:id/cast', function (Request $request, array $params) {
    AppAuth::requireAuth();
    Response::json((new SyncService())->castFor('movie', (int) $params['id']));
});

$router->get('/shows/:id/watch-providers', function (Request $request, array $params) {
    AppAuth::requireAuth();
    Response::json((new SyncService())->watchProvidersFor('show', (int) $params['id']));
});

$router->get('/movies/:id/watch-providers', function (Request $request, array $params) {
    AppAuth::requireAuth();
    Response::json((new SyncService())->watchProvidersFor('movie', (int) $params['id']));
});

$router->get('/shows/:id/keywords', function (Request $request, array $params) {
    AppAuth::requireAuth();
    Response::json((new SyncService())->keywordsFor('show', (int) $params['id']));
});

$router->get('/movies/:id/keywords', function (Request $request, array $params) {
    AppAuth::requireAuth();
    Response::json((new SyncService())->keywordsFor('movie', (int) $params['id']));
});

$router->get('/collections/:id', function (Request $request, array $params) {
    AppAuth::requireAuth();
    $collection = (new SyncService())->collectionFor((int) $params['id']);
    if (!$collection) {
        Response::error(404, 'collection_not_found');
    }
    Response::json($collection);
});

$router->get('/people/:id', function (Request $request, array $params) {
    AppAuth::requireAuth();
    $person = (new SyncService())->personDetail((int) $params['id']);
    if (!$person) {
        Response::error(404, 'person_not_found');
    }
    Response::json($person);
});

$router->get('/people/:id/credits', function (Request $request, array $params) {
    AppAuth::requireAuth();
    Response::json((new SyncService())->personCredits((int) $params['id']));
});

$router->post('/watch/movie', function (Request $request) {
    AppAuth::requireAuth();
    $movieId = (int) ($request->json()['movieId'] ?? 0);
    if ($movieId <= 0) {
        Response::error(400, 'missing_fields');
    }

    (new SyncService())->markMovieWatched($movieId);
    Response::noContent();
});

$router->get('/settings', function () {
    AppAuth::requireAuth();
    $settings = new SettingsRepository();
    Response::json([
        'language' => $settings->getLanguage(),
        'availableLanguages' => Languages::all(),
        'theme' => $settings->getTheme(),
        'streamingProviders' => $settings->getStreamingProviders(),
    ]);
});

$router->get('/watch-providers', function () {
    AppAuth::requireAuth();
    Response::json((new SyncService())->watchProviderCatalog());
});

$router->post('/settings', function (Request $request) {
    AppAuth::requireAuth();
    $body = $request->json();
    $settings = new SettingsRepository();

    if (array_key_exists('language', $body)) {
        if (!Languages::isSupported($body['language'])) {
            Response::error(400, 'unsupported_language');
        }
        $settings->setLanguage($body['language']);

        // Syncing for the new language (fetching missing translations) no longer runs
        // inline here -- with many shows this is a timeout risk on shared hosting with a
        // tight max_execution_time. The frontend triggers POST /sync/full separately and shows
        // progress via the existing sync UI status.
    }

    if (array_key_exists('theme', $body)) {
        $theme = $body['theme'];
        if ($theme !== null && !in_array($theme, ['light', 'dark'], true)) {
            Response::error(400, 'invalid_theme');
        }
        $settings->setTheme($theme);
    }

    if (array_key_exists('streamingProviders', $body)) {
        $providers = $body['streamingProviders'];
        $valid = is_array($providers) && count($providers) <= 100
            && array_filter($providers, fn ($id) => !is_int($id) || $id <= 0) === [];
        if (!$valid) {
            Response::error(400, 'invalid_streaming_providers');
        }
        $settings->setStreamingProviders(array_unique($providers));
    }

    Response::json([
        'language' => $settings->getLanguage(),
        'theme' => $settings->getTheme(),
        'streamingProviders' => $settings->getStreamingProviders(),
    ]);
});

try {
    $router->dispatch(new Request());
} catch (\Throwable $e) {
    Response::error(500, 'server_error', $e->getMessage());
}
