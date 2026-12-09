<?php
/**
 * LaundryCrafty - Koneksi Database (PDO)
 * File ini dimuat otomatis oleh config/app.php
 */

defined('APP_INIT') or exit('Akses langsung tidak diizinkan.');

const DB_HOST    = '127.0.0.1';
const DB_PORT    = '3306';
const DB_USER    = 'root';
const DB_PASS    = '';
const DB_NAME    = 'db_laundrycrafty';
const DB_CHARSET = 'utf8mb4';

/**
 * Mengembalikan instance PDO tunggal (singleton sederhana).
 */
function db(): PDO
{
    static $pdo = null;

    if ($pdo instanceof PDO) {
        return $pdo;
    }

    $dsn = 'mysql:host=' . DB_HOST . ';port=' . DB_PORT . ';dbname=' . DB_NAME . ';charset=' . DB_CHARSET;

    try {
        $pdo = new PDO($dsn, DB_USER, DB_PASS, [
            PDO::ATTR_ERRMODE            => PDO::ERRMODE_EXCEPTION,
            PDO::ATTR_DEFAULT_FETCH_MODE => PDO::FETCH_ASSOC,
            PDO::ATTR_EMULATE_PREPARES   => false,
        ]);
    } catch (PDOException $ex) {
        http_response_code(500);
        $detail = (defined('APP_DEBUG') && APP_DEBUG)
            ? '<pre style="white-space:pre-wrap;color:#b02a37;">' . htmlspecialchars($ex->getMessage(), ENT_QUOTES, 'UTF-8') . '</pre>'
            : '';
        exit('<!DOCTYPE html><html lang="id"><head><meta charset="utf-8"><title>Koneksi Database Gagal</title></head>'
            . '<body style="font-family:Segoe UI,Arial,sans-serif;max-width:640px;margin:60px auto;padding:0 16px;">'
            . '<h2>Koneksi database gagal</h2>'
            . '<p>Pastikan <b>MySQL</b> di XAMPP Control Panel sudah <b>Start</b> dan file <code>database.sql</code> '
            . 'sudah di-import (database <code>' . DB_NAME . '</code>).</p>'
            . $detail
            . '</body></html>');
    }

    return $pdo;
}

/**
 * Menjalankan prepared statement dengan binding bertipe.
 * Mendukung parameter posisi (?) maupun bernama (:nama).
 */
function db_query(string $sql, array $params = []): PDOStatement
{
    $stmt = db()->prepare($sql);

    foreach ($params as $key => $value) {
        $param = is_int($key) ? $key + 1 : (str_starts_with((string) $key, ':') ? $key : ':' . $key);

        if (is_int($value)) {
            $type = PDO::PARAM_INT;
        } elseif (is_bool($value)) {
            $type = PDO::PARAM_BOOL;
        } elseif ($value === null) {
            $type = PDO::PARAM_NULL;
        } else {
            $type = PDO::PARAM_STR;
            $value = (string) $value;
        }

        $stmt->bindValue($param, $value, $type);
    }

    $stmt->execute();

    return $stmt;
}

/** Ambil semua baris. */
function db_all(string $sql, array $params = []): array
{
    return db_query($sql, $params)->fetchAll();
}

/** Ambil satu baris (atau null jika tidak ada). */
function db_one(string $sql, array $params = []): ?array
{
    $row = db_query($sql, $params)->fetch();

    return $row === false ? null : $row;
}

/** Ambil satu nilai kolom pertama. */
function db_value(string $sql, array $params = [])
{
    $value = db_query($sql, $params)->fetchColumn();

    return $value === false ? null : $value;
}

/** Jalankan INSERT/UPDATE/DELETE dan kembalikan jumlah baris terpengaruh. */
function db_execute(string $sql, array $params = []): int
{
    return db_query($sql, $params)->rowCount();
}
