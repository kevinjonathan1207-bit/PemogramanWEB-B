<?php
/**
 * LaundryCrafty - Laporan Keuangan (KHUSUS ADMIN)
 * Filter: Harian, Mingguan, Bulanan, atau rentang tanggal kustom.
 * Fitur : ringkasan, rincian transaksi, cetak (window.print) & export CSV.
 */

require_once __DIR__ . '/../config/app.php';
require_role('admin');

/* ---------- Tentukan periode ---------- */
$periodeList = [
    'harian'   => 'Harian (Hari Ini)',
    'mingguan' => 'Mingguan (Minggu Ini)',
    'bulanan'  => 'Bulanan (Bulan Ini)',
    'kustom'   => 'Rentang Tanggal',
];

$periode = query('periode', 'bulanan');
if (!array_key_exists($periode, $periodeList)) {
    $periode = 'bulanan';
}

$today      = date('Y-m-d');
$filterNote = '';

switch ($periode) {
    case 'harian':
        $dari    = $today;
        $sampai  = $today;
        break;
    case 'mingguan':
        $dari    = date('Y-m-d', strtotime('monday this week'));
        $sampai  = date('Y-m-d', strtotime('sunday this week'));
        break;
    case 'kustom':
        $dari    = query('tanggal_dari');
        $sampai  = query('tanggal_sampai');
        if (!valid_date($dari) || !valid_date($sampai)) {
            $filterNote = 'Rentang tanggal tidak valid. Menampilkan laporan bulan ini.';
            $periode    = 'bulanan';
        } elseif ($dari > $sampai) {
            $filterNote = '"Tanggal dari" tidak boleh lebih besar dari "tanggal sampai". Menampilkan laporan bulan ini.';
            $periode    = 'bulanan';
        }
        break;
}

if ($periode === 'bulanan') {
    $dari   = date('Y-m-01');
    $sampai = date('Y-m-t');
}

$statusFilter = query('status');
if ($statusFilter !== '' && !in_array($statusFilter, STATUS_LIST, true)) {
    $statusFilter = '';
}

/* ---------- Query laporan ---------- */
$where  = 'WHERE t.tanggal_masuk BETWEEN :dari AND :sampai';
$params = ['dari' => $dari, 'sampai' => $sampai];
if ($statusFilter !== '') {
    $where           .= ' AND t.status = :status';
    $params['status'] = $statusFilter;
}

$from = 'FROM transaksi t
         INNER JOIN pelanggan p ON p.id_pelanggan = t.id_pelanggan
         INNER JOIN layanan l ON l.id_layanan = t.id_layanan';

$rincian = db_all(
    "SELECT t.id_transaksi, t.tanggal_masuk, t.tanggal_selesai, t.berat, t.total_harga, t.status,
            p.nama, p.no_hp, l.nama_layanan
     {$from}
     {$where}
     ORDER BY t.tanggal_masuk ASC, t.id_transaksi ASC",
    $params
);

$ringkasan = db_one(
    "SELECT COUNT(*) AS jumlah, COALESCE(SUM(t.total_harga), 0) AS pendapatan, COALESCE(SUM(t.berat), 0) AS berat
     {$from}
     {$where}",
    $params
);

$perLayanan = db_all(
    "SELECT l.nama_layanan, COUNT(*) AS jumlah, COALESCE(SUM(t.berat), 0) AS berat, COALESCE(SUM(t.total_harga), 0) AS pendapatan
     {$from}
     {$where}
     GROUP BY l.id_layanan, l.nama_layanan
     ORDER BY pendapatan DESC",
    $params
);

$perStatus = array_fill_keys(STATUS_LIST, 0);
foreach (db_all("SELECT t.status, COUNT(*) AS jumlah {$from} {$where} GROUP BY t.status", $params) as $row) {
    $perStatus[$row['status']] = (int) $row['jumlah'];
}

