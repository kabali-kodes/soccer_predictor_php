<?php
/**
 * Database configuration. Override with environment variables in production
 * (DB_HOST, DB_NAME, DB_USER, DB_PASS) rather than editing this file.
 */
return [
    'host' => getenv('DB_HOST') ?: '127.0.0.1',
    'port' => getenv('DB_PORT') ?: '3306',
    'name' => getenv('DB_NAME') ?: 'soccer_predictor',
    'user' => getenv('DB_USER') ?: 'root',
    'pass' => getenv('DB_PASS') !== false ? getenv('DB_PASS') : '',
    'socket' => getenv('DB_SOCKET') ?: (file_exists('/Applications/XAMPP/xamppfiles/var/mysql/mysql.sock') ? '/Applications/XAMPP/xamppfiles/var/mysql/mysql.sock' : null),
];

