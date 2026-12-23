<?php
declare(strict_types=1);

use FoodHub\Env;

return [
    'host' => Env::get('DB_HOST', '127.0.0.1') ?? '127.0.0.1',
    'port' => (int) (Env::get('DB_PORT', '3306') ?? '3306'),
    'name' => Env::get('DB_NAME', 'foodhub') ?? 'foodhub',
    'user' => Env::get('DB_USER', 'foodhub_app') ?? 'foodhub_app',
    'pass' => Env::get('DB_PASS', '') ?? '',
    'charset' => 'utf8mb4',
];
