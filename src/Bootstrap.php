<?php
declare(strict_types=1);

namespace FoodHub;

use mysqli;

require_once __DIR__ . '/Env.php';
require_once __DIR__ . '/Security.php';
require_once __DIR__ . '/Database.php';
require_once __DIR__ . '/MenuRepository.php';
require_once __DIR__ . '/CartService.php';
require_once __DIR__ . '/CustomerValidator.php';
require_once __DIR__ . '/CustomerService.php';
require_once __DIR__ . '/CheckoutValidator.php';
require_once __DIR__ . '/DuplicateOrderException.php';
require_once __DIR__ . '/OrderService.php';
require_once __DIR__ . '/helpers.php';

/**
 * Shared application bootstrap for web entry points and CLI tooling.
 */
final class Bootstrap
{
    private static bool $initialized = false;

    public static function appRoot(): string
    {
        return dirname(__DIR__);
    }

    public static function init(bool $startWebSession = true): void
    {
        if (self::$initialized) {
            return;
        }

        $root = self::appRoot();
        Env::load($root . '/.env');

        $debug = Env::bool('APP_DEBUG', false);
        ini_set('display_errors', $debug ? '1' : '0');
        ini_set('log_errors', '1');
        error_reporting(E_ALL);

        if (PHP_SAPI !== 'cli') {
            Security::applySecurityHeaders();
            if ($startWebSession) {
                Security::startSecureSession();
            }
        }

        self::$initialized = true;
    }

    public static function database(): mysqli
    {
        self::init(false);

        /** @var array{host:string,port:int,name:string,user:string,pass:string,charset?:string} $config */
        $config = require self::appRoot() . '/config/database.php';
        return Database::connect($config);
    }
}
