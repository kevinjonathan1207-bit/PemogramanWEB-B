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
// Penanganan error database yang tidak tertangkap (tampilkan pesan ramah)
// ---------------------------------------------------------------------
set_exception_handler(static function (Throwable $ex): void {
    if (!headers_sent()) {
        http_response_code(500);
        header('Content-Type: text/html; charset=UTF-8');
    }
    $pesan = 'Terjadi kesalahan pada aplikasi. Silakan coba lagi atau hubungi panitia.';
    if ($ex instanceof PDOException && str_contains($ex->getMessage(), 'Unknown column') && str_contains($ex->getMessage(), 'foto')) {
        $pesan = 'Kolom <code>foto</code> belum ada di tabel <code>siswa</code>. Jalankan file <code>migration_p12_foto.sql</code> '
            . '(atau perintah <code>ALTER TABLE siswa ADD COLUMN foto VARCHAR(200) NULL AFTER no_hp;</code>) di phpMyAdmin, lalu muat ulang halaman ini.';
    } elseif ($ex instanceof PDOException && str_contains($ex->getMessage(), 'Unknown column') && str_contains($ex->getMessage(), 'nilai_rata_rata')) {
        $pesan = 'Kolom <code>nilai_rata_rata</code> belum ada di tabel <code>siswa</code>. Jalankan file <code>database/laporan_pdf.sql</code> '
            . 'di phpMyAdmin, lalu muat ulang halaman ini.';
    } elseif ($ex instanceof PDOException && (str_contains($ex->getMessage(), 'Unknown column') || str_contains($ex->getMessage(), "doesn't exist"))) {
        $pesan = 'Struktur database belum sesuai versi aplikasi. Jalankan file migrasi di folder <code>database/</code> '
            . '(atau import ulang <code>database.sql</code>) di phpMyAdmin, lalu muat ulang halaman ini.';
    }
    echo '<!DOCTYPE html><html lang="id"><head><meta charset="utf-8"><title>Terjadi Kesalahan</title>'
        . '<style>body{font-family:system-ui,sans-serif;background:#f4f6fb;padding:40px;color:#1f2937}'
        . '.box{max-width:680px;margin:auto;background:#fff;border-radius:12px;padding:28px;border-left:6px solid #dc3545;box-shadow:0 10px 30px rgba(0,0,0,.06)}'
        . 'code{background:#f1f5f9;padding:2px 6px;border-radius:4px}</style></head><body><div class="box">'
        . '<h2>Terjadi kesalahan</h2><p>' . $pesan . '</p>'
        . '<p><small>Detail: ' . htmlspecialchars($ex->getMessage(), ENT_QUOTES, 'UTF-8') . '</small></p>'
        . '</div></body></html>';
});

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

// Pas foto siswa (Pertemuan 12) disimpan di folder images/ pada root proyek
define('FOTO_DIR', ROOT_PATH . DIRECTORY_SEPARATOR . 'images');
define('FOTO_REL', 'images');
define('MAX_FOTO_SIZE', 2 * 1024 * 1024); // 2 MB

/** MIME type pas foto yang diizinkan => ekstensi file yang disimpan. */
const ALLOWED_FOTO = [
    'image/jpeg' => 'jpg',
    'image/pjpeg' => 'jpg',
    'image/png'  => 'png',
];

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
// Role (Pertemuan 13: multi-role & RBAC)
// ---------------------------------------------------------------------

/** Daftar role yang tersedia => label tampilan. */
const ROLES = [
    'admin'       => 'Admin',
    'panitia'     => 'Panitia',
    'verifikator' => 'Verifikator',
    'siswa'       => 'Siswa',
];

/** Role staf sekolah (bukan calon siswa). */
const STAF_ROLES = ['admin', 'panitia', 'verifikator'];

/** Role yang boleh mengubah status verifikasi pendaftar. */
const VERIFIKASI_ROLES = ['admin', 'verifikator'];

/** Label role yang mudah dibaca. */
function role_label(?string $role): string
{
    return ROLES[$role ?? ''] ?? ucfirst((string) $role);
}

