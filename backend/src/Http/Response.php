<?php

declare(strict_types=1);

namespace WatchBaer\Http;

final class Response
{
    public static function json(mixed $data, int $status = 200): never
    {
        // Fails before anything is sent, otherwise a broken text would end as an empty 200.
        $body = json_encode($data, JSON_THROW_ON_ERROR);
        http_response_code($status);
        header('Content-Type: application/json');
        echo $body;
        exit;
    }

    /** $code is a stable, language-neutral error code (the frontend translates it via i18n). */
    public static function error(int $status, string $code, ?string $logMessage = null): never
    {
        if ($logMessage !== null || $status >= 500) {
            error_log($logMessage ?? $code);
        }
        self::json(['error' => $code], $status);
    }

    public static function noContent(): never
    {
        http_response_code(204);
        exit;
    }

    public static function redirect(string $url): never
    {
        header('Location: ' . $url);
        exit;
    }
}
