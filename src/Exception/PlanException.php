<?php

declare(strict_types=1);

namespace Oushodh\Exception;

/**
 * 403 plan_expired: no active plan. The API no longer sends the deprecated plan_limit.
 */
final class PlanException extends OushodhException {}
