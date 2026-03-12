<?php
/**
 * PowerNoshBillCheck.com - Database Connection (PDO Singleton)
 */

if (!defined('POWERNOSH')) die('Direct access not permitted.');

class DB {
    private static ?PDO $instance = null;

    public static function get(): PDO {
        if (self::$instance === null) {
            $dsn = sprintf(
                'mysql:host=%s;port=%s;dbname=%s;charset=%s',
                DB_HOST, DB_PORT, DB_NAME, DB_CHARSET
            );
            $options = [
                PDO::ATTR_ERRMODE            => PDO::ERRMODE_EXCEPTION,
                PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
                PDO::ATTR_EMULATE_PREPARES   => false,
                PDO::MYSQL_ATTR_INIT_COMMAND => "SET NAMES utf8mb4 COLLATE utf8mb4_unicode_ci",
            ];
            self::$instance = new PDO($dsn, DB_USER, DB_PASS, $options);
        }
        return self::$instance;
    }

    /** Execute a query and return the statement */
    public static function query(string $sql, array $params = []): PDOStatement {
        $stmt = self::get()->prepare($sql);
        $stmt->execute($params);
        return $stmt;
    }

    /** Fetch all rows */
    public static function fetchAll(string $sql, array $params = []): array {
        return self::query($sql, $params)->fetchAll();
    }

    /** Fetch a single row */
    public static function fetch(string $sql, array $params = []): ?array {
        $row = self::query($sql, $params)->fetch();
        return $row ?: null;
    }

    /** Fetch a single column value */
    public static function fetchColumn(string $sql, array $params = []): mixed {
        $val = self::query($sql, $params)->fetchColumn();
        return $val !== false ? $val : null;
    }

    /** Insert a row and return last insert ID */
    public static function insert(string $table, array $data): int {
        $cols = implode(', ', array_map(fn($k) => "`$k`", array_keys($data)));
        $placeholders = implode(', ', array_fill(0, count($data), '?'));
        self::query("INSERT INTO `$table` ($cols) VALUES ($placeholders)", array_values($data));
        return (int) self::get()->lastInsertId();
    }

    /** Update rows matching $where */
    public static function update(string $table, array $data, array $where): int {
        $setParts   = implode(', ', array_map(fn($k) => "`$k` = ?", array_keys($data)));
        $whereParts = implode(' AND ', array_map(fn($k) => "`$k` = ?", array_keys($where)));
        $stmt = self::query(
            "UPDATE `$table` SET $setParts WHERE $whereParts",
            [...array_values($data), ...array_values($where)]
        );
        return $stmt->rowCount();
    }

    public static function beginTransaction(): void { self::get()->beginTransaction(); }
    public static function commit(): void           { self::get()->commit(); }
    public static function rollback(): void         { self::get()->rollBack(); }
}

/** Retrieve a system setting from DB (cached in memory) */
function setting(string $key, string $default = ''): string {
    static $cache = [];
    if (!isset($cache[$key])) {
        try {
            $val = DB::fetchColumn("SELECT setting_value FROM system_settings WHERE setting_key = ?", [$key]);
            $cache[$key] = $val ?? $default;
        } catch (Throwable) {
            $cache[$key] = $default;
        }
    }
    return $cache[$key];
}
