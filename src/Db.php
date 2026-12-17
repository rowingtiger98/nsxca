<?php
declare(strict_types=1);

namespace NSXCA;

use PDO;

/** Shared PDO connection to the site's own database (config 'db'). */
final class Db
{
    private static ?PDO $pdo = null;

    public static function configured(): bool
    {
        $c = config('db', []);
        return ($c['dsn'] ?? '') !== '' || ($c['user'] ?? '') !== '';
    }

    public static function pdo(): PDO
    {
        if (self::$pdo) {
            return self::$pdo;
        }
        if (!self::configured()) {
            throw new DbUnavailable('Database is not configured (config db.user / db.pass).');
        }
        $c = config('db');
        $dsn = $c['dsn'] ?: sprintf('mysql:host=%s;dbname=%s;charset=utf8mb4', $c['host'] ?? 'localhost', $c['name']);
        try {
            return self::$pdo = new PDO($dsn, $c['user'] ?: null, $c['pass'] ?: null, [
                PDO::ATTR_ERRMODE            => PDO::ERRMODE_EXCEPTION,
                PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
                PDO::ATTR_EMULATE_PREPARES   => false,
            ]);
        } catch (\PDOException $ex) {
            // Connection errors can include the DSN/user: log, don't show.
            throw new DbUnavailable('Database connection failed: ' . $ex->getMessage(), 0, $ex);
        }
    }
}
