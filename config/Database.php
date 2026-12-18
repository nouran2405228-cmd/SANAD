<?php

declare(strict_types=1);

namespace Sanad\Config;

use PDO;
use RuntimeException;

/**
 * DESIGN PATTERN #1 - SINGLETON
 *
 * Guarantees that the whole application shares exactly one PDO connection to
 * the `sanad_hospital` database. The constructor is private, cloning and
 * unserialising are blocked, and callers obtain the instance through
 * Database::getInstance().
 */
final class Database
{
    private static ?Database $instance = null;

    private PDO $connection;

    private function __construct()
    {
        /** @var array{db: array<string, string>} $config */
        $config = require __DIR__ . '/config.php';
        $db = $config['db'];

        $dsn = sprintf(
            'mysql:host=%s;port=%s;dbname=%s;charset=%s',
            $db['host'],
            $db['port'],
            $db['name'],
            $db['charset']
        );

        $this->connection = new PDO($dsn, $db['user'], $db['pass'], [
            PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
            PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
            PDO::ATTR_EMULATE_PREPARES => false, // real prepared statements
        ]);
    }

    private function __clone()
    {
    }

    public function __wakeup(): void
    {
        throw new RuntimeException('A singleton cannot be unserialised.');
    }

    /** Returns the single shared Database instance, creating it on first use. */
    public static function getInstance(): self
    {
        if (self::$instance === null) {
            self::$instance = new self();
        }

        return self::$instance;
    }

    public function getConnection(): PDO
    {
        return $this->connection;
    }
}
