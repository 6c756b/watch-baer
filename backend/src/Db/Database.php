<?php

declare(strict_types=1);

namespace WatchBaer\Db;

use PDO;
use Throwable;
use WatchBaer\Support\Clock;
use WatchBaer\Support\Config;

final class Database
{
    private static ?PDO $pdo = null;

    public static function pdo(): PDO
    {
        if (self::$pdo === null) {
            $db = Config::load()['db'];
            $dsn = "mysql:host={$db['host']};dbname={$db['name']};charset=utf8mb4";
            self::$pdo = new PDO($dsn, $db['user'], $db['pass'], [
                PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
                PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
            ]);
            // Depending on the host, MySQL runs with the server's system timezone instead of
            // UTC -- without explicitly aligning it here, NOW() would drift from PHP's
            // time()/date() (always UTC), which would skew every comparison between a DB
            // timestamp and PHP time (e.g. SyncStateRepository::isStale(), AppAuth's login lockout).
            // @today is the user's calendar day, for comparisons with air dates (see Clock).
            self::$pdo->prepare("SET time_zone = '+00:00', @today = :today")->execute(['today' => Clock::today()]);
        }
        return self::$pdo;
    }

    /** All writes in $work take effect together or not at all. Keep TMDB requests out of it. */
    public static function transaction(callable $work): void
    {
        $pdo = self::pdo();
        $pdo->beginTransaction();
        try {
            $work();
            $pdo->commit();
        } catch (Throwable $e) {
            $pdo->rollBack();
            throw $e;
        }
    }
}
