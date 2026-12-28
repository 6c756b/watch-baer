<?php

declare(strict_types=1);

namespace WatchBaer\Support;

use DateTimeImmutable;
use DateTimeZone;

/** Timestamps are UTC everywhere (see bootstrap.php). Air dates are plain calendar days though,
 *  so whether an episode is out depends on what day it is where the user lives. */
final class Clock
{
    public static function timezone(): DateTimeZone
    {
        return new DateTimeZone(Config::load()['cron']['timezone'] ?? 'UTC');
    }

    /** Y-m-d */
    public static function today(): string
    {
        return (new DateTimeImmutable('now', self::timezone()))->format('Y-m-d');
    }
}
