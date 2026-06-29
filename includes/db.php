<?php
require_once __DIR__ . '/config.php';

try {
    $dsn = "mysql:host=" . DB_HOST . ";dbname=" . DB_NAME . ";charset=utf8mb4";
    $options = [
        PDO::ATTR_ERRMODE            => PDO::ERRMODE_EXCEPTION,
        PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
        PDO::ATTR_EMULATE_PREPARES   => false,
    ];
    $pdo = new PDO($dsn, DB_USER, DB_PASS, $options);
    
    // Auto-heal databases on connection
    if (function_exists('ensure_system_schema')) {
        ensure_system_schema($pdo);
    }
    if (function_exists('ensure_finance_schema')) {
        ensure_finance_schema($pdo);
    }
} catch (\PDOException $e) {
    error_log('Database Connection Failed: ' . $e->getMessage());
    if (defined('APP_ENV') && APP_ENV === 'development') {
        die('Database Connection Failed: ' . $e->getMessage());
    }
    die('Database Connection Failed: Please verify DB_HOST, DB_NAME, DB_USER, and DB_PASS for this environment.');
}
?>