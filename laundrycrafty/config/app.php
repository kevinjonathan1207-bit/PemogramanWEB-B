<?php
/**
 * LaundryCrafty - Konfigurasi & Helper Aplikasi
 * Wajib di-require di awal setiap halaman:
 *   require_once __DIR__ . '/../config/app.php';
 */

if (!defined('APP_INIT')) {
    define('APP_INIT', true);
}

/* ---------------------------------------------------------------------
 | Konstanta aplikasi (silakan sesuaikan identitas usaha di sini)
 * ------------------------------------------------------------------- */
const APP_NAME             = 'LaundryCrafty';
const APP_TAGLINE          = 'Sistem Manajemen Usaha Laundry';
const APP_ADDRESS          = 'Jl. Contoh No. 1, Kota Anda';
const APP_PHONE            = '0812-0000-0000';
const APP_DEBUG            = true;   // ubah ke false jika dipakai di server publik
const LOGIN_MAX_ATTEMPTS   = 5;      // maksimal percobaan login gagal
const LOGIN_LOCK_SECONDS   = 300;    // lama penguncian (detik) = 5 menit
const SESSION_IDLE_SECONDS = 7200;   // sesi berakhir setelah 2 jam tidak aktif
const PER_PAGE             = 10;     // jumlah baris per halaman tabel
const STATUS_LIST          = ['Proses', 'Selesai', 'Sudah Diambil'];
const ROLE_LIST            = ['admin', 'kasir'];

date_default_timezone_set('Asia/Jakarta');
mb_internal_encoding('UTF-8');

ini_set('display_errors', APP_DEBUG ? '1' : '0');
error_reporting(E_ALL);

/* ---------------------------------------------------------------------
 | Header keamanan dasar
 * ------------------------------------------------------------------- */
if (!headers_sent()) {
    header('X-Frame-Options: SAMEORIGIN');
    header('X-Content-Type-Options: nosniff');
    header('Referrer-Policy: same-origin');
}

/* ---------------------------------------------------------------------
 | Deteksi Base URL otomatis
 * ------------------------------------------------------------------- */
function is_https(): bool
{
    if (!empty($_SERVER['HTTPS']) && strtolower((string) $_SERVER['HTTPS']) !== 'off') {
        return true;
    }

    return isset($_SERVER['SERVER_PORT']) && (int) $_SERVER['SERVER_PORT'] === 443;
}

function normalize_path(string $path): string
{
    return rtrim(str_replace('\\', '/', $path), '/');
}

function detect_base_path(): string
{
    $appDir = normalize_path((string) realpath(__DIR__ . '/..'));

    // Cara 1: bandingkan lokasi file skrip dengan SCRIPT_NAME (mendukung alias)
    $scriptFile = isset($_SERVER['SCRIPT_FILENAME']) ? realpath((string) $_SERVER['SCRIPT_FILENAME']) : false;
    $scriptName = isset($_SERVER['SCRIPT_NAME']) ? str_replace('\\', '/', (string) $_SERVER['SCRIPT_NAME']) : '';

    if ($scriptFile !== false && $scriptName !== '') {
        $scriptFile = normalize_path($scriptFile);
        if (stripos($scriptFile, $appDir) === 0) {
            $relative = substr($scriptFile, strlen($appDir)); // contoh: /pelanggan/index.php
            if ($relative !== '' && strcasecmp(substr($scriptName, -strlen($relative)), $relative) === 0) {
                return rtrim(substr($scriptName, 0, -strlen($relative)), '/');
            }
        }
    }

    // Cara 2: bandingkan dengan DOCUMENT_ROOT
    $docRoot = isset($_SERVER['DOCUMENT_ROOT']) ? realpath((string) $_SERVER['DOCUMENT_ROOT']) : false;
    if ($docRoot !== false) {
        $docRoot = normalize_path($docRoot);
        if ($docRoot !== '' && stripos($appDir, $docRoot) === 0) {
            return rtrim(substr($appDir, strlen($docRoot)), '/');
        }
    }

    return '';
}

