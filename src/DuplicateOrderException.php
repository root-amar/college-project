<?php
declare(strict_types=1);

namespace FoodHub;

use RuntimeException;

/**
 * Raised when a duplicate checkout submission is detected via idempotency controls.
 */
final class DuplicateOrderException extends RuntimeException
{
}
