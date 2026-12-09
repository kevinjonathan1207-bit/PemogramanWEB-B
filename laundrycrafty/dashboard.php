<?php
/**
 * LaundryCrafty - Dashboard
 */

require_once __DIR__ . '/config/app.php';
require_login();

$today = date('Y-m-d');

/* ---------- Statistik ---------- */
$jumlahPelanggan = (int) db_value('SELECT COUNT(*) FROM pelanggan');
$ringkasan       = db_one('SELECT COUNT(*) AS jumlah, COALESCE(SUM(total_harga), 0) AS pendapatan FROM transaksi');
$jumlahProses    = (int) db_value('SELECT COUNT(*) FROM transaksi WHERE status = :status', ['status' => 'Proses']);
$jumlahSiap      = (int) db_value('SELECT COUNT(*) FROM transaksi WHERE status = :status', ['status' => 'Selesai']);
$pendapatanHari  = (float) db_value('SELECT COALESCE(SUM(total_harga), 0) FROM transaksi WHERE tanggal_masuk = :tgl', ['tgl' => $today]);
$transaksiHari   = (int) db_value('SELECT COUNT(*) FROM transaksi WHERE tanggal_masuk = :tgl', ['tgl' => $today]);

/* ---------- Grafik pendapatan 7 hari terakhir ---------- */
$startDate = date('Y-m-d', strtotime('-6 days'));
$rows      = db_all(
    'SELECT tanggal_masuk AS tanggal, COUNT(*) AS jumlah, COALESCE(SUM(total_harga), 0) AS total
     FROM transaksi
     WHERE tanggal_masuk BETWEEN :mulai AND :sampai
     GROUP BY tanggal_masuk
     ORDER BY tanggal_masuk',
    ['mulai' => $startDate, 'sampai' => $today]
);

$perTanggal = [];
foreach ($rows as $row) {
    $perTanggal[$row['tanggal']] = ['total' => (float) $row['total'], 'jumlah' => (int) $row['jumlah']];
}

$chartLabels = [];
$chartValues = [];
$chartCounts = [];
$total7Hari  = 0.0;
for ($i = 6; $i >= 0; $i--) {
    $date          = date('Y-m-d', strtotime("-{$i} days"));
    $chartLabels[] = hari_singkat($date) . ', ' . date('d/m', strtotime($date));
    $chartValues[] = $perTanggal[$date]['total'] ?? 0;
    $chartCounts[] = $perTanggal[$date]['jumlah'] ?? 0;
    $total7Hari   += $perTanggal[$date]['total'] ?? 0;
}

/* ---------- Transaksi terbaru ---------- */
$transaksiTerbaru = db_all(
    'SELECT t.id_transaksi, t.tanggal_masuk, t.tanggal_selesai, t.berat, t.total_harga, t.status,
            p.nama, l.nama_layanan
     FROM transaksi t
     INNER JOIN pelanggan p ON p.id_pelanggan = t.id_pelanggan
     INNER JOIN layanan l ON l.id_layanan = t.id_layanan
     ORDER BY t.created_at DESC, t.id_transaksi DESC
     LIMIT :limit',
    ['limit' => 6]
);

$jsonFlags    = JSON_HEX_TAG | JSON_HEX_AMP | JSON_HEX_APOS | JSON_HEX_QUOT;
$pageTitle    = 'Dashboard';
$activeMenu   = 'dashboard';
$extraScripts = ['https://cdn.jsdelivr.net/npm/chart.js@4.4.1/dist/chart.umd.min.js'];

require __DIR__ . '/includes/header.php';
?>

<div class="welcome-banner mb-4">
    <div>
        <h2 class="h4 fw-bold mb-1">Halo, <?= e(current_user()['username']) ?> 👋</h2>
        <p class="mb-0 opacity-75">Hari ini ada <strong><?= $transaksiHari ?></strong> transaksi masuk dengan pendapatan <strong><?= e(rupiah($pendapatanHari)) ?></strong>.</p>
    </div>
    <a href="<?= e(url('transaksi/index.php')) ?>" class="btn btn-light fw-semibold"><i class="bi bi-plus-circle me-1"></i> Transaksi Baru</a>
</div>