$jumlahTrx  = (int) $ringkasan['jumlah'];
$pendapatan = (float) $ringkasan['pendapatan'];
$totalBerat = (float) $ringkasan['berat'];
$rataRata   = $jumlahTrx > 0 ? $pendapatan / $jumlahTrx : 0;
$labelPeriode = $dari === $sampai ? tgl_indo($dari, true) : tgl_indo($dari, true) . ' s/d ' . tgl_indo($sampai, true);

$queryParams = ['periode' => $periode];
if ($periode === 'kustom') {
    $queryParams['tanggal_dari']   = $dari;
    $queryParams['tanggal_sampai'] = $sampai;
}
if ($statusFilter !== '') {
    $queryParams['status'] = $statusFilter;
}

/* ---------- Export CSV ---------- */
if (query('export') === 'csv') {
    $filename = 'laporan_laundrycrafty_' . str_replace('-', '', $dari) . '_' . str_replace('-', '', $sampai) . '.csv';

    header('Content-Type: text/csv; charset=UTF-8');
    header('Content-Disposition: attachment; filename="' . $filename . '"');
    header('Cache-Control: no-store, no-cache, must-revalidate');
    header('Pragma: no-cache');

    $out = fopen('php://output', 'w');
    fwrite($out, "\xEF\xBB\xBF"); // BOM agar Excel membaca UTF-8
    $sep = ';';                   // pemisah kolom untuk Excel berbahasa Indonesia
    $put = static function (array $fields) use ($out, $sep): void {
        fputcsv($out, $fields, $sep, '"', '');
    };

    $put(['Laporan Keuangan ' . APP_NAME]);
    $put(['Periode', $labelPeriode]);
    $put(['Status', $statusFilter !== '' ? $statusFilter : 'Semua']);
    $put(['Dicetak', date('d-m-Y H:i') . ' oleh ' . current_user()['username']]);
    $put([]);
    $put(['No', 'Kode Transaksi', 'Tanggal Masuk', 'Tanggal Selesai', 'Pelanggan', 'No HP', 'Layanan', 'Berat (kg)', 'Total Harga (Rp)', 'Status']);

    foreach ($rincian as $i => $row) {
        $put([
            $i + 1,
            kode_transaksi($row['id_transaksi'], $row['tanggal_masuk']),
            date('d-m-Y', strtotime($row['tanggal_masuk'])),
            date('d-m-Y', strtotime($row['tanggal_selesai'])),
            csv_safe($row['nama']),
            '="' . preg_replace('/[^0-9+]/', '', $row['no_hp']) . '"', // tetap teks agar angka 0 di depan tidak hilang
            csv_safe($row['nama_layanan']),
            number_format((float) $row['berat'], 2, ',', ''),
            number_format((float) $row['total_harga'], 2, ',', ''),
            $row['status'],
        ]);
    }

    $put([]);
    $put(['', '', '', '', '', '', 'TOTAL', number_format($totalBerat, 2, ',', ''), number_format($pendapatan, 2, ',', ''), $jumlahTrx . ' transaksi']);
    fclose($out);
    exit;
}

$pageTitle  = 'Laporan Keuangan';
$activeMenu = 'laporan';
require __DIR__ . '/../includes/header.php';
?>

