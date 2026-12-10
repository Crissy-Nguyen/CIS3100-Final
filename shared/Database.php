<?php
class Database
{
    private static ?PDO $connection = null;

    // Prevent creating multiple Database instances
    private function __construct()
    {
    }

    public static function getConnection(): PDO
    {
        // Reuse an existing connection
        if (self::$connection !== null) {
            return self::$connection;
        }

        // Read database configuration from environment variables
        $host = getenv('DB_HOST');
        $port = getenv('DB_PORT') ?: '5432';
        $dbname = getenv('DB_NAME');
        $username = getenv('DB_USER');
        $password = getenv('DB_PASS');

        // Fail if required configuration is missing
        if (!$host || !$dbname || !$username || $password === false) {
            throw new RuntimeException(
                'Missing required database environment variables.'
            );
        }

        // Support TCP connections and Cloud SQL Unix sockets
        if (str_starts_with($host, '/')) {
            $dsn = "pgsql:host={$host};dbname={$dbname}";
        } else {
            $dsn = "pgsql:host={$host};port={$port};dbname={$dbname}";
        }

        try {
            self::$connection = new PDO(
                $dsn,
                $username,
                $password,
                [
                    PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
                    PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
                    PDO::ATTR_EMULATE_PREPARES => false
                ]
            );

            return self::$connection;

        } catch (PDOException $e) {
            error_log('Database connection failed: ' . $e->getMessage());

            throw new RuntimeException(
                'Unable to connect to the database.',
                0,
                $e
            );
        }
    }
}
