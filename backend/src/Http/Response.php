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
        self::send($body);
    }

    /** For large answers that rarely change: the browser keeps them, but has to ask every time
     *  whether they are still current. If so, only an empty 304 goes over the line. */
    public static function revalidatedJson(mixed $data): never
    {
        $body = json_encode($data, JSON_THROW_ON_ERROR);
        $hash = md5($body);
        // Replaces what PHP sends for every session, that would forbid keeping the answer.
        header('Cache-Control: private, no-cache');
        header_remove('Pragma');
        header_remove('Expires');
        // Weak, because the web server may compress the answer. Apache then also appends to the tag.
        header("ETag: W/\"{$hash}\"");
        if (str_contains($_SERVER['HTTP_IF_NONE_MATCH'] ?? '', $hash)) {
            http_response_code(304);
            exit;
        }
        self::send($body);
    }

    private static function send(string $body): never
    {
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
