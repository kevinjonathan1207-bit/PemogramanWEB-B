<?php
declare(strict_types=1);
require_once __DIR__ . '/../config/app.php';

// Admin & panitia (panitia hanya membaca dan mengekspor laporan)
require_role(['admin', 'panitia']);

// ------------------------------------------------------------
// Filter
// ------------------------------------------------------------
$filterJurusan = (int) ($_GET['jurusan'] ?? 0);
$filterStatus  = get_str('status'); // status verifikasi
$filterHasil   = get_str('hasil');  // hasil seleksi

$where  = ['1 = 1'];
$params = [];
if ($filterJurusan > 0) {
    $where[]            = 'p.jurusan_id = :jurusan';
    $params[':jurusan'] = $filterJurusan;
}
if (in_array($filterStatus, STATUS_VERIFIKASI, true)) {
    $where[]           = 'p.status_verifikasi = :status';
    $params[':status'] = $filterStatus;
} else {
    $filterStatus = '';
}
if (in_array($filterHasil, HASIL_SELEKSI, true)) {
    $where[]          = 'p.hasil_seleksi = :hasil';
    $params[':hasil'] = $filterHasil;
} else {
    $filterHasil = '';
}

$stmt = $pdo->prepare(
    "SELECT p.id, p.no_pendaftaran, p.tanggal_daftar, p.status_verifikasi, p.hasil_seleksi, p.catatan_admin,
            s.nisn, s.nama_lengkap, s.jenis_kelamin, s.tempat_lahir, s.tanggal_lahir, s.alamat, s.asal_sekolah, s.no_hp,
            u.email, j.kode AS kode_jurusan, j.nama_jurusan,
            (SELECT COUNT(*) FROM berkas b WHERE b.pendaftaran_id = p.id) AS jumlah_berkas
     FROM pendaftaran p
     JOIN siswa s ON s.id = p.siswa_id
     JOIN users u ON u.id = s.user_id
     JOIN jurusan j ON j.id = p.jurusan_id
     WHERE " . implode(' AND ', $where) . "
     ORDER BY j.kode ASC, p.no_pendaftaran ASC"
);
$stmt->execute($params);
$rows = $stmt->fetchAll();

// ------------------------------------------------------------
// Export CSV (harus sebelum output HTML apa pun)
// ------------------------------------------------------------
if (get_str('export') === 'csv') {
    catat_log($pdo, current_user_id(), 'Ekspor CSV', 'Mengekspor laporan pendaftaran (' . count($rows) . ' data).');

    $filename = 'laporan-ppdb-' . date('Ymd-His') . '.csv';

    header('Content-Type: text/csv; charset=UTF-8');
    header('Content-Disposition: attachment; filename="' . $filename . '"');
    header('Cache-Control: no-store, no-cache, must-revalidate');
    header('Pragma: no-cache');

    $out = fopen('php://output', 'w');
    // BOM UTF-8 agar karakter terbaca benar di Microsoft Excel
    fwrite($out, "\xEF\xBB\xBF");

    $delimiter = ';'; // Excel dengan pengaturan regional Indonesia memakai titik koma
    fputcsv($out, [
        'No', 'No. Pendaftaran', 'Tanggal Daftar', 'NISN', 'Nama Lengkap', 'Jenis Kelamin', 'Tempat Lahir', 'Tanggal Lahir',
        'Alamat', 'Asal Sekolah', 'No. HP', 'Email', 'Kode Jurusan', 'Nama Jurusan', 'Jumlah Berkas',
        'Status Verifikasi', 'Hasil Seleksi', 'Catatan Admin',
    ], $delimiter, '"', '\\');

    foreach ($rows as $i => $r) {
        // NISN & No. HP hanya berisi angka (sudah divalidasi), ditulis sebagai ="..." agar nol di depan
        // tidak hilang di Excel. Kolom lain dilindungi csv_safe() dari formula injection.
        fputcsv($out, [
            $i + 1,
            csv_safe($r['no_pendaftaran']),
            date('d/m/Y H:i', (int) strtotime((string) $r['tanggal_daftar'])),
            '="' . preg_replace('/\D/', '', (string) $r['nisn']) . '"',
            csv_safe($r['nama_lengkap']),
            csv_safe($r['jenis_kelamin']),
            csv_safe($r['tempat_lahir']),
            date('d/m/Y', (int) strtotime((string) $r['tanggal_lahir'])),
            csv_safe(preg_replace('/\s+/', ' ', (string) $r['alamat'])),
            csv_safe($r['asal_sekolah']),
            '="' . preg_replace('/[^\d+]/', '', (string) $r['no_hp']) . '"',
            csv_safe($r['email']),
            csv_safe($r['kode_jurusan']),
            csv_safe($r['nama_jurusan']),
            $r['jumlah_berkas'] . '/' . count(JENIS_BERKAS),
            csv_safe($r['status_verifikasi']),
            csv_safe($r['hasil_seleksi']),
            csv_safe(preg_replace('/\s+/', ' ', (string) ($r['catatan_admin'] ?? ''))),
        ], $delimiter, '"', '\\');
    }

    fclose($out);
    exit;
}

