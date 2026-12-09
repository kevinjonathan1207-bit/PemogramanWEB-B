<?php
/**
 * Halaman 403 - Akses Ditolak.
 * Ditampilkan oleh require_role() / tampilkan_403() saat role pengguna tidak diizinkan,
 * dan juga bisa dibuka langsung melalui http://localhost/ppdb-smk/403.php
 */
declare(strict_types=1);
require_once __DIR__ . '/config/app.php';

http_response_code(403);

$userAkses = current_user();
$pesan403  = isset($pesan403) && is_string($pesan403) && $pesan403 !== ''
    ? $pesan403
    : 'Anda tidak memiliki izin mengakses halaman ini.';

$pageTitle = '403 Akses Ditolak';
require __DIR__ . '/includes/header.php';
?>

<div class="container py-5">
    <div class="row justify-content-center">
        <div class="col-md-9 col-lg-7 col-xl-6">
            <div class="card card-soft error-card text-center">
                <div class="card-body p-4 p-md-5">
                    <div class="error-code mb-2">403</div>
                    <div class="error-icon mx-auto mb-3"><i class="bi bi-shield-lock-fill"></i></div>
                    <h3 class="fw-bold mb-2">Akses Ditolak</h3>
                    <p class="text-muted mb-4"><?= e($pesan403) ?></p>

                    <?php if ($userAkses !== null): ?>
                        <div class="error-info small mb-4">
                            Anda login sebagai <strong><?= e($userAkses['nama']) ?></strong> dengan role <?= role_badge($userAkses['role']) ?>.<br>
                            Halaman yang Anda buka: <code><?= e((string) parse_url((string) ($_SERVER['REQUEST_URI'] ?? ''), PHP_URL_PATH)) ?></code>
                        </div>
                        <div class="d-flex flex-wrap justify-content-center gap-2">
                            <a href="<?= e(url(halaman_awal((string) $userAkses['role']))) ?>" class="btn btn-primary">
                                <i class="bi bi-house-door me-1"></i>Kembali ke Halaman Awal
                            </a>
                            <button type="button" class="btn btn-outline-secondary" onclick="history.back()">
                                <i class="bi bi-arrow-left me-1"></i>Halaman Sebelumnya
                            </button>
                        </div>
                        <p class="small text-muted mt-4 mb-0">Jika Anda merasa seharusnya memiliki akses, hubungi Administrator PPDB untuk mengubah role akun Anda.</p>
                    <?php else: ?>
                        <a href="<?= e(url('auth/login.php')) ?>" class="btn btn-primary"><i class="bi bi-box-arrow-in-right me-1"></i>Login</a>
                        <a href="<?= e(url('index.php')) ?>" class="btn btn-outline-secondary">Beranda</a>
                    <?php endif; ?>
                </div>
            </div>
        </div>
    </div>
</div>

<?php require __DIR__ . '/includes/footer.php'; ?>
