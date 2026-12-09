<?php
/**
 * LaundryCrafty - Layout Header (sidebar + navbar)
 * Variabel opsional sebelum include:
 *   $pageTitle  (string) judul halaman
 *   $activeMenu (string) kunci menu aktif: dashboard|pelanggan|layanan|transaksi|laporan
 */

defined('APP_INIT') or exit('Akses langsung tidak diizinkan.');

$pageTitle  = $pageTitle ?? 'Dashboard';
$activeMenu = $activeMenu ?? '';
$authUser   = current_user();

$menuItems = [
    ['key' => 'dashboard', 'label' => 'Dashboard', 'icon' => 'bi-speedometer2', 'url' => 'dashboard.php', 'roles' => ['admin', 'kasir']],
    ['key' => 'pelanggan', 'label' => 'Pelanggan', 'icon' => 'bi-people', 'url' => 'pelanggan/index.php', 'roles' => ['admin', 'kasir']],
    ['key' => 'transaksi', 'label' => 'Transaksi', 'icon' => 'bi-receipt', 'url' => 'transaksi/index.php', 'roles' => ['admin', 'kasir']],
    ['key' => 'layanan', 'label' => 'Layanan & Harga', 'icon' => 'bi-tags', 'url' => 'layanan/index.php', 'roles' => ['admin']],
    ['key' => 'laporan', 'label' => 'Laporan Keuangan', 'icon' => 'bi-graph-up-arrow', 'url' => 'laporan/index.php', 'roles' => ['admin']],
];
?>
<!DOCTYPE html>
<html lang="id">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title><?= e($pageTitle) ?> | <?= e(APP_NAME) ?></title>
    <link rel="icon" href="data:image/svg+xml,%3Csvg xmlns='http://www.w3.org/2000/svg' viewBox='0 0 16 16'%3E%3Ccircle cx='8' cy='8' r='8' fill='%230d6efd'/%3E%3Ccircle cx='8' cy='8.5' r='4' fill='%23fff'/%3E%3C/svg%3E">
    <link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/bootstrap@5.3.3/dist/css/bootstrap.min.css">
    <link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/bootstrap-icons@1.11.3/font/bootstrap-icons.min.css">
    <link rel="stylesheet" href="<?= e(asset('css/style.css')) ?>">
</head>
<body class="app-body">
<div class="app-wrapper">

    <!-- Sidebar: statis di layar besar, offcanvas di layar kecil -->
    <aside class="offcanvas-lg offcanvas-start app-sidebar d-print-none" tabindex="-1" id="sidebarMenu" aria-labelledby="sidebarLabel">
        <div class="offcanvas-header border-bottom border-light border-opacity-10">
            <span class="sidebar-brand" id="sidebarLabel"><i class="bi bi-droplet-half"></i> <?= e(APP_NAME) ?></span>
            <button type="button" class="btn-close btn-close-white" data-bs-dismiss="offcanvas" data-bs-target="#sidebarMenu" aria-label="Tutup"></button>
        </div>
        <div class="offcanvas-body d-flex flex-column p-0">
            <a href="<?= e(url('dashboard.php')) ?>" class="sidebar-brand d-none d-lg-flex">
                <span class="brand-icon"><i class="bi bi-droplet-half"></i></span>
                <span>
                    <span class="d-block"><?= e(APP_NAME) ?></span>
                    <small class="brand-tagline">Manajemen Laundry</small>
                </span>
            </a>

            <div class="sidebar-section-label">Menu Utama</div>
            <nav class="nav flex-column sidebar-nav">
                <?php foreach ($menuItems as $item): ?>
                    <?php if ($authUser && in_array($authUser['role'], $item['roles'], true)): ?>
                        <a class="nav-link<?= $activeMenu === $item['key'] ? ' active' : '' ?>" href="<?= e(url($item['url'])) ?>"<?= $activeMenu === $item['key'] ? ' aria-current="page"' : '' ?>>
                            <i class="bi <?= e($item['icon']) ?>"></i>
                            <span><?= e($item['label']) ?></span>
                            <?php if ($item['roles'] === ['admin']): ?>
                                <span class="badge bg-light bg-opacity-10 text-light ms-auto fw-normal">Admin</span>
                            <?php endif; ?>
                        </a>
                    <?php endif; ?>
                <?php endforeach; ?>
            </nav>

            <?php if ($authUser): ?>
                <div class="sidebar-user mt-auto">
                    <div class="d-flex align-items-center gap-2">
                        <span class="avatar"><?= e(mb_strtoupper(mb_substr($authUser['username'], 0, 1))) ?></span>
                        <div class="lh-sm overflow-hidden">
                            <div class="fw-semibold text-truncate"><?= e($authUser['username']) ?></div>
                            <small class="text-light text-opacity-75 text-capitalize"><?= e($authUser['role']) ?></small>
                        </div>
                    </div>
                    <form method="post" action="<?= e(url('auth/logout.php')) ?>" class="mt-3" data-confirm="Yakin ingin keluar dari aplikasi?">
                        <?= csrf_field() ?>
                        <button type="submit" class="btn btn-sm btn-outline-light w-100"><i class="bi bi-box-arrow-right me-1"></i> Logout</button>
                    </form>
                </div>
            <?php endif; ?>
        </div>
    </aside>

    <div class="app-main">
        <!-- Topbar -->
        <nav class="navbar app-topbar sticky-top d-print-none">
            <div class="container-fluid px-3 px-lg-4">
                <div class="d-flex align-items-center gap-2">
                    <button class="btn btn-light border d-lg-none" type="button" data-bs-toggle="offcanvas" data-bs-target="#sidebarMenu" aria-controls="sidebarMenu" aria-label="Buka menu">
                        <i class="bi bi-list"></i>
                    </button>
                    <div>
                        <h1 class="h5 mb-0 fw-semibold"><?= e($pageTitle) ?></h1>
                        <small class="text-secondary d-none d-sm-block"><?= e(tgl_indo(date('Y-m-d'), true)) ?></small>
                    </div>
                </div>

                <?php if ($authUser): ?>
                    <div class="dropdown">
                        <button class="btn btn-light border dropdown-toggle d-flex align-items-center gap-2" type="button" data-bs-toggle="dropdown" aria-expanded="false">
                            <span class="avatar avatar-sm"><?= e(mb_strtoupper(mb_substr($authUser['username'], 0, 1))) ?></span>
                            <span class="d-none d-sm-inline"><?= e($authUser['username']) ?></span>
                            <span class="badge <?= $authUser['role'] === 'admin' ? 'text-bg-primary' : 'text-bg-secondary' ?> text-capitalize"><?= e($authUser['role']) ?></span>
                        </button>
                        <ul class="dropdown-menu dropdown-menu-end shadow-sm">
                            <li><h6 class="dropdown-header">Masuk sebagai <?= e($authUser['username']) ?></h6></li>
                            <li><hr class="dropdown-divider"></li>
                            <li>
                                <form method="post" action="<?= e(url('auth/logout.php')) ?>" data-confirm="Yakin ingin keluar dari aplikasi?">
                                    <?= csrf_field() ?>
                                    <button type="submit" class="dropdown-item text-danger"><i class="bi bi-box-arrow-right me-2"></i>Logout</button>
                                </form>
                            </li>
                        </ul>
                    </div>
                <?php endif; ?>
            </div>
        </nav>

        <main class="app-content">
            <div class="flash-container d-print-none">
                <?= render_flashes() ?>
            </div>
