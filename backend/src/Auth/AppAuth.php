<?php

declare(strict_types=1);

namespace WatchBaer\Auth;

use WatchBaer\Db\Database;
use WatchBaer\Http\Request;
use WatchBaer\Http\Response;
use WatchBaer\Support\Config;

final class AppAuth
{
    public const LOGIN_OK = 'ok';
    public const LOGIN_WRONG_PASSWORD = 'wrong_password';
    public const LOGIN_RATE_LIMITED = 'rate_limited';

    /** From this failed attempt onward, an increasing lockout applies (2^(n-THRESHOLD) minutes). */
    private const THROTTLE_THRESHOLD = 5;
    private const MAX_LOCKOUT_MINUTES = 24 * 60;

    /** Failed attempts per hour from all addresses together. Stops someone who has many of them;
     *  meanwhile nobody can log in, but sessions that already exist keep working. */
    private const GLOBAL_LIMIT = 50;
    private const GLOBAL_WINDOW_MINUTES = 60;
    /** Its row in login_attempts, where locked_until marks the end of the current window. */
    private const GLOBAL_KEY = '*';

    /** A single-user app opened as a homescreen webapp -- a session-only cookie (no lifetime)
     *  gets discarded whenever iOS/Android fully closes the standalone app instead of just
     *  backgrounding it, forcing a fresh login far more often than in a normal browser tab. */
    private const SESSION_SECONDS = 60 * 60 * 24 * 30;
    private const SESSION_NAME = 'watchbaer';
    private const RENEW_AFTER_SECONDS = 60 * 60 * 24;

    public static function startSession(): void
    {
        // PHP's default is 24 minutes, the session file would expire long before the cookie.
        ini_set('session.gc_maxlifetime', (string) self::SESSION_SECONDS);
        // Refuses session ids the server didn't create itself.
        ini_set('session.use_strict_mode', '1');
        // A name and path of its own: with PHP's defaults every PHP app on the same domain shares
        // one session, and logging out of one would log out of all of them.
        session_name(self::SESSION_NAME);
        session_set_cookie_params([
            'lifetime' => self::SESSION_SECONDS,
            'path' => Request::basePath(),
            'httponly' => true,
            'samesite' => 'Lax',
            'secure' => !empty($_SERVER['HTTPS']),
        ]);
        session_start();

        // PHP sends the cookie only once, so it would run out 30 days after the login no matter
        // how often the app is used. Sent again once a day, it counts from the last visit.
        if (self::isAuthenticated() && ($_SESSION['renewed_at'] ?? 0) < time() - self::RENEW_AFTER_SECONDS) {
            $_SESSION['renewed_at'] = time();
            $options = session_get_cookie_params();
            unset($options['lifetime']);
            setcookie((string) session_name(), (string) session_id(), ['expires' => time() + self::SESSION_SECONDS] + $options);
        }
    }

    public static function login(string $password): string
    {
        $client = self::clientKey($_SERVER['REMOTE_ADDR'] ?? '');
        if (!self::oneAtATime(fn () => self::reserveAttempt($client))) {
            return self::LOGIN_RATE_LIMITED;
        }

        $hash = self::passwordHash();
        if ($hash === '' || !password_verify($password, $hash)) {
            return self::LOGIN_WRONG_PASSWORD;
        }

        self::oneAtATime(fn () => Database::pdo()
            ->prepare('DELETE FROM login_attempts WHERE ip_address IN (:client, :global)')
            ->execute(['client' => $client, 'global' => self::GLOBAL_KEY]));

        session_regenerate_id(true);
        $_SESSION['password_key'] = self::passwordKey();
        $_SESSION['renewed_at'] = time();
        return self::LOGIN_OK;
    }

