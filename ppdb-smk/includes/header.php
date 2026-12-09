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

<nav class="navbar navbar-expand-xl navbar-dark navbar-ppdb sticky-top">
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
            <ul class="navbar-nav me-auto ms-xl-4 mb-2 mb-xl-0">
                <?php
                $role = $authUser['role'] ?? null;

                /** Cetak satu item menu. */
                $menuItem = static function (string $path, string $icon, string $label): string {
                    return '<li class="nav-item"><a class="nav-link ' . nav_active($path) . '" href="' . e(url($path)) . '">'
                        . '<i class="bi ' . e($icon) . ' me-1"></i>' . e($label) . '</a></li>';
                };

                /** Cetak dropdown berisi beberapa menu; aktif bila salah satu anaknya aktif. */
                $menuDropdown = static function (string $icon, string $label, array $items): string {
                    $active = '';
                    $html   = '';
                    foreach ($items as [$path, $itemIcon, $itemLabel]) {
                        $isActive = nav_active($path);
                        if ($isActive !== '') {
                            $active = 'active';
                        }
                        $html .= '<li><a class="dropdown-item ' . $isActive . '" href="' . e(url($path)) . '">'
                            . '<i class="bi ' . e($itemIcon) . ' me-2"></i>' . e($itemLabel) . '</a></li>';
                    }
                    return '<li class="nav-item dropdown"><a class="nav-link dropdown-toggle ' . $active . '" href="#" role="button" '
                        . 'data-bs-toggle="dropdown" aria-expanded="false"><i class="bi ' . e($icon) . ' me-1"></i>' . e($label) . '</a>'
                        . '<ul class="dropdown-menu shadow-sm border-0">' . $html . '</ul></li>';
                };
                ?>
                <?php if ($authUser === null): ?>
                    <li class="nav-item"><a class="nav-link" href="<?= e(url('index.php')) ?>#info">Informasi</a></li>
                    <li class="nav-item"><a class="nav-link" href="<?= e(url('index.php')) ?>#jurusan">Jurusan</a></li>
                    <li class="nav-item"><a class="nav-link" href="<?= e(url('index.php')) ?>#alur">Alur Pendaftaran</a></li>
                <?php elseif ($role === 'admin'): ?>
                    <?= $menuItem('admin/dashboard.php', 'bi-speedometer2', 'Dashboard') ?>
                    <?= $menuItem('admin/jurusan.php', 'bi-diagram-3', 'Jurusan') ?>
                    <?= $menuItem('admin/siswa.php', 'bi-people', 'Data Siswa') ?>
                    <?= $menuDropdown('bi-clipboard-check', 'Pendaftaran', [
                        ['staf/pendaftar.php', 'bi-person-lines-fill', 'Data Pendaftar'],
                        ['admin/verifikasi.php', 'bi-patch-check', 'Verifikasi'],
                        ['admin/berkas.php', 'bi-folder2-open', 'Berkas'],
                        ['admin/seleksi.php', 'bi-trophy', 'Seleksi'],
                    ]) ?>
                    <?= $menuDropdown('bi-file-earmark-bar-graph', 'Laporan', [
                        ['admin/laporan.php', 'bi-table', 'Laporan Rekap & CSV'],
                        ['admin/laporan_pdf.php', 'bi-file-earmark-pdf', 'Laporan PDF'],
                    ]) ?>
                    <?= $menuDropdown('bi-shield-lock', 'Pengguna', [
                        ['admin/users.php', 'bi-person-gear', 'Pengguna'],
                        ['admin/logs.php', 'bi-journal-text', 'Log Aktivitas'],
                    ]) ?>
                <?php elseif ($role === 'panitia'): ?>
                    <?= $menuItem('staf/pendaftar.php', 'bi-person-lines-fill', 'Data Pendaftar') ?>
                    <?= $menuItem('admin/laporan.php', 'bi-file-earmark-bar-graph', 'Laporan') ?>
                    <?= $menuItem('admin/laporan_pdf.php', 'bi-file-earmark-pdf', 'Laporan PDF') ?>
                <?php elseif ($role === 'verifikator'): ?>
                    <?= $menuItem('staf/pendaftar.php', 'bi-person-lines-fill', 'Data Pendaftar') ?>
                    <?= $menuItem('admin/berkas.php', 'bi-folder2-open', 'Berkas') ?>
                <?php else: ?>
                    <?= $menuItem('siswa/dashboard.php', 'bi-house-door', 'Dashboard') ?>
                    <?= $menuItem('siswa/biodata.php', 'bi-person-vcard', 'Biodata') ?>
                    <?= $menuItem('siswa/pendaftaran.php', 'bi-pencil-square', 'Pendaftaran') ?>
                    <?= $menuItem('siswa/upload_berkas.php', 'bi-cloud-arrow-up', 'Upload Berkas') ?>
                    <?= $menuItem('siswa/status.php', 'bi-megaphone', 'Status') ?>
                <?php endif; ?>
            </ul>

            <ul class="navbar-nav ms-auto align-items-xl-center gap-xl-2">
                <?php if ($authUser === null): ?>
                    <li class="nav-item"><a class="nav-link <?= nav_active('auth/login.php') ?>" href="<?= e(url('auth/login.php')) ?>"><i class="bi bi-box-arrow-in-right me-1"></i>Login</a></li>
                    <li class="nav-item"><a class="btn btn-light btn-sm fw-semibold px-3" href="<?= e(url('auth/register.php')) ?>">Daftar Akun</a></li>
                <?php else: ?>
                    <li class="nav-item dropdown">
                        <a class="nav-link dropdown-toggle d-flex align-items-center gap-2" href="#" role="button"
                           data-bs-toggle="dropdown" aria-expanded="false">
                            <span class="avatar-circle"><?= e(mb_strtoupper(mb_substr((string) $authUser['nama'], 0, 1))) ?></span>
                            <span class="d-xl-none d-xxl-inline"><?= e($authUser['nama']) ?></span>
                        </a>
                        <ul class="dropdown-menu dropdown-menu-end shadow-sm border-0">
                            <li class="px-3 py-2">
                                <div class="fw-semibold"><?= e($authUser['nama']) ?></div>
                                <small class="text-muted"><?= e($authUser['email']) ?></small><br>
                                <span class="mt-1 d-inline-block"><?= role_badge($authUser['role']) ?></span>
                            </li>
                            <li><hr class="dropdown-divider"></li>
                            <li><a class="dropdown-item" href="<?= e(url(halaman_awal((string) $authUser['role']))) ?>"><i class="bi bi-house-door me-2"></i>Halaman Awal</a></li>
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