/** Badge Bootstrap untuk role. */
function role_badge(?string $role): string
{
    $class = match ($role) {
        'admin'       => 'text-bg-danger',
        'panitia'     => 'text-bg-info',
        'verifikator' => 'text-bg-warning',
        'siswa'       => 'text-bg-primary',
        default       => 'text-bg-secondary',
    };
    return '<span class="badge rounded-pill ' . $class . '">' . e(role_label($role)) . '</span>';
}

/**
 * Halaman awal setelah login sesuai role.
 * admin -> admin/dashboard.php, panitia & verifikator -> staf/pendaftar.php, siswa -> siswa/dashboard.php
 */
function halaman_awal(string $role): string
{
    return match ($role) {
        'admin'                  => 'admin/dashboard.php',
        'panitia', 'verifikator' => 'staf/pendaftar.php',
        default                  => 'siswa/dashboard.php',
    };
}

/** Alias lama (dipakai di beberapa halaman sebelumnya). */
function dashboard_path(string $role): string
{
    return halaman_awal($role);
}

// ---------------------------------------------------------------------
// Session & hak akses
// ---------------------------------------------------------------------

/**
 * Data pengguna yang sedang login, dibaca ULANG dari tabel users berdasarkan
 * $_SESSION['user_id'] pada setiap request (hasil di-cache selama satu request).
 * Dengan begitu perubahan role/nama oleh admin langsung berlaku tanpa logout.
 */
function current_user(bool $refresh = false): ?array
{
    static $loaded = false;
    static $user   = null;

    if ($loaded && !$refresh) {
        return $user;
    }
    $loaded = true;
    $user   = null;

    // Kompatibilitas sesi lama (sebelum Pertemuan 13 sesi menyimpan array $_SESSION['user'])
    if (!isset($_SESSION['user_id']) && isset($_SESSION['user']['id'])) {
        $_SESSION['user_id'] = (int) $_SESSION['user']['id'];
    }
    unset($_SESSION['user']);

    $userId = (int) ($_SESSION['user_id'] ?? 0);
    if ($userId <= 0) {
        return null;
    }

    $pdo = $GLOBALS['pdo'] ?? null;
    if (!$pdo instanceof PDO) {
        return null;
    }

    $stmt = $pdo->prepare('SELECT id, nama, email, role, created_at, updated_at FROM users WHERE id = ? LIMIT 1');
    $stmt->execute([$userId]);
    $row = $stmt->fetch();

    if (!$row) {
        // Akun sudah dihapus admin: akhiri sesi
        unset($_SESSION['user_id']);
        $GLOBALS['__akun_dihapus'] = true;
        return null;
    }

    $row['id'] = (int) $row['id'];
    $user      = $row;
    return $user;
}

