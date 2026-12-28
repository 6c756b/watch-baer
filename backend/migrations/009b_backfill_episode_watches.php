<?php

// One-off backfill: reconstructs per-episode watched state in episode_watches from
// show_progress's aggregate last_episode pointer, since per-episode watch history never
// existed locally before this migration -- SyncService::getProgress() used to ask Trakt live
// on every request instead (see 008_tmdb_backfill.sql / CHANGELOG for context).
//
// This is a BEST-EFFORT reconstruction, not a faithful replay: it assumes every episode from
// season 1 episode 1 up to the last-watched pointer was seen (linear watching), which matches
// how this app's own "mark watched" cascade has always worked, but can't account for episodes
// skipped or watched out of order via another Trakt client.
//
// Only meaningful on a database that already has show_progress rows from before this
// migration -- a fresh install has none, so this script is a no-op there. Safe to re-run
// (episode_watches inserts are idempotent).
//
// Run once, after the SyncService rewrite (008/009 migrations + repository renames) is
// already in place: php backend/migrations/009b_backfill_episode_watches.php

require __DIR__ . '/../bootstrap.php';

use WatchBaer\Db\Database;
use WatchBaer\Db\Repositories\EpisodeWatchRepository;
use WatchBaer\Sync\SyncService;

$sync = new SyncService();
$episodeWatches = new EpisodeWatchRepository();

$rows = Database::pdo()->query(
    'SELECT show_tmdb_id, last_watched_at, last_episode_season, last_episode_number
     FROM show_progress WHERE last_episode_season IS NOT NULL'
)->fetchAll();

echo count($rows) . " show(s) with a watch pointer to reconstruct.\n";

$done = 0;
$skipped = 0;
foreach ($rows as $row) {
    $showTmdbId = (int) $row['show_tmdb_id'];
    $lastSeason = (int) $row['last_episode_season'];
    $lastNumber = (int) $row['last_episode_number'];
    $watchedAt = $row['last_watched_at'] ?? date('Y-m-d H:i:s');

    try {
        $structure = $sync->ensureSeasonStructure($showTmdbId);
    } catch (Throwable $e) {
        echo "SKIP show {$showTmdbId}: {$e->getMessage()}\n";
        $skipped++;
        continue;
    }

    foreach ($structure['seasons'] as $season) {
        if ($season['number'] > $lastSeason) {
            break;
        }
        $numbers = array_column($season['episodes'], 'number');
        if ($season['number'] === $lastSeason) {
            $numbers = array_filter($numbers, fn ($n) => $n <= $lastNumber);
        }
        if ($numbers !== []) {
            $episodeWatches->markMany($showTmdbId, [$season['number'] => array_values($numbers)], $watchedAt);
        }
    }

    // Recompute show_progress's aggregates from what was just written -- confirms
    // consistency and fills in fields the raw pointer alone doesn't carry (next_episode_*).
    $sync->refreshProgress($showTmdbId);

    $done++;
    if ($done % 10 === 0) {
        echo "{$done}/" . count($rows) . " done...\n";
    }
}

echo "Finished: {$done} show(s) reconstructed, {$skipped} skipped (TMDB lookup failed).\n";