<!-- Filter -->
<div class="card mb-4 d-print-none">
    <div class="card-header">
        <h2 class="h6 mb-0 fw-semibold"><i class="bi bi-funnel me-1 text-primary"></i> Filter Laporan</h2>
    </div>
    <div class="card-body">
        <?php if ($filterNote !== ''): ?>
            <div class="alert alert-warning py-2"><i class="bi bi-exclamation-triangle me-1"></i><?= e($filterNote) ?></div>
        <?php endif; ?>

        <div class="d-flex flex-wrap gap-2 mb-3">
            <?php foreach (['harian' => 'bi-calendar-day', 'mingguan' => 'bi-calendar-week', 'bulanan' => 'bi-calendar-month'] as $key => $icon): ?>
                <?php $quick = ['periode' => $key] + ($statusFilter !== '' ? ['status' => $statusFilter] : []); ?>
                <a href="<?= e(url('laporan/index.php?' . http_build_query($quick))) ?>"
                   class="btn btn-sm <?= $periode === $key ? 'btn-primary' : 'btn-outline-primary' ?>">
                    <i class="bi <?= $icon ?> me-1"></i><?= e(explode(' ', $periodeList[$key])[0]) ?>
                </a>
            <?php endforeach; ?>
        </div>

        <form method="get" action="<?= e(url('laporan/index.php')) ?>" class="row g-3 align-items-end needs-validation" id="formLaporan" novalidate>
            <div class="col-sm-6 col-lg-3">
                <label for="periode" class="form-label">Periode</label>
                <select class="form-select" id="periode" name="periode">
                    <?php foreach ($periodeList as $key => $label): ?>
                        <option value="<?= e($key) ?>" <?= $periode === $key ? 'selected' : '' ?>><?= e($label) ?></option>
                    <?php endforeach; ?>
                </select>
            </div>
            <div class="col-sm-6 col-lg-2 custom-range">
                <label for="tanggal_dari" class="form-label">Tanggal Dari</label>
                <input type="date" class="form-control" id="tanggal_dari" name="tanggal_dari" value="<?= e($dari) ?>" required>
                <div class="invalid-feedback">Wajib diisi.</div>
            </div>
            <div class="col-sm-6 col-lg-2 custom-range">
                <label for="tanggal_sampai" class="form-label">Tanggal Sampai</label>
                <input type="date" class="form-control" id="tanggal_sampai" name="tanggal_sampai" value="<?= e($sampai) ?>"
                       min="<?= e($dari) ?>" data-min-from="tanggal_dari" required>
                <div class="invalid-feedback">Tidak boleh sebelum tanggal dari.</div>
            </div>
            <div class="col-sm-6 col-lg-2">
                <label for="status" class="form-label">Status</label>
                <select class="form-select" id="status" name="status">
                    <option value="">Semua status</option>
                    <?php foreach (STATUS_LIST as $st): ?>
                        <option value="<?= e($st) ?>" <?= $statusFilter === $st ? 'selected' : '' ?>><?= e($st) ?></option>
                    <?php endforeach; ?>
                </select>
            </div>
            <div class="col-lg-3 d-flex flex-wrap gap-2">
                <button type="submit" class="btn btn-primary"><i class="bi bi-search me-1"></i> Tampilkan</button>
                <button type="button" class="btn btn-outline-secondary" data-action="print"><i class="bi bi-printer me-1"></i> Cetak</button>
                <a href="<?= e(url('laporan/index.php?' . http_build_query($queryParams + ['export' => 'csv']))) ?>" class="btn btn-outline-success">
                    <i class="bi bi-filetype-csv me-1"></i> CSV
                </a>
            </div>
        </form>
    </div>
</div>

<!-- Kop laporan (tampil saat dicetak) -->
<div class="print-header d-none d-print-block">
    <h1><?= e(APP_NAME) ?></h1>
    <p><?= e(APP_ADDRESS) ?> &bull; Telp. <?= e(APP_PHONE) ?></p>
    <h2>LAPORAN KEUANGAN</h2>
    <p>Periode: <?= e($labelPeriode) ?><?= $statusFilter !== '' ? ' &bull; Status: ' . e($statusFilter) : '' ?></p>
</div>

<div class="d-flex justify-content-between align-items-center flex-wrap gap-2 mb-3 d-print-none">
    <div>
        <span class="text-secondary">Periode:</span>
        <strong><?= e($labelPeriode) ?></strong>
        <?php if ($statusFilter !== ''): ?>
            <span class="ms-2"><?= status_badge($statusFilter) ?></span>
        <?php endif; ?>
    </div>
    <small class="text-secondary">Berdasarkan tanggal masuk transaksi</small>
