<?php
declare(strict_types=1);

use FoodHub\Security;

if (!function_exists('e')) {
    /**
     * Escape untrusted strings for safe HTML output.
     */
    function e(?string $value): string
    {
        return Security::e($value);
    }
}
