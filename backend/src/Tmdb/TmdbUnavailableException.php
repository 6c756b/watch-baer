<?php

declare(strict_types=1);

namespace WatchBaer\Tmdb;

use WatchBaer\Support\ApiException;

/** TMDB gave no usable answer. Not the same as "TMDB doesn't know this title", that is a null. */
final class TmdbUnavailableException extends ApiException
{
    public function __construct(string $logMessage)
    {
        parent::__construct(502, 'tmdb_unavailable', 'TMDB: ' . $logMessage);
    }
}
