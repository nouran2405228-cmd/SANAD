<?php

declare(strict_types=1);

/**
 * Minimal PSR-4 style autoloader (no Composer needed on XAMPP).
 *   Sanad\Config\      -> config/
 *   Sanad\Models\      -> models/
 *   Sanad\Controllers\ -> controllers/
 */
spl_autoload_register(static function (string $class): void {
    $root = dirname(__DIR__);
    $map = [
        'Sanad\\Config\\' => $root . '/config/',
        'Sanad\\Models\\' => $root . '/models/',
        'Sanad\\Controllers\\' => $root . '/controllers/',
    ];

    foreach ($map as $prefix => $directory) {
        if (str_starts_with($class, $prefix)) {
            $file = $directory . str_replace('\\', '/', substr($class, strlen($prefix))) . '.php';
            if (is_file($file)) {
                require $file;
            }

            return;
        }
    }
});
