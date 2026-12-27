<?php

declare(strict_types=1);

namespace Oushodh\Exception;

use Oushodh\ErrorCode;

/**
 * 429 rate_limited (too many requests in a minute), quota_exceeded (the month's requests are used up) or a daily code:
 * daily_page_limit, daily_search_limit, sweep_paused or daily_limit. Only rate_limited is retried.
 *
 * `retryAfter` is the seconds the `Retry-After` header says to wait, or null when it is missing.
 */
final class RateLimitException extends OushodhException
{
    public function __construct(
        string $message,
        ?ErrorCode $errorCode,
        public readonly ?int $retryAfter,
    ) {
        parent::__construct($message, 429, $errorCode);
    }
}