    /** Counts the attempt before the password is checked (a successful login clears it again).
     *  Counting afterwards would let parallel requests all pass before the first one is counted. */
    private static function reserveAttempt(string $client): bool
    {
        $pdo = Database::pdo();
        // A day without attempts wipes the slate clean, and keeps the table small.
        $pdo->exec(
            'DELETE FROM login_attempts
             WHERE updated_at < NOW() - INTERVAL 1 DAY AND (locked_until IS NULL OR locked_until < NOW())'
        );
        $global = self::attempts(self::GLOBAL_KEY);
        $own = self::attempts($client);
        $now = date('Y-m-d H:i:s');

        $windowEnd = $global['locked_until'];
        $globalAttempts = (int) $global['attempts'];
        if ($windowEnd === null || $windowEnd <= $now) {
            $windowEnd = self::inMinutes(self::GLOBAL_WINDOW_MINUTES);
            $globalAttempts = 0;
        }
        if ($globalAttempts >= self::GLOBAL_LIMIT || ($own['locked_until'] !== null && $own['locked_until'] > $now)) {
            return false;
        }

        $attempts = (int) $own['attempts'] + 1;
        $over = $attempts - self::THROTTLE_THRESHOLD;
        // The exponent is capped as well, 2 ** 100 doesn't fit into a date.
        $lockedUntil = $over >= 0 ? self::inMinutes(min(self::MAX_LOCKOUT_MINUTES, 2 ** min($over, 20))) : null;
        $store = $pdo->prepare(
            'INSERT INTO login_attempts (ip_address, attempts, locked_until) VALUES (:key, :attempts, :locked_until)
             ON DUPLICATE KEY UPDATE attempts = VALUES(attempts), locked_until = VALUES(locked_until)'
        );
        $store->execute(['key' => $client, 'attempts' => $attempts, 'locked_until' => $lockedUntil]);
        $store->execute(['key' => self::GLOBAL_KEY, 'attempts' => $globalAttempts + 1, 'locked_until' => $windowEnd]);
        return true;
    }

    /** @return array{attempts: int|string, locked_until: ?string} */
    private static function attempts(string $key): array
    {
        $stmt = Database::pdo()->prepare('SELECT attempts, locked_until FROM login_attempts WHERE ip_address = :key');
        $stmt->execute(['key' => $key]);
        return $stmt->fetch() ?: ['attempts' => 0, 'locked_until' => null];
    }

    /** Runs $work for one login at a time. A named lock instead of row locks: those deadlock when
     *  two logins arrive while the table is empty. */
    private static function oneAtATime(callable $work): bool
    {
        $pdo = Database::pdo();
        // Named locks are shared by all databases of the server, hence the database's name in it.
        if ((int) $pdo->query("SELECT GET_LOCK(CONCAT(LEFT(DATABASE(), 50), '.login'), 10)")->fetchColumn() !== 1) {
            return false;
        }
        try {
            return $work();
        } finally {
            $pdo->query("SELECT RELEASE_LOCK(CONCAT(LEFT(DATABASE(), 50), '.login'))")->fetchColumn();
        }
    }

    /** One IPv6 connection usually owns a whole /64 network, so that counts as one client. */
    private static function clientKey(string $ip): string
    {
        $packed = @inet_pton($ip);
        if ($packed === false) {
            return 'unknown';
        }
        // IPv4 written as IPv6 (::ffff:1.2.3.4) would otherwise all share one network.
        if (str_starts_with($packed, str_repeat("\0", 10) . "\xff\xff")) {
            $packed = substr($packed, 12);
        }
        return strlen($packed) === 4
            ? (string) inet_ntop($packed)
            : inet_ntop(substr($packed, 0, 8) . str_repeat("\0", 8)) . '/64';
    }

    private static function inMinutes(int $minutes): string
    {
        return date('Y-m-d H:i:s', time() + $minutes * 60);
    }

    public static function logout(): void
    {
        $_SESSION = [];
        session_destroy();
    }

    /** The session belongs to the password it was opened with: changing it logs out everywhere. */
    public static function isAuthenticated(): bool
    {
        return hash_equals(self::passwordKey(), (string) ($_SESSION['password_key'] ?? ''));
    }

    private static function passwordHash(): string
    {
        return Config::load()['app']['password_hash'] ?? '';
    }

    private static function passwordKey(): string
    {
        return hash('sha256', self::passwordHash());
    }

    public static function requireAuth(): void
    {
        if (!self::isAuthenticated()) {
            Response::error(401, 'not_authenticated');
        }
        // PHP holds an exclusive lock on the session file until the request ends, which
        // serializes every request of this session behind a long-running one (e.g. a sync):
        // the whole UI hung on loading skeletons until it finished. Protected routes only read
        // the session, so release the lock right after the check. $_SESSION stays readable.
        session_write_close();
    }
}
