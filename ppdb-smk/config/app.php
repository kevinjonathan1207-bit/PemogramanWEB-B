<?php
/**
 * Konfigurasi aplikasi & helper global.
 * File ini di-include pertama kali oleh setiap halaman.
 */
declare(strict_types=1);

// ---------------------------------------------------------------------
// Session & zona waktu
// ---------------------------------------------------------------------
if (session_status() === PHP_SESSION_NONE) {
    session_name('PPDBSMKSESSID');
    session_set_cookie_params([
        'lifetime' => 0,
        'path'     => '/',
        'httponly' => true,
        'samesite' => 'Lax',
    ]);
    session_start();
}

date_default_timezone_set('Asia/Jakarta');

// ---------------------------------------------------------------------
// Konstanta aplikasi
// ---------------------------------------------------------------------
define('APP_NAME', 'PPDB SMK Nusantara');
define('SCHOOL_NAME', 'SMK Nusantara');
define('TAHUN_AJARAN', '2027/2028');
define('ROOT_PATH', dirname(__DIR__));
define('STORAGE_DIR', ROOT_PATH . DIRECTORY_SEPARATOR . 'storage' . DIRECTORY_SEPARATOR . 'berkas');
define('STORAGE_REL', 'storage/berkas');
define('MAX_UPLOAD_SIZE', 2 * 1024 * 1024); // 2 MB

const JENIS_BERKAS = ['Kartu Keluarga', 'Akta Kelahiran', 'Rapor', 'Pas Foto'];

const ALLOWED_UPLOAD = [
    'jpg'  => ['image/jpeg', 'image/pjpeg'],
    'jpeg' => ['image/jpeg', 'image/pjpeg'],
    'png'  => ['image/png', 'image/x-png'],
    'pdf'  => ['application/pdf', 'application/x-pdf'],
];

const STATUS_VERIFIKASI = ['Menunggu', 'Diverifikasi', 'Ditolak'];
const HASIL_SELEKSI     = ['Belum Ditentukan', 'Diterima', 'Ditolak'];

// ---------------------------------------------------------------------
// Base URL otomatis (mis. /ppdb-smk saat dijalankan di localhost)
// ---------------------------------------------------------------------
function detect_base_url(): string
{
    $root = str_replace('\\', '/', (string) realpath(ROOT_PATH));
    $base = '';

    // Cara 1: bandingkan SCRIPT_NAME (URL) dengan SCRIPT_FILENAME (path fisik)
    $scriptName = str_replace('\\', '/', (string) ($_SERVER['SCRIPT_NAME'] ?? ''));
    $scriptFile = str_replace('\\', '/', (string) realpath((string) ($_SERVER['SCRIPT_FILENAME'] ?? '')));

    if ($root !== '' && $scriptFile !== '' && stripos($scriptFile, $root) === 0) {
        $relative = substr($scriptFile, strlen($root)); // contoh: /admin/dashboard.php
        if ($relative !== '' && strlen($scriptName) >= strlen($relative)
            && strcasecmp(substr($scriptName, -strlen($relative)), $relative) === 0) {
            $base = substr($scriptName, 0, -strlen($relative));
        }
    }

    // Cara 2 (cadangan): bandingkan dengan DOCUMENT_ROOT
    if ($base === '') {
        $docRoot = str_replace('\\', '/', (string) realpath((string) ($_SERVER['DOCUMENT_ROOT'] ?? '')));
        if ($docRoot !== '' && stripos($root, $docRoot) === 0) {
            $base = substr($root, strlen($docRoot));
        }
    }

    $base = trim($base, '/');
    return $base === '' ? '' : '/' . $base;
}

define('BASE_URL', detect_base_url());

/** Membuat URL absolut-relatif dari root aplikasi, mis. url('auth/login.php'). */
function url(string $path = ''): string
{
    return BASE_URL . '/' . ltrim($path, '/');
}

/** URL aset statis dengan versi berdasarkan waktu modifikasi file (cache busting). */
function asset(string $path): string
{
    $full = ROOT_PATH . '/' . ltrim($path, '/');
    $ver  = is_file($full) ? (string) filemtime($full) : '1';
    return url($path) . '?v=' . $ver;
}

