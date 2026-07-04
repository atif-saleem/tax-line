<?php

declare(strict_types=1);

final class Database
{
    private const DB_HOST = '127.0.0.1';
    private const DB_NAME = 'tax_line';
    private const DB_USER = 'root';
    private const DB_PASS = '';
    private const DB_CHARSET = 'utf8mb4';

    private static ?PDO $connection = null;

    private function __construct()
    {
    }

    private function __clone()
    {
    }

    public static function getConnection(): PDO
    {
        if (self::$connection instanceof PDO) {
            return self::$connection;
        }

        $dsn = sprintf(
            'mysql:host=%s;dbname=%s;charset=%s',
            self::DB_HOST,
            self::DB_NAME,
            self::DB_CHARSET
        );

        $options = [
            PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
            PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
            PDO::ATTR_EMULATE_PREPARES => false,
            PDO::ATTR_PERSISTENT => false,
        ];

        try {
            self::$connection = new PDO($dsn, self::DB_USER, self::DB_PASS, $options);
            return self::$connection;
        } catch (PDOException $exception) {
            error_log('Tax Line database connection failed: ' . $exception->getMessage());
            throw new RuntimeException('Database connection failed. Please contact the system administrator.');
        }
    }
}
