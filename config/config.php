<?php

declare(strict_types=1);

/**
 * Application configuration.
 * Every value can be overridden with an environment variable (used by PHPUnit
 * to point the tests at a separate database).
 */
$env = static fn (string $key, string $default): string => getenv($key) !== false ? (string) getenv($key) : $default;

return [
    'db' => [
        'host' => $env('SANAD_DB_HOST', 'localhost'),
        'port' => $env('SANAD_DB_PORT', '3306'),
        'name' => $env('SANAD_DB_NAME', 'sanad_hospital'),
        'user' => $env('SANAD_DB_USER', 'root'),
        'pass' => $env('SANAD_DB_PASS', ''), // XAMPP default: empty root password
        'charset' => 'utf8mb4',
    ],
];