// ---------------------------------------------------------------------
// Helper umum
// ---------------------------------------------------------------------

/** Escape output HTML untuk mencegah XSS. */
function e(mixed $value): string
{
    return htmlspecialchars((string) ($value ?? ''), ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
}

/** Redirect ke path aplikasi (relatif root) lalu hentikan eksekusi. */
function redirect(string $path): void
{
    if (preg_match('~^https?://~i', $path) || str_starts_with($path, '/')) {
        header('Location: ' . $path);
    } else {
        header('Location: ' . url($path));
    }
    exit;
}

function is_post(): bool
{
    return ($_SERVER['REQUEST_METHOD'] ?? 'GET') === 'POST';
}

/** Ambil nilai string dari $_POST yang sudah di-trim. */
function post_str(string $key): string
{
    $value = $_POST[$key] ?? '';
    return is_string($value) ? trim($value) : '';
}

/** Ambil nilai string dari $_GET yang sudah di-trim. */
function get_str(string $key): string
{
    $value = $_GET[$key] ?? '';
    return is_string($value) ? trim($value) : '';
}

/** Menandai menu navbar yang aktif. */
function nav_active(string $path): string
{
    $current = str_replace('\\', '/', (string) ($_SERVER['SCRIPT_NAME'] ?? ''));
    return str_ends_with($current, '/' . ltrim($path, '/')) ? 'active' : '';
}

// ---------------------------------------------------------------------
// Flash message
// ---------------------------------------------------------------------
function set_flash(string $type, string $message): void
{
    $_SESSION['flash'][] = ['type' => $type, 'message' => $message];
}

function get_flashes(): array
{
    $flashes = $_SESSION['flash'] ?? [];
    unset($_SESSION['flash']);
    return is_array($flashes) ? $flashes : [];
}

// ---------------------------------------------------------------------
// CSRF token
// ---------------------------------------------------------------------
function csrf_token(): string
{
    if (empty($_SESSION['csrf_token'])) {
        $_SESSION['csrf_token'] = bin2hex(random_bytes(32));
    }
    return $_SESSION['csrf_token'];
}

function csrf_field(): string
{
    return '<input type="hidden" name="csrf_token" value="' . e(csrf_token()) . '">';
}

function validate_csrf(mixed $token): bool
{
    $sessionToken = $_SESSION['csrf_token'] ?? '';
    return is_string($token) && $token !== '' && is_string($sessionToken) && $sessionToken !== ''
        && hash_equals($sessionToken, $token);
}

/** Validasi CSRF untuk request POST; jika gagal, redirect dengan pesan error. */
function verify_csrf_or_fail(string $redirectTo): void
{
    if (!validate_csrf($_POST['csrf_token'] ?? null)) {
        set_flash('danger', 'Sesi formulir tidak valid atau sudah kedaluwarsa. Silakan ulangi kembali.');
        redirect($redirectTo);
    }
}

// ---------------------------------------------------------------------
// Session & hak akses
// ---------------------------------------------------------------------
function current_user(): ?array
{
    $user = $_SESSION['user'] ?? null;
    return is_array($user) ? $user : null;
}

function is_logged_in(): bool
{
    return current_user() !== null;
}

function has_role(string $role): bool
{
    $user = current_user();
    return $user !== null && ($user['role'] ?? '') === $role;
}

function dashboard_path(string $role): string
{
    return $role === 'admin' ? 'admin/dashboard.php' : 'siswa/dashboard.php';
}

function require_login(): void
{
    if (!is_logged_in()) {
        set_flash('warning', 'Silakan login terlebih dahulu untuk mengakses halaman tersebut.');
        redirect('auth/login.php');
    }
}

function require_role(string $role): void
{
    require_login();
    if (!has_role($role)) {
        set_flash('danger', 'Anda tidak memiliki hak akses ke halaman tersebut.');
        redirect(dashboard_path((string) (current_user()['role'] ?? 'siswa')));
    }
}

/** Halaman tamu (login/register) tidak boleh diakses saat sudah login. */
function require_guest(): void
{
    if (is_logged_in()) {
        redirect(dashboard_path((string) current_user()['role']));
    }
}

// ---------------------------------------------------------------------
// Helper format tampilan
// ---------------------------------------------------------------------
function format_tanggal(?string $date, bool $withTime = false): string
{
    if (empty($date)) {
        return '-';
    }
    $ts = strtotime($date);
    if ($ts === false) {
        return '-';
    }
    $bulan = [1 => 'Januari', 'Februari', 'Maret', 'April', 'Mei', 'Juni', 'Juli',
        'Agustus', 'September', 'Oktober', 'November', 'Desember'];
    $result = date('j', $ts) . ' ' . $bulan[(int) date('n', $ts)] . ' ' . date('Y', $ts);
    if ($withTime) {
        $result .= ', ' . date('H:i', $ts) . ' WIB';
    }
    return $result;
}

function format_bytes(int $bytes): string
{
    if ($bytes >= 1048576) {
        return number_format($bytes / 1048576, 2, ',', '.') . ' MB';
    }
    if ($bytes >= 1024) {
        return number_format($bytes / 1024, 1, ',', '.') . ' KB';
    }
    return $bytes . ' B';
}

/** Kelas warna badge Bootstrap berdasarkan status. */
function status_badge_class(?string $status): string
{
    return match ($status) {
        'Diverifikasi', 'Diterima'   => 'text-bg-success',
        'Ditolak'                    => 'text-bg-danger',
        'Menunggu'                   => 'text-bg-warning',
        'Belum Ditentukan'           => 'text-bg-secondary',
        default                      => 'text-bg-light border',
    };
}

function status_badge(?string $status): string
{
    return '<span class="badge rounded-pill ' . status_badge_class($status) . '">' . e($status ?? '-') . '</span>';
}

/** Ekstensi file dari path (huruf kecil). */
function file_ext(string $path): string
{
    return strtolower(pathinfo($path, PATHINFO_EXTENSION));
}

/** Jenis preview untuk modal: image atau pdf. */
function preview_type(string $path): string
{
    return file_ext($path) === 'pdf' ? 'pdf' : 'image';
}

/** URL berkas yang tersimpan di storage/berkas. */
function berkas_url(string $relPath): string
{
    return url(STORAGE_REL . '/' . rawurlencode(basename($relPath)));
}

/** Path fisik berkas (selalu dibatasi di dalam folder storage/berkas). */
function berkas_full_path(string $relPath): string
{
    return STORAGE_DIR . DIRECTORY_SEPARATOR . basename($relPath);
}

function berkas_exists(string $relPath): bool
{
    return is_file(berkas_full_path($relPath));
}

/** Nilai aman untuk sel CSV (mencegah CSV/Formula injection di Excel). */
function csv_safe(mixed $value): string
{
    $value = (string) ($value ?? '');
    if ($value !== '' && in_array($value[0], ['=', '+', '-', '@', "\t", "\r"], true)) {
        return "'" . $value;
    }
    return $value;
}

// ---------------------------------------------------------------------
// Koneksi database & helper data
// ---------------------------------------------------------------------
require_once __DIR__ . '/database.php';

function get_siswa_by_user(PDO $pdo, int $userId): ?array
{
    $stmt = $pdo->prepare('SELECT * FROM siswa WHERE user_id = ? LIMIT 1');
    $stmt->execute([$userId]);
    $row = $stmt->fetch();
    return $row ?: null;
}

function get_pendaftaran_by_siswa(PDO $pdo, int $siswaId): ?array
{
    $stmt = $pdo->prepare(
        'SELECT p.*, j.kode AS kode_jurusan, j.nama_jurusan
         FROM pendaftaran p
         JOIN jurusan j ON j.id = p.jurusan_id
         WHERE p.siswa_id = ? LIMIT 1'
    );
    $stmt->execute([$siswaId]);
    $row = $stmt->fetch();
    return $row ?: null;
}

/** Daftar berkas milik pendaftaran, di-index berdasarkan jenis_berkas. */
function get_berkas_map(PDO $pdo, int $pendaftaranId): array
{
    $stmt = $pdo->prepare('SELECT * FROM berkas WHERE pendaftaran_id = ? ORDER BY id');
    $stmt->execute([$pendaftaranId]);
    $map = [];
    foreach ($stmt->fetchAll() as $row) {
        $map[$row['jenis_berkas']] = $row;
    }
    return $map;
}

function get_riwayat(PDO $pdo, int $pendaftaranId): array
{
    $stmt = $pdo->prepare('SELECT * FROM riwayat_status WHERE pendaftaran_id = ? ORDER BY created_at DESC, id DESC');
    $stmt->execute([$pendaftaranId]);
    return $stmt->fetchAll();
}

/** Catat perubahan status ke tabel riwayat_status. */
function add_riwayat(PDO $pdo, int $pendaftaranId, string $status, string $keterangan, string $dibuatOleh): void
{
    $stmt = $pdo->prepare(
        'INSERT INTO riwayat_status (pendaftaran_id, status, keterangan, dibuat_oleh, created_at)
         VALUES (?, ?, ?, ?, NOW())'
    );
    $stmt->execute([$pendaftaranId, $status, $keterangan, $dibuatOleh]);
}

/**
 * Membuat nomor pendaftaran berikutnya, contoh: PPDB-2026-0001.
 * Wajib dipanggil di dalam transaksi (memakai FOR UPDATE).
 */
function generate_no_pendaftaran(PDO $pdo): string
{
    $prefix = 'PPDB-' . date('Y') . '-';
    $stmt = $pdo->prepare(
        'SELECT no_pendaftaran FROM pendaftaran
         WHERE no_pendaftaran LIKE ?
         ORDER BY no_pendaftaran DESC LIMIT 1 FOR UPDATE'
    );
    $stmt->execute([$prefix . '%']);
    $last = $stmt->fetchColumn();
    $next = $last ? ((int) substr((string) $last, strlen($prefix))) + 1 : 1;
    return $prefix . str_pad((string) $next, 4, '0', STR_PAD_LEFT);
}

/** Jumlah pendaftar yang sudah Diterima pada suatu jurusan. */
function count_diterima(PDO $pdo, int $jurusanId): int
{
    $stmt = $pdo->prepare("SELECT COUNT(*) FROM pendaftaran WHERE jurusan_id = ? AND hasil_seleksi = 'Diterima'");
    $stmt->execute([$jurusanId]);
    return (int) $stmt->fetchColumn();
}

/** Daftar jurusan beserta statistik pendaftar, diterima, dan sisa kuota. */
function get_jurusan_stats(PDO $pdo, bool $onlyActive = false): array
{
    $sql = "SELECT j.*,
                (SELECT COUNT(*) FROM pendaftaran p WHERE p.jurusan_id = j.id) AS total_pendaftar,
                (SELECT COUNT(*) FROM pendaftaran p WHERE p.jurusan_id = j.id AND p.status_verifikasi = 'Menunggu') AS total_menunggu,
                (SELECT COUNT(*) FROM pendaftaran p WHERE p.jurusan_id = j.id AND p.status_verifikasi = 'Diverifikasi') AS total_diverifikasi,
                (SELECT COUNT(*) FROM pendaftaran p WHERE p.jurusan_id = j.id AND p.hasil_seleksi = 'Diterima') AS total_diterima,
                (SELECT COUNT(*) FROM pendaftaran p WHERE p.jurusan_id = j.id AND (p.hasil_seleksi = 'Ditolak' OR p.status_verifikasi = 'Ditolak')) AS total_ditolak
            FROM jurusan j";
    if ($onlyActive) {
        $sql .= ' WHERE j.is_active = 1';
    }
    $sql .= ' ORDER BY j.kode ASC';

    $rows = $pdo->query($sql)->fetchAll();
    foreach ($rows as &$row) {
        $row['sisa_kuota'] = max(0, (int) $row['kuota'] - (int) $row['total_diterima']);
    }
    unset($row);
    return $rows;
}
