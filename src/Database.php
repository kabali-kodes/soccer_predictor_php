<?php

final class Database
{
    private static ?PDO $instance = null;

    public static function connection(): PDO
    {
        if (self::$instance === null) {
            $config = require __DIR__ . '/../config.php';
            $host = $config['host'] ?? '127.0.0.1';
            $port = $config['port'] ?? '3306';
            $name = $config['name'] ?? 'soccer_predictor';
            $user = $config['user'] ?? 'root';
            $pass = $config['pass'] ?? '';
            $socket = $config['socket'] ?? null;

            $options = [
                PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
                PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
                PDO::ATTR_EMULATE_PREPARES => false,
            ];

            $dsns = [];
            if ($host !== 'localhost' && !empty($host)) {
                $dsns[] = sprintf('mysql:host=%s;port=%s;dbname=%s;charset=utf8mb4', $host, $port, $name);
            }
            if (!empty($socket)) {
                $dsns[] = sprintf('mysql:unix_socket=%s;dbname=%s;charset=utf8mb4', $socket, $name);
            }
            $dsns[] = sprintf('mysql:host=127.0.0.1;port=%s;dbname=%s;charset=utf8mb4', $port, $name);
            if (file_exists('/Applications/XAMPP/xamppfiles/var/mysql/mysql.sock')) {
                $dsns[] = sprintf('mysql:unix_socket=/Applications/XAMPP/xamppfiles/var/mysql/mysql.sock;dbname=%s;charset=utf8mb4', $name);
            }

            $lastException = null;
            foreach (array_unique($dsns) as $dsn) {
                try {
                    self::$instance = new PDO($dsn, $user, $pass, $options);
                    break;
                } catch (PDOException $e) {
                    $lastException = $e;
                }
            }

            if (self::$instance === null) {
                throw $lastException ?? new PDOException("Could not connect to database.");
            }
        }
        return self::$instance;
    }
}

