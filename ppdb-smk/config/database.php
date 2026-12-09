<?php
/**
 * Koneksi database menggunakan PDO.
 * Variabel $pdo tersedia global untuk seluruh halaman.
 */
declare(strict_types=1);

$dbHost    = '127.0.0.1';
$dbPort    = '3306';
$dbName    = 'db_ppdb_smk';
$dbUser    = 'root';
$dbPass    = '';
$dbCharset = 'utf8mb4';

$dsn = "mysql:host={$dbHost};port={$dbPort};dbname={$dbName};charset={$dbCharset}";

try {
    $pdo = new PDO($dsn, $dbUser, $dbPass, [
        PDO::ATTR_ERRMODE            => PDO::ERRMODE_EXCEPTION,
        PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
        PDO::ATTR_EMULATE_PREPARES   => false,
    ]);
    $pdo->exec("SET time_zone = '+07:00'");
} catch (PDOException $e) {
    http_response_code(500);
    echo '<!DOCTYPE html><html lang="id"><head><meta charset="utf-8"><title>Koneksi Database Gagal</title>'
        . '<style>body{font-family:system-ui,sans-serif;background:#f4f6fb;padding:40px;color:#1f2937}'
        . '.box{max-width:640px;margin:auto;background:#fff;border-radius:12px;padding:28px;border-left:6px solid #dc3545;box-shadow:0 10px 30px rgba(0,0,0,.06)}'
        . 'code{background:#f1f5f9;padding:2px 6px;border-radius:4px}</style></head><body><div class="box">'
        . '<h2>Koneksi database gagal</h2>'
        . '<p>Pastikan <strong>MySQL</strong> di XAMPP Control Panel sudah berjalan dan file <code>database.sql</code> sudah di-import ke database <code>' . htmlspecialchars($dbName) . '</code>.</p>'
        . '<p><small>Detail: ' . htmlspecialchars($e->getMessage(), ENT_QUOTES, 'UTF-8') . '</small></p>'
        . '</div></body></html>';
    exit;
}
