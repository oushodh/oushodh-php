<?php

declare(strict_types=1);

namespace Oushodh;

/**
 * The `code` of an error body. Match on it, never on the message.
 */
enum ErrorCode: string
{
    case BadRequest = 'bad_request';
    case Unauthorized = 'unauthorized';
    case PlanExpired = 'plan_expired';
    case PlanRequired = 'plan_required';
    case InvalidCursor = 'invalid_cursor';
    case BodyTooLarge = 'body_too_large';
    case NotFound = 'not_found';
    case RateLimited = 'rate_limited';
    case QuotaExceeded = 'quota_exceeded';
    case DailyPageLimit = 'daily_page_limit';
    case DailySearchLimit = 'daily_search_limit';
    case DailyLimit = 'daily_limit';
    case SweepPaused = 'sweep_paused';
    case Busy = 'busy';
    case Internal = 'internal';
}