// ------------------------------------------------------------
// Ringkasan sesuai filter
// ------------------------------------------------------------
$ringkasan = [
    'total'        => count($rows),
    'menunggu'     => 0,
    'diverifikasi' => 0,
    'diterima'     => 0,
    'ditolak'      => 0,
    'laki'         => 0,
    'perempuan'    => 0,
];
foreach ($rows as $r) {
    if ($r['status_verifikasi'] === 'Menunggu') {
        $ringkasan['menunggu']++;
    }
    if ($r['status_verifikasi'] === 'Diverifikasi') {
        $ringkasan['diverifikasi']++;
    }
    if ($r['hasil_seleksi'] === 'Diterima') {
        $ringkasan['diterima']++;
    }
    if ($r['hasil_seleksi'] === 'Ditolak' || $r['status_verifikasi'] === 'Ditolak') {
        $ringkasan['ditolak']++;
    }
    if ($r['jenis_kelamin'] === 'Laki-laki') {
        $ringkasan['laki']++;
    } else {
        $ringkasan['perempuan']++;
    }
}

$jurusanOptions = $pdo->query('SELECT id, kode, nama_jurusan FROM jurusan ORDER BY kode')->fetchAll();
$namaJurusanFilter = 'Semua Jurusan';
foreach ($jurusanOptions as $jo) {
    if ((int) $jo['id'] === $filterJurusan) {
        $namaJurusanFilter = $jo['kode'] . ' - ' . $jo['nama_jurusan'];
    }
}

$exportQuery = http_build_query(array_filter([
    'jurusan' => $filterJurusan ?: null,
    'status'  => $filterStatus ?: null,
    'hasil'   => $filterHasil ?: null,
    'export'  => 'csv',
]));

$pageTitle = 'Laporan Pendaftaran';
require_once __DIR__ . '/../includes/header.php';
?>

