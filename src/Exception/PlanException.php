<?php

declare(strict_types=1);

namespace Oushodh\Exception;

/**
 * 403 plan_expired (the plan has ended, or a production key has no plan) or plan_limit
 * (the medicine is beyond your plan's medicines).
 */
final class PlanException extends OushodhException {}
