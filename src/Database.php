<?php
declare(strict_types=1);

namespace FoodHub;

use mysqli;
use mysqli_sql_exception;
use RuntimeException;

/**
 * Strict mysqli connection factory with UTF-8 enforcement and safe error logging.
 */
final class Database
{
    /**
     * @param array{host:string,port:int,name:string,user:string,pass:string,charset?:string} $config
     */
    public static function connect(array $config): mysqli
    {
        mysqli_report(MYSQLI_REPORT_ERROR | MYSQLI_REPORT_STRICT);

        try {
            $conn = new mysqli(
                $config['host'],
                $config['user'],
                $config['pass'],
                $config['name'],
                $config['port']
            );
            $conn->set_charset($config['charset'] ?? 'utf8mb4');

            return $conn;
        } catch (mysqli_sql_exception $e) {
            error_log('[FoodHub DB Error] Connection failed: ' . $e->getMessage());
            throw new RuntimeException('Database service is currently unavailable.', 0, $e);
        }
    }
}
