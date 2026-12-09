<?php
/**
 * Header & navbar dinamis.
 * Variabel opsional sebelum include: $pageTitle (string), $bodyClass (string)
 */
$authUser  = current_user();
$pageTitle = isset($pageTitle) ? $pageTitle . ' | ' . APP_NAME : APP_NAME;
$bodyClass = $bodyClass ?? '';
?>
<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="description" content="Sistem Penerimaan Peserta Didik Baru (PPDB) Online <?= e(SCHOOL_NAME) ?>">
    <title><?= e($pageTitle) ?></title>
    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
    <link href="https://fonts.googleapis.com/css2?family=Plus+Jakarta+Sans:wght@400;500;600;700;800&display=swap" rel="stylesheet">
    <link href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/css/bootstrap.min.css" rel="stylesheet">
    <link href="https://cdn.jsdelivr.net/npm/bootstrap-icons@1.11.3/font/bootstrap-icons.min.css" rel="stylesheet">
    <link href="<?= e(asset('assets/css/style.css')) ?>" rel="stylesheet">
</head>
<body class="d-flex flex-column min-vh-100 <?= e($bodyClass) ?>">

<nav class="navbar navbar-expand-lg navbar-dark navbar-ppdb sticky-top">
    <div class="container">
        <a class="navbar-brand d-flex align-items-center gap-2" href="<?= e(url('index.php')) ?>">
            <span class="brand-logo"><i class="bi bi-mortarboard-fill"></i></span>
            <span>
                <span class="d-block brand-title">PPDB Online</span>
                <small class="d-block brand-subtitle"><?= e(SCHOOL_NAME) ?></small>
            </span>
        </a>
        <button class="navbar-toggler" type="button" data-bs-toggle="collapse" data-bs-target="#mainNav"
                aria-controls="mainNav" aria-expanded="false" aria-label="Buka menu">
            <span class="navbar-toggler-icon"></span>
        </button>

        <div class="collapse navbar-collapse" id="mainNav">
            <ul class="navbar-nav me-auto ms-lg-4 mb-2 mb-lg-0">
                <?php if ($authUser === null): ?>
                    <li class="nav-item"><a class="nav-link" href="<?= e(url('index.php')) ?>#info">Informasi</a></li>
                    <li class="nav-item"><a class="nav-link" href="<?= e(url('index.php')) ?>#jurusan">Jurusan</a></li>
                    <li class="nav-item"><a class="nav-link" href="<?= e(url('index.php')) ?>#alur">Alur Pendaftaran</a></li>
                <?php elseif ($authUser['role'] === 'admin'): ?>
                    <li class="nav-item"><a class="nav-link <?= nav_active('admin/dashboard.php') ?>" href="<?= e(url('admin/dashboard.php')) ?>"><i class="bi bi-speedometer2 me-1"></i>Dashboard</a></li>
                    <li class="nav-item"><a class="nav-link <?= nav_active('admin/jurusan.php') ?>" href="<?= e(url('admin/jurusan.php')) ?>"><i class="bi bi-diagram-3 me-1"></i>Jurusan</a></li>
                    <li class="nav-item"><a class="nav-link <?= nav_active('admin/siswa.php') ?>" href="<?= e(url('admin/siswa.php')) ?>"><i class="bi bi-people me-1"></i>Siswa</a></li>
                    <li class="nav-item"><a class="nav-link <?= nav_active('admin/verifikasi.php') ?>" href="<?= e(url('admin/verifikasi.php')) ?>"><i class="bi bi-patch-check me-1"></i>Verifikasi</a></li>
                    <li class="nav-item"><a class="nav-link <?= nav_active('admin/berkas.php') ?>" href="<?= e(url('admin/berkas.php')) ?>"><i class="bi bi-folder2-open me-1"></i>Berkas</a></li>
                    <li class="nav-item"><a class="nav-link <?= nav_active('admin/seleksi.php') ?>" href="<?= e(url('admin/seleksi.php')) ?>"><i class="bi bi-trophy me-1"></i>Seleksi</a></li>
                    <li class="nav-item"><a class="nav-link <?= nav_active('admin/laporan.php') ?>" href="<?= e(url('admin/laporan.php')) ?>"><i class="bi bi-file-earmark-bar-graph me-1"></i>Laporan</a></li>
                <?php else: ?>
                    <li class="nav-item"><a class="nav-link <?= nav_active('siswa/dashboard.php') ?>" href="<?= e(url('siswa/dashboard.php')) ?>"><i class="bi bi-house-door me-1"></i>Dashboard</a></li>
                    <li class="nav-item"><a class="nav-link <?= nav_active('siswa/biodata.php') ?>" href="<?= e(url('siswa/biodata.php')) ?>"><i class="bi bi-person-vcard me-1"></i>Biodata</a></li>
                    <li class="nav-item"><a class="nav-link <?= nav_active('siswa/pendaftaran.php') ?>" href="<?= e(url('siswa/pendaftaran.php')) ?>"><i class="bi bi-pencil-square me-1"></i>Pendaftaran</a></li>
                    <li class="nav-item"><a class="nav-link <?= nav_active('siswa/upload_berkas.php') ?>" href="<?= e(url('siswa/upload_berkas.php')) ?>"><i class="bi bi-cloud-arrow-up me-1"></i>Upload Berkas</a></li>
                    <li class="nav-item"><a class="nav-link <?= nav_active('siswa/status.php') ?>" href="<?= e(url('siswa/status.php')) ?>"><i class="bi bi-megaphone me-1"></i>Status</a></li>
                <?php endif; ?>
            </ul>

            <ul class="navbar-nav ms-auto align-items-lg-center gap-lg-2">
                <?php if ($authUser === null): ?>
                    <li class="nav-item"><a class="nav-link <?= nav_active('auth/login.php') ?>" href="<?= e(url('auth/login.php')) ?>"><i class="bi bi-box-arrow-in-right me-1"></i>Login</a></li>
                    <li class="nav-item"><a class="btn btn-light btn-sm fw-semibold px-3" href="<?= e(url('auth/register.php')) ?>">Daftar Akun</a></li>
                <?php else: ?>
                    <li class="nav-item dropdown">
                        <a class="nav-link dropdown-toggle d-flex align-items-center gap-2" href="#" role="button"
                           data-bs-toggle="dropdown" aria-expanded="false">
                            <span class="avatar-circle"><?= e(mb_strtoupper(mb_substr((string) $authUser['nama'], 0, 1))) ?></span>
                            <span class="d-lg-none d-xl-inline"><?= e($authUser['nama']) ?></span>
                        </a>
                        <ul class="dropdown-menu dropdown-menu-end shadow-sm border-0">
                            <li class="px-3 py-2">
                                <div class="fw-semibold"><?= e($authUser['nama']) ?></div>
                                <small class="text-muted"><?= e($authUser['email']) ?></small><br>
                                <span class="badge text-bg-primary mt-1 text-capitalize"><?= e($authUser['role']) ?></span>
                            </li>
                            <li><hr class="dropdown-divider"></li>
                            <li><a class="dropdown-item" href="<?= e(url(dashboard_path((string) $authUser['role']))) ?>"><i class="bi bi-speedometer2 me-2"></i>Dashboard</a></li>
                            <li>
                                <form action="<?= e(url('auth/logout.php')) ?>" method="post" class="m-0">
                                    <?= csrf_field() ?>
                                    <button type="submit" class="dropdown-item text-danger"><i class="bi bi-box-arrow-right me-2"></i>Logout</button>
                                </form>
                            </li>
                        </ul>
                    </li>
                <?php endif; ?>
            </ul>
        </div>
    </div>
</nav>

<main class="flex-grow-1">
<?php $flashes = get_flashes(); ?>
<?php if (!empty($flashes)): ?>
    <div class="container mt-3 flash-container">
        <?php foreach ($flashes as $flash): ?>
            <?php
            $flashType = in_array($flash['type'] ?? '', ['success', 'danger', 'warning', 'info', 'primary', 'secondary'], true)
                ? $flash['type'] : 'info';
            $flashIcon = match ($flashType) {
                'success' => 'bi-check-circle-fill',
                'danger'  => 'bi-x-octagon-fill',
                'warning' => 'bi-exclamation-triangle-fill',
                default   => 'bi-info-circle-fill',
            };
            ?>
            <div class="alert alert-<?= e($flashType) ?> alert-dismissible fade show d-flex align-items-start gap-2 shadow-sm" role="alert">
                <i class="bi <?= e($flashIcon) ?> fs-5"></i>
                <div><?= e($flash['message'] ?? '') ?></div>
                <button type="button" class="btn-close" data-bs-dismiss="alert" aria-label="Tutup"></button>
            </div>
        <?php endforeach; ?>
    </div>
<?php endif; ?>
