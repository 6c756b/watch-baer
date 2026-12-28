<?php

declare(strict_types=1);

namespace WatchBaer\Support;

use RuntimeException;

/** A failure the client can be told about: index.php turns it into this status and error code. */
class ApiException extends RuntimeException
{
    /** @param string $errorCode stable, language-neutral, the frontend translates it */
    public function __construct(
        public readonly int $status,
        public readonly string $errorCode,
        ?string $logMessage = null,
    ) {
        parent::__construct($logMessage ?? $errorCode);
    }
}