<div class="container-xl py-4">
    <div class="page-header mb-4">
        <div>
            <h3 class="fw-bold mb-1"><i class="bi bi-file-earmark-bar-graph me-2 text-primary"></i>Laporan Rekap Pendaftaran</h3>
            <p class="text-muted mb-0">Filter data pendaftaran lalu unduh dalam format CSV (bisa dibuka di Excel).</p>
        </div>
        <div class="d-flex gap-2 no-print">
            <a href="<?= e(url('admin/laporan_pdf.php')) ?>" class="btn btn-danger"><i class="bi bi-file-earmark-pdf me-1"></i>Laporan PDF</a>
            <a href="<?= e(url('admin/pdf_pendaftar.php?' . http_build_query(['jurusan_id' => $filterJurusan, 'status' => $filterHasil === 'Diterima' ? 'Lulus' : ($filterHasil === 'Ditolak' ? 'Tidak Lulus' : ($filterStatus ?: 'semua'))]))) ?>"
               target="_blank" rel="noopener" class="btn btn-outline-danger" title="Cetak PDF sesuai filter jurusan & status yang aktif"><i class="bi bi-printer me-1"></i>PDF Filter Ini</a>
            <a href="<?= e(url('admin/laporan.php?' . $exportQuery)) ?>" class="btn btn-success"><i class="bi bi-filetype-csv me-1"></i>Export CSV</a>
            <button type="button" class="btn btn-outline-secondary" onclick="window.print()"><i class="bi bi-printer me-1"></i>Cetak</button>
        </div>
    </div>

    <div class="card card-soft mb-4 no-print">
        <div class="card-body p-3 p-md-4">
            <form method="get" action="<?= e(url('admin/laporan.php')) ?>" class="row g-2 align-items-end">
                <div class="col-md-4">
                    <label for="jurusan" class="form-label small mb-1">Jurusan</label>
                    <select id="jurusan" name="jurusan" class="form-select">
                        <option value="0">Semua Jurusan</option>
                        <?php foreach ($jurusanOptions as $jo): ?>
                            <option value="<?= (int) $jo['id'] ?>" <?= $filterJurusan === (int) $jo['id'] ? 'selected' : '' ?>><?= e($jo['kode'] . ' - ' . $jo['nama_jurusan']) ?></option>
                        <?php endforeach; ?>
                    </select>
                </div>
                <div class="col-6 col-md-3">
                    <label for="status" class="form-label small mb-1">Status Verifikasi</label>
                    <select id="status" name="status" class="form-select">
                        <option value="">Semua</option>
                        <?php foreach (STATUS_VERIFIKASI as $st): ?>
                            <option value="<?= e($st) ?>" <?= $filterStatus === $st ? 'selected' : '' ?>><?= e($st) ?></option>
                        <?php endforeach; ?>
                    </select>
                </div>
                <div class="col-6 col-md-3">
                    <label for="hasil" class="form-label small mb-1">Hasil Seleksi</label>
                    <select id="hasil" name="hasil" class="form-select">
                        <option value="">Semua</option>
                        <?php foreach (HASIL_SELEKSI as $h): ?>
                            <option value="<?= e($h) ?>" <?= $filterHasil === $h ? 'selected' : '' ?>><?= e($h) ?></option>
                        <?php endforeach; ?>
                    </select>
                </div>
                <div class="col-md-2 d-flex gap-2">
                    <button type="submit" class="btn btn-primary flex-grow-1"><i class="bi bi-funnel"></i> Tampilkan</button>
                    <a href="<?= e(url('admin/laporan.php')) ?>" class="btn btn-light" title="Reset"><i class="bi bi-arrow-counterclockwise"></i></a>
                </div>
            </form>
        </div>
    </div>

    <div class="print-only mb-3">
        <h4 class="fw-bold mb-0">Laporan Rekap PPDB <?= e(SCHOOL_NAME) ?> — TA <?= e(TAHUN_AJARAN) ?></h4>
        <small>Dicetak: <?= e(format_tanggal(date('Y-m-d H:i:s'), true)) ?></small>
    </div>

    <div class="d-flex flex-wrap gap-2 mb-3 small">
        <span class="badge text-bg-light border">Jurusan: <?= e($namaJurusanFilter) ?></span>
        <span class="badge text-bg-light border">Verifikasi: <?= e($filterStatus ?: 'Semua') ?></span>
        <span class="badge text-bg-light border">Hasil: <?= e($filterHasil ?: 'Semua') ?></span>
    </div>

    <div class="row g-3 mb-4 row-cols-2 row-cols-md-4 row-cols-xl-7">
        <?php
        $mini = [
            ['Total Data', $ringkasan['total'], 'primary'],
            ['Menunggu', $ringkasan['menunggu'], 'warning'],
            ['Terverifikasi', $ringkasan['diverifikasi'], 'info'],
            ['Diterima', $ringkasan['diterima'], 'success'],
            ['Ditolak', $ringkasan['ditolak'], 'danger'],
            ['Laki-laki', $ringkasan['laki'], 'secondary'],
            ['Perempuan', $ringkasan['perempuan'], 'secondary'],
        ];
        foreach ($mini as [$label, $val, $color]):
        ?>
            <div class="col">
                <div class="mini-stat border-start border-4 border-<?= e($color) ?>">
                    <small class="text-muted d-block"><?= e($label) ?></small>
                    <span class="fs-4 fw-bold"><?= (int) $val ?></span>
                </div>
            </div>
        <?php endforeach; ?>
    </div>

    <div class="card card-soft">
        <div class="card-body p-0">
            <div class="table-responsive">
                <table class="table table-striped table-hover align-middle mb-0 laporan-table">
                    <thead class="table-dark">
                        <tr>
                            <th>No</th><th>No. Pendaftaran</th><th>Tgl Daftar</th><th>NISN</th><th>Nama Lengkap</th><th>L/P</th>
                            <th>Asal Sekolah</th><th>No. HP</th><th>Jurusan</th><th class="text-center">Berkas</th><th>Verifikasi</th><th>Hasil</th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php foreach ($rows as $i => $r): ?>
                            <tr>
                                <td><?= $i + 1 ?></td>
                                <td class="font-monospace small"><?= e($r['no_pendaftaran']) ?></td>
                                <td class="small text-nowrap"><?= e(date('d/m/Y', (int) strtotime((string) $r['tanggal_daftar']))) ?></td>
                                <td class="font-monospace small"><?= e($r['nisn']) ?></td>
                                <td class="fw-semibold"><?= e($r['nama_lengkap']) ?></td>
                                <td><?= $r['jenis_kelamin'] === 'Laki-laki' ? 'L' : 'P' ?></td>
                                <td class="small"><?= e($r['asal_sekolah']) ?></td>
                                <td class="small"><?= e($r['no_hp']) ?></td>
                                <td><span class="badge bg-primary-subtle text-primary"><?= e($r['kode_jurusan']) ?></span></td>
                                <td class="text-center small"><?= (int) $r['jumlah_berkas'] ?>/<?= count(JENIS_BERKAS) ?></td>
                                <td><?= status_badge($r['status_verifikasi']) ?></td>
                                <td><?= status_badge($r['hasil_seleksi']) ?></td>
                            </tr>
                        <?php endforeach; ?>
                        <?php if (empty($rows)): ?>
                            <tr><td colspan="12" class="text-center text-muted py-4">Tidak ada data sesuai filter.</td></tr>
                        <?php endif; ?>
                    </tbody>
                </table>
            </div>
        </div>
    </div>
</div>

<?php require_once __DIR__ . '/../includes/footer.php'; ?>