function detect_base_url(): string
{
    if (PHP_SAPI === 'cli' || empty($_SERVER['HTTP_HOST'])) {
        return detect_base_path();
    }

    $scheme = is_https() ? 'https' : 'http';
    $host   = preg_replace('/[^A-Za-z0-9.\-:\[\]]/', '', (string) $_SERVER['HTTP_HOST']);

    return $scheme . '://' . $host . detect_base_path();
}

define('BASE_PATH', detect_base_path());
define('BASE_URL', detect_base_url());

/** URL absolut ke path di dalam aplikasi. */
function url(string $path = ''): string
{
    return BASE_URL . '/' . ltrim($path, '/');
}

/** URL ke file di folder assets/ (dengan cache-busting berdasarkan waktu ubah). */
function asset(string $path): string
{
    $file    = __DIR__ . '/../assets/' . ltrim($path, '/');
    $version = is_file($file) ? (string) filemtime($file) : '1';

    return url('assets/' . ltrim($path, '/')) . '?v=' . $version;
}

/** Redirect lalu hentikan eksekusi. Path relatif terhadap root aplikasi. */
function redirect(string $path = ''): void
{
    if (preg_match('#^https?://#i', $path)) {
        $location = $path;
    } elseif (str_starts_with($path, '/')) {
        $location = $path;
    } else {
        $location = url($path);
    }

    header('Location: ' . $location);
    exit;
}

/* ---------------------------------------------------------------------
 | Session
 * ------------------------------------------------------------------- */
if (session_status() === PHP_SESSION_NONE) {
    ini_set('session.use_strict_mode', '1');
    ini_set('session.use_only_cookies', '1');
    session_name('LAUNDRYCRAFTY_SESSID');
    session_set_cookie_params([
        'lifetime' => 0,
        'path'     => (BASE_PATH === '' ? '/' : BASE_PATH . '/'),
        'secure'   => is_https(),
        'httponly' => true,
        'samesite' => 'Lax',
    ]);
    session_start();
}

/* ---------------------------------------------------------------------
 | Flash message
 * ------------------------------------------------------------------- */
function set_flash(string $type, string $message, ?string $linkUrl = null, ?string $linkLabel = null): void
{
    $allowed = ['success', 'danger', 'warning', 'info'];
    $_SESSION['flash'][] = [
        'type'       => in_array($type, $allowed, true) ? $type : 'info',
        'message'    => $message,
        'link_url'   => $linkUrl,
        'link_label' => $linkLabel,
    ];
}

function get_flashes(): array
{
    $flashes = $_SESSION['flash'] ?? [];
    unset($_SESSION['flash']);

    return $flashes;
}

function render_flashes(): string
{
    $icons = [
        'success' => 'bi-check-circle-fill',
        'danger'  => 'bi-x-octagon-fill',
        'warning' => 'bi-exclamation-triangle-fill',
        'info'    => 'bi-info-circle-fill',
    ];

    $html = '';
    foreach (get_flashes() as $flash) {
        $html .= '<div class="alert alert-' . e($flash['type']) . ' alert-dismissible fade show d-flex align-items-center gap-2 shadow-sm" role="alert">'
            . '<i class="bi ' . e($icons[$flash['type']] ?? 'bi-info-circle-fill') . '"></i>'
            . '<div class="flex-grow-1">' . e($flash['message']);

        if (!empty($flash['link_url'])) {
            $html .= ' <a class="alert-link" href="' . e($flash['link_url']) . '" target="_blank" rel="noopener">'
                . e($flash['link_label'] ?? 'Buka') . '</a>';
        }

        $html .= '</div><button type="button" class="btn-close" data-bs-dismiss="alert" aria-label="Tutup"></button></div>';
    }

    return $html;
}

/* ---------------------------------------------------------------------
 | CSRF
 * ------------------------------------------------------------------- */
