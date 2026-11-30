<?php

declare(strict_types=1);

namespace Oushodh\Exception;

/**
 * 403 plan_expired: the plan has ended, or a production app's key has no plan. The API no longer
 * sends the deprecated plan_limit.
 */
final class PlanException extends OushodhException {}