function current_user_id(): ?int
{
    $user = current_user();
    return $user !== null ? (int) $user['id'] : null;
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

function require_login(): void
{
    if (!is_logged_in()) {
        if (!empty($GLOBALS['__akun_dihapus'])) {
            set_flash('warning', 'Akun Anda tidak ditemukan atau sudah dihapus. Silakan login kembali.');
        } else {
            set_flash('warning', 'Silakan login terlebih dahulu untuk mengakses halaman tersebut.');
        }
        redirect('auth/login.php');
    }
}

/** Kirim HTTP 403 dan tampilkan halaman 403.php, lalu hentikan eksekusi. */
function tampilkan_403(string $pesan = ''): void
{
    http_response_code(403);
    $pesan403 = $pesan;
    require ROOT_PATH . DIRECTORY_SEPARATOR . '403.php';
    exit;
}

/**
 * Batasi halaman hanya untuk role tertentu, contoh: require_role(['admin', 'panitia']).
 * Belum login -> diarahkan ke halaman login. Role tidak diizinkan -> HTTP 403.
 */
function require_role(array $allowed_roles): void
{
    require_login();
    $role = (string) current_user()['role'];
    if (!in_array($role, $allowed_roles, true)) {
        tampilkan_403();
    }
}

/** Halaman tamu (login/register) tidak boleh diakses saat sudah login. */
function require_guest(): void
{
    if (is_logged_in()) {
        redirect(halaman_awal((string) current_user()['role']));
    }
}

// ---------------------------------------------------------------------
// Log aktivitas
// ---------------------------------------------------------------------

/** Alamat IP klien yang valid (IPv4/IPv6), maksimal 45 karakter. */
function client_ip(): string
{
    $ip = (string) ($_SERVER['REMOTE_ADDR'] ?? '');
    return filter_var($ip, FILTER_VALIDATE_IP) ? substr($ip, 0, 45) : '0.0.0.0';
}

/**
 * Catat aktivitas penting ke tabel activity_logs.
 * Kegagalan mencatat log tidak boleh menggagalkan proses utama, sehingga error hanya ditulis ke error_log.
 */
function catat_log(PDO $pdo, ?int $user_id, string $aksi, string $keterangan): void
{
    try {
        $stmt = $pdo->prepare(
            'INSERT INTO activity_logs (user_id, aksi, keterangan, ip_address, created_at) VALUES (?, ?, ?, ?, NOW())'
        );
        $stmt->execute([
            $user_id !== null && $user_id > 0 ? $user_id : null,
            mb_substr($aksi, 0, 100),
            $keterangan,
            client_ip(),
        ]);
    } catch (PDOException $ex) {
        error_log('[PPDB] Gagal mencatat log aktivitas: ' . $ex->getMessage());
    }
}

// ---------------------------------------------------------------------
// Pagination
// ---------------------------------------------------------------------

/** Hitung data pagination berdasarkan total data dan parameter ?page=. */
function paginate(int $total, int $perPage = 10): array
{
    $perPage = max(1, $perPage);
    $pages   = max(1, (int) ceil($total / $perPage));
    $page    = (int) get_str('page');
    $page    = min(max(1, $page), $pages);
    $offset  = ($page - 1) * $perPage;

    return [
        'total'    => $total,
        'per_page' => $perPage,
        'pages'    => $pages,
        'page'     => $page,
        'offset'   => $offset,
        'from'     => $total > 0 ? $offset + 1 : 0,
        'to'       => min($total, $offset + $perPage),
    ];
}

/** HTML navigasi halaman Bootstrap, mempertahankan parameter filter yang aktif. */
function pagination_html(array $pg, string $path, array $params = []): string
{
    if ($pg['pages'] <= 1) {
        return '';
    }

    $params = array_filter($params, static fn ($v) => $v !== null && $v !== '' && $v !== 0 && $v !== '0');
    $link   = static function (int $page) use ($path, $params): string {
        $query = http_build_query(array_merge($params, ['page' => $page]));
        return e(url($path . '?' . $query));
    };

    $page  = (int) $pg['page'];
    $pages = (int) $pg['pages'];
    $html  = '<nav aria-label="Navigasi halaman"><ul class="pagination pagination-sm mb-0 flex-wrap">';

    $html .= '<li class="page-item ' . ($page <= 1 ? 'disabled' : '') . '"><a class="page-link" href="'
        . ($page <= 1 ? '#' : $link($page - 1)) . '" aria-label="Sebelumnya">&laquo;</a></li>';

    $start = max(1, $page - 2);
    $end   = min($pages, $page + 2);

    if ($start > 1) {
        $html .= '<li class="page-item"><a class="page-link" href="' . $link(1) . '">1</a></li>';
        if ($start > 2) {
            $html .= '<li class="page-item disabled"><span class="page-link">&hellip;</span></li>';
        }
    }
    for ($i = $start; $i <= $end; $i++) {
        $html .= '<li class="page-item ' . ($i === $page ? 'active' : '') . '"'
            . ($i === $page ? ' aria-current="page"' : '') . '><a class="page-link" href="' . $link($i) . '">' . $i . '</a></li>';
    }
    if ($end < $pages) {
        if ($end < $pages - 1) {
            $html .= '<li class="page-item disabled"><span class="page-link">&hellip;</span></li>';
        }
        $html .= '<li class="page-item"><a class="page-link" href="' . $link($pages) . '">' . $pages . '</a></li>';
    }

    $html .= '<li class="page-item ' . ($page >= $pages ? 'disabled' : '') . '"><a class="page-link" href="'
        . ($page >= $pages ? '#' : $link($page + 1)) . '" aria-label="Berikutnya">&raquo;</a></li>';

    return $html . '</ul></nav>';
}

/** Teks ringkas posisi data, contoh: "Menampilkan 11–20 dari 35 data". */
function pagination_info(array $pg): string
{
    if ((int) $pg['total'] === 0) {
        return 'Tidak ada data';
    }
    return 'Menampilkan ' . $pg['from'] . '–' . $pg['to'] . ' dari ' . $pg['total'] . ' data';
}

/** Query string aman untuk parameter "kembali ke halaman sebelumnya". */
function safe_back_query(string $query): string
{
    return preg_match('/^[\w=&%+.\-]*$/', $query) ? $query : '';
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

// ---------------------------------------------------------------------
// Helper pas foto siswa (folder images/)
// ---------------------------------------------------------------------

/** Nama file foto yang aman (hanya nama file, tanpa folder). */
function foto_basename(?string $foto): string
{
    return $foto === null || $foto === '' ? '' : basename(str_replace('\\', '/', $foto));
}

/** Path fisik pas foto di folder images/. */
function foto_full_path(?string $foto): string
{
    return FOTO_DIR . DIRECTORY_SEPARATOR . foto_basename($foto);
}

/** Apakah file pas foto benar-benar ada di folder images/. */
function foto_exists(?string $foto): bool
{
    return foto_basename($foto) !== '' && is_file(foto_full_path($foto));
}

/** URL pas foto, dengan versi berdasarkan waktu modifikasi (agar foto baru langsung tampil). */
function foto_url(?string $foto): string
{
    $name = foto_basename($foto);
    $ver  = foto_exists($foto) ? (string) filemtime(foto_full_path($foto)) : '1';
    return url(FOTO_REL . '/' . rawurlencode($name)) . '?v=' . $ver;
}

/**
 * HTML thumbnail pas foto 3x4. Jika foto belum ada, tampilkan placeholder avatar.
 * $width & $height dalam piksel (rasio 3:4, misal 45x60, 90x120, 150x200).
 */
function foto_html(?string $foto, string $nama = '', int $width = 45, int $height = 60, string $extraClass = ''): string
{
    $style = 'width:' . $width . 'px;height:' . $height . 'px;';
    if (foto_exists($foto)) {
        return '<img src="' . e(foto_url($foto)) . '" alt="Pas foto ' . e($nama) . '" width="' . $width . '" height="' . $height
            . '" class="pas-foto ' . e($extraClass) . '" style="' . $style . '" loading="lazy">';
    }
    $fontSize = max(12, (int) round($width * 0.45));
    return '<div class="pas-foto pas-foto-placeholder ' . e($extraClass) . '" style="' . $style . 'font-size:' . $fontSize . 'px"'
        . ' title="Belum ada pas foto" role="img" aria-label="Belum ada pas foto"><i class="bi bi-person-fill"></i></div>';
}

/** Deteksi MIME type berdasarkan isi file (bukan dari browser). */
function detect_file_mime(string $path): string
{
    if (class_exists('finfo')) {
        $mime = (new finfo(FILEINFO_MIME_TYPE))->file($path);
        return is_string($mime) ? $mime : '';
    }
    if (function_exists('mime_content_type')) {
        $mime = mime_content_type($path);
        return is_string($mime) ? $mime : '';
    }
    return '';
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

/**
 * Ubah status verifikasi sebuah pendaftaran (dipakai admin/verifikasi.php & staf/pendaftar_detail.php).
 * Mencatat ke riwayat_status DAN activity_logs dalam satu transaksi.
 * Mengembalikan [tipeFlash, pesan].
 */
function ubah_status_verifikasi(PDO $pdo, int $pendaftaranId, string $statusBaru, string $catatan, array $aktor): array
{
    if (!in_array($statusBaru, STATUS_VERIFIKASI, true)) {
        return ['danger', 'Status verifikasi tidak valid.'];
    }
    if (mb_strlen($catatan) > 1000) {
        return ['danger', 'Catatan maksimal 1000 karakter.'];
    }
    if ($statusBaru === 'Ditolak' && $catatan === '') {
        return ['danger', 'Catatan wajib diisi saat menolak verifikasi agar siswa tahu apa yang harus diperbaiki.'];
    }

    try {
        $pdo->beginTransaction();

        $stmt = $pdo->prepare(
            'SELECT p.*, s.nama_lengkap FROM pendaftaran p JOIN siswa s ON s.id = p.siswa_id WHERE p.id = ? FOR UPDATE'
        );
        $stmt->execute([$pendaftaranId]);
        $p = $stmt->fetch();

        if (!$p) {
            $pdo->rollBack();
            return ['danger', 'Data pendaftaran tidak ditemukan.'];
        }

        if ($statusBaru === 'Diverifikasi') {
            $stmt = $pdo->prepare('SELECT COUNT(DISTINCT jenis_berkas) FROM berkas WHERE pendaftaran_id = ?');
            $stmt->execute([$pendaftaranId]);
            if ((int) $stmt->fetchColumn() < count(JENIS_BERKAS)) {
                $pdo->rollBack();
                return ['warning', 'Tidak dapat memverifikasi: berkas persyaratan belum lengkap (' . count(JENIS_BERKAS) . ' berkas wajib).'];
            }
        }

        if ($statusBaru === $p['status_verifikasi'] && $catatan === (string) $p['catatan_admin']) {
            $pdo->rollBack();
            return ['info', 'Tidak ada perubahan yang disimpan.'];
        }

        // Jika status keluar dari "Diverifikasi", hasil seleksi direset agar kuota tetap konsisten
        $hasilBaru  = $p['hasil_seleksi'];
        $resetHasil = $statusBaru !== 'Diverifikasi' && $p['hasil_seleksi'] !== 'Belum Ditentukan';
        if ($resetHasil) {
            $hasilBaru = 'Belum Ditentukan';
        }

        $stmt = $pdo->prepare('UPDATE pendaftaran SET status_verifikasi = ?, hasil_seleksi = ?, catatan_admin = ? WHERE id = ?');
        $stmt->execute([$statusBaru, $hasilBaru, $catatan !== '' ? $catatan : null, $pendaftaranId]);

        $keterangan = $catatan !== '' ? $catatan : 'Status verifikasi diubah dari ' . $p['status_verifikasi'] . ' menjadi ' . $statusBaru . '.';
        if ($resetHasil) {
            $keterangan .= ' (Hasil seleksi sebelumnya "' . $p['hasil_seleksi'] . '" direset menjadi Belum Ditentukan.)';
        }
        add_riwayat($pdo, $pendaftaranId, 'Verifikasi: ' . $statusBaru, $keterangan, (string) $aktor['nama']);

        catat_log(
            $pdo,
            (int) $aktor['id'],
            'Ubah Status Verifikasi',
            $p['no_pendaftaran'] . ' (' . $p['nama_lengkap'] . '): ' . $p['status_verifikasi'] . ' → ' . $statusBaru . '.'
                . ($catatan !== '' ? ' Catatan: ' . $catatan : '')
                . ($resetHasil ? ' Hasil seleksi direset.' : '')
        );

        $pdo->commit();
        return ['success', 'Status verifikasi ' . $p['no_pendaftaran'] . ' berhasil diubah menjadi ' . $statusBaru . '.'];
    } catch (PDOException $ex) {
        if ($pdo->inTransaction()) {
            $pdo->rollBack();
        }
        return ['danger', 'Gagal menyimpan perubahan status verifikasi.'];
    }
}
