<?php

namespace WatchBaer\Cron;

use DateTime;
use DateTimeZone;
use WatchBaer\Db\Repositories\SyncStateRepository;
use WatchBaer\Sync\SyncService;

/**
 * Optional: the app keeps itself fresh without any cron (per-item refresh on detail page open
 * plus small background batches, see SyncService::refreshIfStale()/backgroundRefresh()). For
 * hosts that do have a cron slot, this additionally runs a full sync once per night. The hour
 * window plus the 20h staleness check reliably add up to "once per night", even if the host's
 * cron fires multiple times within the window -- after the first successful run, isStale(20h)
 * stays false for the rest of the window and the following day.
 */
final class NightlySyncJob
{
    private const START_HOUR = 3;
    private const END_HOUR = 5;
    private const STALE_HOURS = 20;

    private DateTimeZone $timezone;

    public function __construct()
    {
        $configFile = __DIR__ . '/../../config/config.php';
        $config = is_file($configFile) ? require $configFile : [];
        // Deliberately a SEPARATE, explicit timezone only for the "is it night right now?"
        // question -- the global PHP timezone stays UTC (see bootstrap.php), so isStale()
        // keeps comparing correctly against the (also UTC-normalized) DB timestamps.
        $this->timezone = new DateTimeZone($config['cron']['timezone'] ?? 'UTC');
    }

    /** $currentHour only for testing -- during actual cron runs, always the real local hour. */
    public function runIfDue(?int $currentHour = null): void
    {
        $hour = $currentHour ?? (int) (new DateTime('now', $this->timezone))->format('G');
        if ($hour < self::START_HOUR || $hour >= self::END_HOUR) {
            echo "NightlySyncJob: außerhalb des Nachtfensters ({$hour} Uhr {$this->timezone->getName()}), übersprungen.\n";
            return;
        }

        if (!(new SyncStateRepository())->isStale('full', self::STALE_HOURS * 60)) {
            echo "NightlySyncJob: bereits aktuell, nichts zu tun.\n";
            return;
        }

        echo "NightlySyncJob: starte Full-Sync...\n";
        $result = (new SyncService())->fullSync();
        echo "NightlySyncJob: fertig - {$result['shows']} Serien, {$result['movies']} Filme, "
            . "{$result['skipped']} übersprungen.\n";
    }
}
