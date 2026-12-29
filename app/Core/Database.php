<?php

namespace App\Core;

use PDO;
use PDOException;
use RuntimeException;

class Database
{
    private static ?PDO $instance = null;

    /**
     * Get the PDO instance (Singleton).
     */
    public static function getConnection(): PDO
    {
        if (self::$instance === null) {
            $config = Config::get('database');

            $dsn = sprintf(
                'mysql:host=%s;port=%s;dbname=%s;charset=%s',
                $config['host'],
                $config['port'],
                $config['database'],
                $config['charset']
            );

            try {
                self::$instance = new PDO(
                    $dsn,
                    $config['username'],
                    $config['password'],
                    $config['options']
                );

                // Ensure MySQL session sql_mode does not crash on ONLY_FULL_GROUP_BY in shared hosting (e.g. cPanel)
                try {
                    self::$instance->exec("SET SESSION sql_mode = (SELECT REPLACE(REPLACE(@@sql_mode, 'ONLY_FULL_GROUP_BY,', ''), 'ONLY_FULL_GROUP_BY', ''))");
                } catch (\Throwable $e) {}

                // Synchronize MySQL session time zone with application timezone (Asia/Karachi / UTC+05:00)
                try {
                    $appTz = Config::get('app.timezone', 'Asia/Karachi');
                    $tzObj = new \DateTimeZone($appTz);
                    $offsetSec = (new \DateTime('now', $tzObj))->getOffset();
                    $offsetSign = $offsetSec >= 0 ? '+' : '-';
                    $offsetHrs = intdiv(abs($offsetSec), 3600);
                    $offsetMins = abs(intdiv($offsetSec % 3600, 60));
                    $tzOffsetStr = sprintf('%s%02d:%02d', $offsetSign, $offsetHrs, $offsetMins);
                    self::$instance->exec("SET time_zone = '{$tzOffsetStr}'");
                } catch (\Throwable $e) {}
            } catch (PDOException $e) {
                // Log and throw without leaking database credentials
                error_log('[GradTrack DB Error] Connection failed: ' . $e->getMessage());
                throw new RuntimeException('Database connection failed: ' . $e->getMessage());
            }
        }

        return self::$instance;
    }

    /**
     * Connect without specifying dbname (used for migration setup and database creation).
     */
    public static function getAdminConnection(): PDO
    {
        $config = Config::get('database');

        $dsn = sprintf(
            'mysql:host=%s;port=%s;charset=%s',
            $config['host'],
            $config['port'],
            $config['charset']
        );

        try {
            return new PDO(
                $dsn,
                $config['username'],
                $config['password'],
                $config['options']
            );
        } catch (PDOException $e) {
            error_log('[GradTrack DB Error] Admin connection failed: ' . $e->getMessage());
            throw new RuntimeException('Admin database connection failed: ' . $e->getMessage());
        }
    }

    /**
     * Execute a statement with parameter bindings.
     */
    public static function execute(string $sql, array $params = []): bool
    {
        $stmt = self::getConnection()->prepare($sql);
        return $stmt->execute($params);
    }

    /**
     * Execute a statement with parameter bindings and return number of affected rows.
     */
    public static function executeUpdate(string $sql, array $params = []): int
    {
        $stmt = self::getConnection()->prepare($sql);
        $stmt->execute($params);
        return $stmt->rowCount();
    }

    /**
     * Fetch a single row as an associative array.
     */
    public static function fetchOne(string $sql, array $params = []): ?array
    {
        $stmt = self::getConnection()->prepare($sql);
        $stmt->execute($params);
        $result = $stmt->fetch();
        return $result ?: null;
    }

    /**
     * Fetch all matching rows as an array of associative arrays.
     */
    public static function fetchAll(string $sql, array $params = []): array
    {
        $stmt = self::getConnection()->prepare($sql);
        $stmt->execute($params);
        return $stmt->fetchAll();
    }

    /**
     * Fetch a single scalar value.
     */
    public static function fetchColumn(string $sql, array $params = []): mixed
    {
        $stmt = self::getConnection()->prepare($sql);
        $stmt->execute($params);
        return $stmt->fetchColumn();
    }

    /**
     * Get last inserted row ID.
     */
    public static function lastInsertId(): string
    {
        return self::getConnection()->lastInsertId();
    }

    /**
     * Safely quote a string for use in a query.
     */
    public static function quote(string $string, int $type = \PDO::PARAM_STR): string
    {
        return self::getConnection()->quote($string, $type);
    }

    private static int $transactionDepth = 0;

    /**
     * Begin transaction.
     */
    public static function beginTransaction(): bool
    {
        if (self::$transactionDepth === 0) {
            self::getConnection()->beginTransaction();
        }
        self::$transactionDepth++;
        return true;
    }

    /**
     * Commit transaction.
     */
    public static function commit(): bool
    {
        if (self::$transactionDepth > 0) {
            self::$transactionDepth--;
            if (self::$transactionDepth === 0) {
                return self::getConnection()->commit();
            }
            return true;
        }
        return false;
    }

    /**
     * Rollback transaction.
     */
    public static function rollBack(): bool
    {
        if (self::$transactionDepth > 0) {
            self::$transactionDepth = 0;
            if (self::getConnection()->inTransaction()) {
                return self::getConnection()->rollBack();
            }
        }
        return false;
    }

    /**
     * Execute a callback inside an atomic database transaction.
     */
    public static function transaction(callable $callback): mixed
    {
        self::beginTransaction();
        try {
            $result = $callback(self::getConnection());
            self::commit();
            return $result;
        } catch (\Throwable $e) {
            self::rollBack();
            throw $e;
        }
    }
}
