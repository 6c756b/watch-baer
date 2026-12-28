<?php

declare(strict_types=1);

namespace WatchBaer\Http;

use DateTimeImmutable;
use WatchBaer\Support\ApiException;

final class Request
{
    public readonly string $method;
    public readonly string $path;
    public readonly array $query;
    private array $jsonBody;

    public function __construct()
    {
        $this->method = $_SERVER['REQUEST_METHOD'] ?? 'GET';
        $base = self::basePath();
        $path = $base === '/' ? self::uriPath() : substr(self::uriPath(), strlen($base));
        $this->path = rtrim($path, '/') ?: '/';
        // ?q[]=x arrives as an array, no route expects that.
        $this->query = array_filter($_GET, 'is_string');
    }

    /** The url path of the api folder, "/" if there is none. Taken from the request, so it works at
     *  the domain root (/api) and in any subfolder (/watchbaer/api) without configuration. */
    public static function basePath(): string
    {
        return preg_match('#^.*?/api(?=/|$)#', self::uriPath(), $match) ? $match[0] : '/';
    }

    private static function uriPath(): string
    {
        return parse_url($_SERVER['REQUEST_URI'] ?? '/', PHP_URL_PATH) ?: '/';
    }

    /** The body, an empty one counts as no fields. */
    public function json(): array
    {
        if (!isset($this->jsonBody)) {
            $raw = (string) file_get_contents('php://input');
            $body = $raw === '' ? [] : json_decode($raw, true);
            if (!is_array($body)) {
                throw new ApiException(400, 'invalid_body');
            }
            $this->jsonBody = $body;
        }
        return $this->jsonBody;
    }

    /** A whole number from the body, ids by default. */
    public function int(string $field, int $min = 1): int
    {
        return self::toInt($this->json()[$field] ?? null, $min);
    }

    /** A text from the body, "" if it's missing. */
    public function string(string $field): string
    {
        $value = $this->json()[$field] ?? '';
        return is_string($value) ? $value : throw new ApiException(400, 'missing_fields');
    }

    /** A UTC timestamp (Y-m-d H:i:s) from the body that isn't in the future, null if it's missing. */
    public function pastTimestamp(string $field): ?string
    {
        $value = $this->string($field);
        if ($value === '') {
            return null;
        }
        $time = DateTimeImmutable::createFromFormat('!Y-m-d H:i:s', $value);
        // Comparing the text again also refuses dates PHP would correct, like February 31st.
        $isValid = $time && $time->format('Y-m-d H:i:s') === $value && $time->getTimestamp() <= time();
        return $isValid && $time->format('Y') >= '1900' ? $value : throw new ApiException(400, 'missing_fields');
    }

    /** @return 'show'|'movie' */
    public function itemType(): string
    {
        $type = $this->json()['itemType'] ?? null;
        return $type === 'show' || $type === 'movie' ? $type : throw new ApiException(400, 'invalid_item_type');
    }

    /** Refuses what doesn't fit into the database's INT UNSIGNED columns. */
    public static function toInt(mixed $value, int $min = 1): int
    {
        $number = filter_var($value, FILTER_VALIDATE_INT, ['options' => ['min_range' => $min, 'max_range' => 4294967295]]);
        return $number !== false ? $number : throw new ApiException(400, 'missing_fields');
    }
}