</div>

<!-- Ringkasan -->
<div class="row g-3 mb-4 report-summary">
    <div class="col-6 col-xl-3">
        <div class="card stat-card h-100">
            <div class="card-body">
                <div class="stat-icon bg-info-subtle text-info-emphasis"><i class="bi bi-receipt"></i></div>
                <div>
                    <div class="stat-label">Total Transaksi</div>
                    <div class="stat-value"><?= number_format($jumlahTrx, 0, ',', '.') ?></div>
                </div>
            </div>
        </div>
    </div>
    <div class="col-6 col-xl-3">
        <div class="card stat-card h-100">
            <div class="card-body">
                <div class="stat-icon bg-success-subtle text-success"><i class="bi bi-cash-stack"></i></div>
                <div>
                    <div class="stat-label">Total Pendapatan</div>
                    <div class="stat-value stat-value-sm"><?= e(rupiah($pendapatan)) ?></div>
                </div>
            </div>
        </div>
    </div>
    <div class="col-6 col-xl-3">
        <div class="card stat-card h-100">
            <div class="card-body">
                <div class="stat-icon bg-primary-subtle text-primary"><i class="bi bi-basket"></i></div>
                <div>
                    <div class="stat-label">Total Berat</div>
                    <div class="stat-value stat-value-sm"><?= e(format_berat($totalBerat)) ?></div>
                </div>
            </div>
        </div>
    </div>
    <div class="col-6 col-xl-3">
        <div class="card stat-card h-100">
            <div class="card-body">
                <div class="stat-icon bg-warning-subtle text-warning-emphasis"><i class="bi bi-calculator"></i></div>
                <div>
                    <div class="stat-label">Rata-rata / Transaksi</div>
                    <div class="stat-value stat-value-sm"><?= e(rupiah(round($rataRata))) ?></div>
                </div>
            </div>
        </div>
    </div>
</div>

<div class="row g-3 mb-4">
    <div class="col-lg-7">
        <div class="card h-100">
            <div class="card-header">
                <h2 class="h6 mb-0 fw-semibold"><i class="bi bi-tags me-1 text-primary"></i> Ringkasan per Layanan</h2>
            </div>
            <div class="card-body p-0">
                <div class="table-responsive">
                    <table class="table table-sm align-middle mb-0">
                        <thead>
                        <tr>
                            <th>Layanan</th>
                            <th class="text-center">Transaksi</th>
                            <th class="text-end">Berat</th>
                            <th class="text-end">Pendapatan</th>
                        </tr>
                        </thead>
                        <tbody>
                        <?php if (!$perLayanan): ?>
                            <tr><td colspan="4" class="text-center text-secondary py-3">Tidak ada data.</td></tr>
                        <?php else: ?>
                            <?php foreach ($perLayanan as $row): ?>
                                <tr>
                                    <td><?= e($row['nama_layanan']) ?></td>
                                    <td class="text-center"><?= (int) $row['jumlah'] ?></td>
                                    <td class="text-end text-nowrap"><?= e(format_berat($row['berat'])) ?></td>
                                    <td class="text-end text-nowrap fw-semibold"><?= e(rupiah($row['pendapatan'])) ?></td>
                                </tr>
                            <?php endforeach; ?>
                        <?php endif; ?>
                        </tbody>
                    </table>
                </div>
            </div>
        </div>
    </div>
    <div class="col-lg-5">
        <div class="card h-100">
            <div class="card-header">
                <h2 class="h6 mb-0 fw-semibold"><i class="bi bi-pie-chart me-1 text-primary"></i> Ringkasan per Status</h2>
            </div>
            <div class="card-body">
                <?php foreach ($perStatus as $st => $jml): ?>
                    <?php $persen = $jumlahTrx > 0 ? round($jml / $jumlahTrx * 100) : 0; ?>
                    <div class="mb-3">
                        <div class="d-flex justify-content-between small mb-1">
                            <span><?= status_badge($st) ?></span>
                            <span class="fw-semibold"><?= $jml ?> (<?= $persen ?>%)</span>
                        </div>
                        <div class="progress" role="progressbar" aria-valuenow="<?= $persen ?>" aria-valuemin="0" aria-valuemax="100" style="height:8px">
                            <div class="progress-bar <?= $st === 'Proses' ? 'bg-warning' : ($st === 'Selesai' ? 'bg-info' : 'bg-success') ?>" style="width: <?= $persen ?>%"></div>
                        </div>
                    </div>
                <?php endforeach; ?>
            </div>
        </div>
    </div>