function csrf_token(): string
{
    if (empty($_SESSION['csrf_token']) || !is_string($_SESSION['csrf_token'])) {
        $_SESSION['csrf_token'] = bin2hex(random_bytes(32));
    }

    return $_SESSION['csrf_token'];
}

function csrf_field(): string
{
    return '<input type="hidden" name="csrf_token" value="' . e(csrf_token()) . '">';
}

function verify_csrf(): bool
{
    $sent = $_POST['csrf_token'] ?? '';

    return is_string($sent) && $sent !== '' && hash_equals(csrf_token(), $sent);
}

/** Hentikan request POST jika token CSRF tidak valid. */
function require_csrf(string $redirectTo = 'dashboard.php'): void
{
    if (!verify_csrf()) {
        set_flash('danger', 'Token keamanan (CSRF) tidak valid atau kedaluwarsa. Silakan ulangi aksi Anda.');
        redirect($redirectTo);
    }
}

/* ---------------------------------------------------------------------
 | Helper umum
 * ------------------------------------------------------------------- */
/** Escape output HTML untuk mencegah XSS. */
function e($value): string
{
    return htmlspecialchars((string) ($value ?? ''), ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
}

/** Format angka menjadi Rupiah, contoh: Rp 28.000 */
function rupiah($amount, bool $withPrefix = true): string
{
    $amount   = (float) $amount;
    $decimals = (abs($amount - round($amount)) > 0.001) ? 2 : 0;
    $text     = number_format($amount, $decimals, ',', '.');

    return $withPrefix ? 'Rp ' . $text : $text;
}

/** Format berat, contoh: 3,50 kg */
function format_berat($berat): string
{
    return number_format((float) $berat, 2, ',', '.') . ' kg';
}

/** Format tanggal Indonesia, contoh: 09 Des 2026 / 09 Desember 2026 */
function tgl_indo(?string $date, bool $longMonth = false): string
{
    if (empty($date)) {
        return '-';
    }

    $timestamp = strtotime($date);
    if ($timestamp === false) {
        return '-';
    }

    $short = [1 => 'Jan', 'Feb', 'Mar', 'Apr', 'Mei', 'Jun', 'Jul', 'Agu', 'Sep', 'Okt', 'Nov', 'Des'];
    $long  = [1 => 'Januari', 'Februari', 'Maret', 'April', 'Mei', 'Juni', 'Juli', 'Agustus', 'September', 'Oktober', 'November', 'Desember'];
    $month = (int) date('n', $timestamp);

    return date('d', $timestamp) . ' ' . ($longMonth ? $long[$month] : $short[$month]) . ' ' . date('Y', $timestamp);
}

/** Nama hari singkat Indonesia. */
function hari_singkat(string $date): string
{
    $days = ['Min', 'Sen', 'Sel', 'Rab', 'Kam', 'Jum', 'Sab'];

    return $days[(int) date('w', strtotime($date))];
}

/** Kode transaksi, contoh: TRX-20261209-0001 */
function kode_transaksi($id, ?string $tanggalMasuk = null): string
{
    $datePart = $tanggalMasuk ? date('Ymd', strtotime($tanggalMasuk)) : date('Ymd');

    return 'TRX-' . $datePart . '-' . str_pad((string) (int) $id, 4, '0', STR_PAD_LEFT);
}

/** Badge status transaksi. */
function status_badge(string $status): string
{
    $map = [
        'Proses'        => ['text-bg-warning', 'bi-arrow-repeat'],
        'Selesai'       => ['text-bg-info', 'bi-check2-circle'],
        'Sudah Diambil' => ['text-bg-success', 'bi-bag-check'],
    ];
    [$class, $icon] = $map[$status] ?? ['text-bg-secondary', 'bi-question-circle'];

    return '<span class="badge rounded-pill ' . $class . ' status-badge"><i class="bi ' . $icon . ' me-1"></i>' . e($status) . '</span>';
}

function is_post(): bool
{
    return ($_SERVER['REQUEST_METHOD'] ?? 'GET') === 'POST';
}

/** Ambil input POST bertipe string yang sudah di-trim. */
function post(string $key, string $default = ''): string
{
    $value = $_POST[$key] ?? $default;

    return is_string($value) ? trim($value) : $default;
}

/** Ambil input GET bertipe string yang sudah di-trim. */
function query(string $key, string $default = ''): string
{
    $value = $_GET[$key] ?? $default;

    return is_string($value) ? trim($value) : $default;
}

/** Validasi tanggal berformat Y-m-d. */
function valid_date(string $date): bool
{
    $dt = DateTime::createFromFormat('!Y-m-d', $date);

    return $dt !== false && $dt->format('Y-m-d') === $date;
}

/** Validasi angka desimal positif (menerima koma atau titik sebagai pemisah desimal). */
function parse_decimal(string $value): ?float
{
    $value = str_replace(',', '.', trim($value));

    if ($value === '' || !preg_match('/^\d+(\.\d{1,2})?$/', $value)) {
        return null;
    }

    return (float) $value;
}

/** Cegah CSV/Formula injection saat export ke Excel. */
function csv_safe($value): string
{
    $value = (string) $value;
    if ($value !== '' && in_array($value[0], ['=', '+', '-', '@', "\t", "\r"], true)) {
        return "'" . $value;
    }

    return $value;
}

/** Class "is-invalid" jika field memiliki error. */
function invalid_class(array $errors, string $field): string
{
    return isset($errors[$field]) ? ' is-invalid' : '';
}

/** Pesan error field (Bootstrap invalid-feedback). */
function field_error(array $errors, string $field): string
{
    return isset($errors[$field]) ? '<div class="invalid-feedback d-block">' . e($errors[$field]) . '</div>' : '';
}

/* ---------------------------------------------------------------------
 | Validasi data
 * ------------------------------------------------------------------- */
function validate_pelanggan(array $data): array
{
    $errors = [];

    if ($data['nama'] === '') {
        $errors['nama'] = 'Nama pelanggan wajib diisi.';
    } elseif (mb_strlen($data['nama']) < 2 || mb_strlen($data['nama']) > 100) {
        $errors['nama'] = 'Nama pelanggan harus 2–100 karakter.';
    }

    if ($data['alamat'] === '') {
        $errors['alamat'] = 'Alamat wajib diisi.';
    } elseif (mb_strlen($data['alamat']) > 500) {
        $errors['alamat'] = 'Alamat maksimal 500 karakter.';
    }

    if ($data['no_hp'] === '') {
        $errors['no_hp'] = 'Nomor HP wajib diisi.';
    } elseif (!preg_match('/^\+?[0-9]{8,15}$/', $data['no_hp'])) {
        $errors['no_hp'] = 'Nomor HP hanya angka (boleh diawali +), 8–15 digit.';
    }

    return $errors;
}

function validate_layanan(array $data, int $ignoreId = 0): array
{
    $errors = [];

    if ($data['nama_layanan'] === '') {
        $errors['nama_layanan'] = 'Nama layanan wajib diisi.';
    } elseif (mb_strlen($data['nama_layanan']) < 3 || mb_strlen($data['nama_layanan']) > 100) {
        $errors['nama_layanan'] = 'Nama layanan harus 3–100 karakter.';
    } else {
        $exists = (int) db_value(
            'SELECT COUNT(*) FROM layanan WHERE LOWER(nama_layanan) = LOWER(:nama) AND id_layanan <> :id',
            ['nama' => $data['nama_layanan'], 'id' => $ignoreId]
        );
        if ($exists > 0) {
            $errors['nama_layanan'] = 'Nama layanan sudah ada.';
        }
    }

    $harga = parse_decimal($data['harga_per_kg']);
    if ($data['harga_per_kg'] === '') {
        $errors['harga_per_kg'] = 'Harga per kg wajib diisi.';
    } elseif ($harga === null || $harga <= 0) {
        $errors['harga_per_kg'] = 'Harga per kg harus berupa angka lebih dari 0 (maks. 2 desimal).';
    } elseif ($harga > 99999999.99) {
        $errors['harga_per_kg'] = 'Harga per kg terlalu besar.';
    }

    return $errors;
}

/* ---------------------------------------------------------------------
 | Paginasi
 * ------------------------------------------------------------------- */
function paginate(int $totalRows, int $perPage = PER_PAGE): array
{
    $pages  = max(1, (int) ceil($totalRows / $perPage));
    $page   = max(1, min($pages, (int) ($_GET['page'] ?? 1)));
    $offset = ($page - 1) * $perPage;

    return ['page' => $page, 'pages' => $pages, 'offset' => $offset, 'limit' => $perPage, 'total' => $totalRows];
}

function render_pagination(array $pager, array $params = []): string
{
    if ($pager['pages'] <= 1) {
        return '';
    }

    $link = static function (int $page) use ($params): string {
        $params['page'] = $page;

        return '?' . http_build_query($params);
    };

    $html  = '<nav aria-label="Navigasi halaman"><ul class="pagination pagination-sm mb-0 justify-content-end flex-wrap">';
    $prevD = $pager['page'] <= 1 ? ' disabled' : '';
    $html .= '<li class="page-item' . $prevD . '"><a class="page-link" href="' . e($link(max(1, $pager['page'] - 1))) . '">&laquo;</a></li>';

    $start = max(1, $pager['page'] - 2);
    $end   = min($pager['pages'], $pager['page'] + 2);
    for ($i = $start; $i <= $end; $i++) {
        $active = $i === $pager['page'] ? ' active' : '';
        $html  .= '<li class="page-item' . $active . '"><a class="page-link" href="' . e($link($i)) . '">' . $i . '</a></li>';
    }

    $nextD = $pager['page'] >= $pager['pages'] ? ' disabled' : '';
    $html .= '<li class="page-item' . $nextD . '"><a class="page-link" href="' . e($link(min($pager['pages'], $pager['page'] + 1))) . '">&raquo;</a></li>';
    $html .= '</ul></nav>';

    return $html;
}

/* ---------------------------------------------------------------------
 | Autentikasi & Role
 * ------------------------------------------------------------------- */
function current_user(): ?array
{
    return isset($_SESSION['user']) && is_array($_SESSION['user']) ? $_SESSION['user'] : null;
}

function is_logged_in(): bool
{
    return current_user() !== null;
}

function has_role(string ...$roles): bool
{
    $user = current_user();

    return $user !== null && in_array($user['role'], $roles, true);
}

function is_admin(): bool
{
    return has_role('admin');
}

/** Wajib login untuk mengakses halaman. */
function require_login(): void
{
    if (!is_logged_in()) {
        set_flash('warning', 'Silakan login terlebih dahulu.');
        redirect('auth/login.php');
    }
}

/** Wajib login DAN memiliki salah satu role yang disebutkan. */
function require_role(string ...$roles): void
{
    require_login();

    if (!has_role(...$roles)) {
        set_flash('danger', 'Akses ditolak. Halaman tersebut khusus untuk ' . implode('/', $roles) . '.');
        redirect('dashboard.php');
    }
}

/* Pemeriksaan sesi tidak aktif (idle timeout) */
if (is_logged_in()) {
    $lastActivity = (int) ($_SESSION['last_activity'] ?? time());
    if (time() - $lastActivity > SESSION_IDLE_SECONDS) {
        unset($_SESSION['user'], $_SESSION['last_activity'], $_SESSION['csrf_token']);
        session_regenerate_id(true);
        set_flash('warning', 'Sesi Anda berakhir karena tidak aktif. Silakan login kembali.');
    } else {
        $_SESSION['last_activity'] = time();
    }
}

/* Muat koneksi database */
require_once __DIR__ . '/database.php';