<div class="row g-3 mb-4">
    <div class="col-sm-6 col-xl-3">
        <div class="card stat-card h-100">
            <div class="card-body">
                <div class="stat-icon bg-primary-subtle text-primary"><i class="bi bi-people"></i></div>
                <div>
                    <div class="stat-label">Jumlah Pelanggan</div>
                    <div class="stat-value"><?= number_format($jumlahPelanggan, 0, ',', '.') ?></div>
                    <a href="<?= e(url('pelanggan/index.php')) ?>" class="stat-link">Kelola pelanggan <i class="bi bi-arrow-right"></i></a>
                </div>
            </div>
        </div>
    </div>
    <div class="col-sm-6 col-xl-3">
        <div class="card stat-card h-100">
            <div class="card-body">
                <div class="stat-icon bg-info-subtle text-info-emphasis"><i class="bi bi-receipt"></i></div>
                <div>
                    <div class="stat-label">Total Transaksi</div>
                    <div class="stat-value"><?= number_format((int) $ringkasan['jumlah'], 0, ',', '.') ?></div>
                    <a href="<?= e(url('transaksi/index.php')) ?>" class="stat-link">Lihat transaksi <i class="bi bi-arrow-right"></i></a>
                </div>
            </div>
        </div>
    </div>
    <div class="col-sm-6 col-xl-3">
        <div class="card stat-card h-100">
            <div class="card-body">
                <div class="stat-icon bg-warning-subtle text-warning-emphasis"><i class="bi bi-arrow-repeat"></i></div>
                <div>
                    <div class="stat-label">Cucian Dalam Proses</div>
                    <div class="stat-value"><?= number_format($jumlahProses, 0, ',', '.') ?></div>
                    <span class="stat-link text-secondary"><?= $jumlahSiap ?> siap diambil</span>
                </div>
            </div>
        </div>
    </div>
    <div class="col-sm-6 col-xl-3">
        <div class="card stat-card h-100">
            <div class="card-body">
                <div class="stat-icon bg-success-subtle text-success"><i class="bi bi-cash-stack"></i></div>
                <div>
                    <div class="stat-label">Total Pendapatan</div>
                    <div class="stat-value stat-value-sm"><?= e(rupiah($ringkasan['pendapatan'])) ?></div>
                    <span class="stat-link text-secondary">Seluruh transaksi</span>
                </div>
            </div>
        </div>
    </div>
</div>

<div class="row g-3">
    <div class="col-xl-7">
        <div class="card h-100">
            <div class="card-header d-flex justify-content-between align-items-center flex-wrap gap-2">
                <div>
                    <h2 class="h6 mb-0 fw-semibold"><i class="bi bi-bar-chart-line me-1 text-primary"></i> Pendapatan 7 Hari Terakhir</h2>
                    <small class="text-secondary"><?= e(tgl_indo($startDate)) ?> &ndash; <?= e(tgl_indo($today)) ?></small>
                </div>
                <span class="badge text-bg-light border fs-6 fw-semibold"><?= e(rupiah($total7Hari)) ?></span>
            </div>
            <div class="card-body">
                <div class="chart-container">
                    <canvas id="revenueChart"
                            data-labels="<?= e(json_encode($chartLabels, $jsonFlags)) ?>"
                            data-values="<?= e(json_encode($chartValues, $jsonFlags)) ?>"
                            data-counts="<?= e(json_encode($chartCounts, $jsonFlags)) ?>"
                            aria-label="Grafik pendapatan 7 hari terakhir" role="img"></canvas>
                </div>
            </div>
        </div>
    </div>

    <div class="col-xl-5">
        <div class="card h-100">
            <div class="card-header d-flex justify-content-between align-items-center">
                <h2 class="h6 mb-0 fw-semibold"><i class="bi bi-clock-history me-1 text-primary"></i> Transaksi Terbaru</h2>
                <a href="<?= e(url('transaksi/index.php')) ?>" class="btn btn-sm btn-outline-primary">Semua</a>
            </div>
            <div class="card-body p-0">
                <?php if (!$transaksiTerbaru): ?>
                    <div class="empty-state">
                        <i class="bi bi-inbox"></i>
                        <p class="mb-0">Belum ada transaksi.</p>
                    </div>
                <?php else: ?>
                    <div class="table-responsive">
                        <table class="table table-hover align-middle mb-0">
                            <thead>
                            <tr>
                                <th>Pelanggan</th>
                                <th class="text-end">Total</th>
                                <th>Status</th>
                            </tr>
                            </thead>
                            <tbody>
                            <?php foreach ($transaksiTerbaru as $trx): ?>
                                <tr>
                                    <td>
                                        <div class="fw-semibold"><?= e($trx['nama']) ?></div>
                                        <small class="text-secondary">
                                            <?= e(kode_transaksi($trx['id_transaksi'], $trx['tanggal_masuk'])) ?> &bull;
                                            <?= e($trx['nama_layanan']) ?> &bull; <?= e(format_berat($trx['berat'])) ?>
                                        </small>
                                    </td>
                                    <td class="text-end fw-semibold text-nowrap"><?= e(rupiah($trx['total_harga'])) ?></td>
                                    <td><?= status_badge($trx['status']) ?></td>
                                </tr>
                            <?php endforeach; ?>
                            </tbody>
                        </table>
                    </div>
                <?php endif; ?>
            </div>
        </div>
    </div>
</div>

<?php require __DIR__ . '/includes/footer.php'; ?>