</div>

<!-- Rincian transaksi -->
<div class="card">
    <div class="card-header d-flex justify-content-between align-items-center">
        <h2 class="h6 mb-0 fw-semibold"><i class="bi bi-table me-1 text-primary"></i> Rincian Transaksi</h2>
        <span class="badge text-bg-light border"><?= $jumlahTrx ?> data</span>
    </div>
    <div class="card-body p-0">
        <div class="table-responsive">
            <table class="table table-striped table-hover align-middle mb-0 report-table">
                <thead>
                <tr>
                    <th class="text-center">No</th>
                    <th>Kode</th>
                    <th>Tgl. Masuk</th>
                    <th>Tgl. Selesai</th>
                    <th>Pelanggan</th>
                    <th>Layanan</th>
                    <th class="text-end">Berat</th>
                    <th class="text-end">Total</th>
                    <th>Status</th>
                </tr>
                </thead>
                <tbody>
                <?php if (!$rincian): ?>
                    <tr><td colspan="9" class="text-center text-secondary py-4"><i class="bi bi-inbox me-1"></i>Tidak ada transaksi pada periode ini.</td></tr>
                <?php else: ?>
                    <?php foreach ($rincian as $i => $row): ?>
                        <tr>
                            <td class="text-center"><?= $i + 1 ?></td>
                            <td class="text-nowrap font-monospace small"><?= e(kode_transaksi($row['id_transaksi'], $row['tanggal_masuk'])) ?></td>
                            <td class="text-nowrap"><?= e(tgl_indo($row['tanggal_masuk'])) ?></td>
                            <td class="text-nowrap"><?= e(tgl_indo($row['tanggal_selesai'])) ?></td>
                            <td><?= e($row['nama']) ?></td>
                            <td><?= e($row['nama_layanan']) ?></td>
                            <td class="text-end text-nowrap"><?= e(format_berat($row['berat'])) ?></td>
                            <td class="text-end text-nowrap"><?= e(rupiah($row['total_harga'])) ?></td>
                            <td class="text-nowrap"><?= e($row['status']) ?></td>
                        </tr>
                    <?php endforeach; ?>
                <?php endif; ?>
                </tbody>
                <?php if ($rincian): ?>
                    <tfoot>
                    <tr class="fw-bold">
                        <td colspan="6" class="text-end">TOTAL</td>
                        <td class="text-end text-nowrap"><?= e(format_berat($totalBerat)) ?></td>
                        <td class="text-end text-nowrap"><?= e(rupiah($pendapatan)) ?></td>
                        <td></td>
                    </tr>
                    </tfoot>
                <?php endif; ?>
            </table>
        </div>
    </div>
</div>

<div class="print-signature d-none d-print-flex">
    <div>
        <p>Dicetak: <?= e(tgl_indo(date('Y-m-d'), true)) ?> <?= date('H:i') ?></p>
        <p class="sign-space">Mengetahui,</p>
        <p class="fw-bold"><?= e(current_user()['username']) ?></p>
    </div>
</div>

<?php require __DIR__ . '/../includes/footer.php'; ?>
