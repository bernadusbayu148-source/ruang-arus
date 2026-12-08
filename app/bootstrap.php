<?php
declare(strict_types=1);

$projectRoot = dirname(__DIR__);
$configPath = $projectRoot . '/config/config.php';
if (!is_file($configPath)) {
    http_response_code(500);
    exit('Konfigurasi belum tersedia. Salin config/config.example.php menjadi config/config.php, lalu isi kredensial database.');
}
$config = require $configPath;
date_default_timezone_set($config['app']['timezone'] ?? 'Asia/Jakarta');

$secureCookie = (!empty($_SERVER['HTTPS']) && $_SERVER['HTTPS'] !== 'off');
session_name($config['app']['session_name'] ?? 'ruangarus_session');
session_set_cookie_params([
    'lifetime' => 0,
    'path' => '/',
    'secure' => $secureCookie,
    'httponly' => true,
    'samesite' => 'Lax',
]);
if (session_status() !== PHP_SESSION_ACTIVE) {
    session_start();
}

require_once __DIR__ . '/functions.php';

$db = $config['database'];
$dsn = sprintf('mysql:host=%s;dbname=%s;charset=%s', $db['host'], $db['name'], $db['charset'] ?? 'utf8mb4');
try {
    $pdo = new PDO($dsn, $db['username'], $db['password'], [
        PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION,
        PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
        PDO::ATTR_EMULATE_PREPARES => false,
    ]);
} catch (PDOException $exception) {
    http_response_code(500);
    error_log('RuangArus database connection failed: ' . $exception->getMessage());
    exit('Database belum dapat dihubungkan. Periksa konfigurasi database dan pastikan schema.sql sudah diimpor.');
}
