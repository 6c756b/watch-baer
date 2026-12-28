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
use WatchBaer\Support\ApiException;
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

$router = new Router();

$router->get('/ping', function () {
    Response::json(['status' => 'ok', 'message' => 'Der Waschbär ist wach.', 'version' => Version::current()]);
});

$router->post('/auth/login', function (Request $request) {
    $result = AppAuth::login($request->string('password'));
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
    $showId = $request->int('showId');
    $season = $request->int('season', 0);
    $number = $request->int('number', 0);

    (new SyncService())->markEpisodeWatched($showId, $season, $number);
    Response::json(['item' => (new ContinueWatchingBuilder())->buildOne($showId)]);
});

$router->post('/unwatch/episode', function (Request $request) {
    AppAuth::requireAuth();
    $showId = $request->int('showId');
    $season = $request->int('season', 0);
    $number = $request->int('number', 0);

    (new SyncService())->unmarkEpisodeWatched($showId, $season, $number);
    Response::json(['item' => (new ContinueWatchingBuilder())->buildOne($showId)]);
});

$router->post('/watch/season', function (Request $request) {
    AppAuth::requireAuth();
    $showId = $request->int('showId');
    $season = $request->int('season', 0);

    (new SyncService())->markSeasonWatched($showId, $season);
    Response::json(['item' => (new ContinueWatchingBuilder())->buildOne($showId)]);
});

$router->post('/watch/episodes', function (Request $request) {
    AppAuth::requireAuth();
    $showId = $request->int('showId');
    $episodes = $request->json()['episodes'] ?? null;
    if (!is_array($episodes) || $episodes === [] || array_filter($episodes, 'is_array') !== $episodes) {
        Response::error(400, 'missing_fields');
    }

    (new SyncService())->markEpisodesWatched($showId, array_map(
        fn ($e) => ['season' => Request::toInt($e['season'] ?? null, 0), 'number' => Request::toInt($e['number'] ?? null, 0)],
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
    $itemType = $request->itemType();
    $id = $request->int('id');
    $rating = $request->int('rating');
    if ($rating > 10) {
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
    $itemType = $request->itemType();
    $id = $request->int('id');
    $note = trim($request->string('note'));
    if (strlen($note) > NotesRepository::MAX_BYTES) {
        Response::error(400, 'note_too_long');
    }

    if ($note === '') {
        (new NotesRepository())->delete($itemType, $id);
    } else {
        (new NotesRepository())->upsert($itemType, $id, $note);
    }
    Response::noContent();
});

// The whole library in one response, for clients that filter and sort locally (Watchbaer).
$router->get('/library', function () {
    AppAuth::requireAuth();
    $language = (new SettingsRepository())->getLanguage();
    Response::revalidatedJson([
        ...(new ShowRepository())->library($language),
        ...(new MovieRepository())->library($language),
    ]);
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
    $itemType = $request->itemType();
    $id = $request->int('id');
    // The watchlist is "not started yet", recomputeProgress() would take a started show off again.
    if ($itemType === 'show' && (new ProgressRepository())->getCompleted($id) > 0) {
        Response::error(409, 'show_already_started');
    }

    (new SyncService())->addToWatchlist($itemType, $id);
    Response::noContent();
});

$router->post('/streaming', function (Request $request) {
    AppAuth::requireAuth();
    $itemType = $request->itemType();
    $id = $request->int('id');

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
    $id = $request->int('id');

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
    $showId = $request->int('showId');
    $season = $request->int('season', 0);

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
    $movieId = $request->int('movieId');

    // Optional: undoing "not watched" brings the original date back.
    (new SyncService())->markMovieWatched($movieId, $request->pastTimestamp('watchedAt'));
    Response::noContent();
});

$router->post('/unwatch/movie', function (Request $request) {
    AppAuth::requireAuth();
    (new SyncService())->unmarkMovieWatched($request->int('movieId'));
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
        if (!is_string($body['language']) || !Languages::isSupported($body['language'])) {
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

header_remove('X-Powered-By');
header('X-Content-Type-Options: nosniff');
header('Referrer-Policy: same-origin');
header("Content-Security-Policy: default-src 'none'; frame-ancestors 'none'");

try {
    AppAuth::startSession();
    $router->dispatch(new Request());
} catch (ApiException $e) {
    Response::error($e->status, $e->errorCode, $e->status >= 500 ? $e->getMessage() : null);
} catch (\Throwable $e) {
    Response::error(500, 'server_error', $e->getMessage());
}
