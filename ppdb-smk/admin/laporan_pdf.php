<?php
declare(strict_types=1);
require_once __DIR__ . '/../config/app.php';

// Admin & panitia dapat mencetak laporan PDF
require_role(['admin', 'panitia']);

$jurusanStats = get_jurusan_stats($pdo);

$ringkasan = $pdo->query(
    "SELECT COUNT(*) AS total,
            COALESCE(SUM(status_verifikasi = 'Menunggu'), 0) AS menunggu,
            COALESCE(SUM(status_verifikasi = 'Diverifikasi'), 0) AS diverifikasi,
            COALESCE(SUM(status_verifikasi = 'Ditolak'), 0) AS ditolak,
            COALESCE(SUM(hasil_seleksi = 'Diterima'), 0) AS lulus,
            COALESCE(SUM(hasil_seleksi = 'Ditolak'), 0) AS tidak_lulus
     FROM pendaftaran"
)->fetch();

// Opsi status untuk laporan pendaftar: nilai => [label, jumlah]
$opsiStatus = [
    'semua'        => ['Semua Status', (int) $ringkasan['total']],
    'Menunggu'     => ['Menunggu Verifikasi', (int) $ringkasan['menunggu']],
    'Diverifikasi' => ['Diverifikasi', (int) $ringkasan['diverifikasi']],
    'Ditolak'      => ['Ditolak (Verifikasi)', (int) $ringkasan['ditolak']],
    'Lulus'        => ['Lulus Seleksi', (int) $ringkasan['lulus']],
    'Tidak Lulus'  => ['Tidak Lulus Seleksi', (int) $ringkasan['tidak_lulus']],
];

$totalKuota = array_sum(array_map(static fn ($j) => (int) $j['kuota'], $jurusanStats));

$pageTitle = 'Laporan PDF';
require_once __DIR__ . '/../includes/header.php';
?>

<div class="container-xl py-4">
    <div class="page-header mb-4">
        <div>
            <h3 class="fw-bold mb-1"><i class="bi bi-file-earmark-pdf me-2 text-danger"></i>Laporan PDF</h3>
            <p class="text-muted mb-0">Cetak laporan resmi berkop surat SMK Nusantara dalam format PDF (siap cetak A4).</p>
        </div>
        <a href="<?= e(url('admin/laporan.php')) ?>" class="btn btn-outline-primary"><i class="bi bi-table me-1"></i>Laporan Rekap &amp; CSV</a>
    </div>

    <div class="row g-4">
        <!-- Kartu A: Laporan PDF Data Pendaftar -->
        <div class="col-lg-6">
            <div class="card card-soft pdf-card h-100">
                <div class="card-body p-4 d-flex flex-column">
                    <div class="d-flex align-items-start gap-3 mb-3">
                        <div class="pdf-icon"><i class="bi bi-people-fill"></i></div>
                        <div>
                            <h5 class="fw-bold mb-1">Laporan PDF Data Pendaftar</h5>
                            <p class="text-muted small mb-0">Daftar pendaftar lengkap dengan NISN, asal sekolah, jurusan, nilai rata-rata, status verifikasi, dan status seleksi.</p>
                            <span class="badge text-bg-light border mt-2"><i class="bi bi-phone-landscape me-1"></i>A4 Landscape</span>
                        </div>
                    </div>

                    <form method="get" action="<?= e(url('admin/pdf_pendaftar.php')) ?>" target="_blank" class="d-flex flex-column flex-grow-1">
                        <div class="mb-3">
                            <label for="jurusan_id" class="form-label fw-semibold">Jurusan</label>
                            <select id="jurusan_id" name="jurusan_id" class="form-select">
                                <option value="0">Semua Jurusan (<?= (int) $ringkasan['total'] ?> pendaftar)</option>
                                <?php foreach ($jurusanStats as $j): ?>
                                    <option value="<?= (int) $j['id'] ?>"><?= e($j['kode'] . ' - ' . $j['nama_jurusan']) ?> (<?= (int) $j['total_pendaftar'] ?> pendaftar)</option>
                                <?php endforeach; ?>
                            </select>
                        </div>
                        <div class="mb-3">
                            <label for="status" class="form-label fw-semibold">Status Verifikasi / Seleksi</label>
                            <select id="status" name="status" class="form-select">
                                <?php foreach ($opsiStatus as $nilai => [$label, $jumlah]): ?>
                                    <option value="<?= e($nilai) ?>"><?= e($label) ?> (<?= $jumlah ?>)</option>
                                <?php endforeach; ?>
                            </select>
                            <div class="form-text">Jumlah dalam kurung adalah total seluruh jurusan.</div>
                        </div>
                        <div class="mb-4">
                            <label class="form-label fw-semibold d-block">Cara Menampilkan</label>
                            <div class="btn-group" role="group">
                                <input type="radio" class="btn-check" name="mode" id="mode_p_i" value="I" checked>
                                <label class="btn btn-outline-secondary btn-sm" for="mode_p_i"><i class="bi bi-eye me-1"></i>Buka di tab baru</label>
                                <input type="radio" class="btn-check" name="mode" id="mode_p_d" value="D">
                                <label class="btn btn-outline-secondary btn-sm" for="mode_p_d"><i class="bi bi-download me-1"></i>Unduh file</label>
                            </div>
                        </div>
                        <button type="submit" class="btn btn-danger mt-auto py-2 fw-semibold">
                            <i class="bi bi-file-earmark-pdf me-1"></i>Cetak / Unduh Laporan PDF Pendaftar
                        </button>
                    </form>
                </div>
            </div>
        </div>

        <!-- Kartu B: Laporan PDF Rekapitulasi Jurusan -->
        <div class="col-lg-6">
            <div class="card card-soft pdf-card h-100">
                <div class="card-body p-4 d-flex flex-column">
                    <div class="d-flex align-items-start gap-3 mb-3">
                        <div class="pdf-icon pdf-icon-alt"><i class="bi bi-diagram-3-fill"></i></div>
                        <div>
                            <h5 class="fw-bold mb-1">Laporan PDF Rekapitulasi Jurusan</h5>
                            <p class="text-muted small mb-0">Rekap kuota, jumlah pendaftar, terverifikasi, lulus seleksi, dan sisa kuota per jurusan beserta total keseluruhan.</p>
                            <span class="badge text-bg-light border mt-2"><i class="bi bi-phone me-1"></i>A4 Portrait</span>
                        </div>
                    </div>

                    <div class="table-responsive mb-3">
                        <table class="table table-sm align-middle mb-0 small">
                            <thead class="table-light">
                                <tr><th>Jurusan</th><th class="text-center">Kuota</th><th class="text-center">Pendaftar</th><th class="text-center">Terverif.</th><th class="text-center">Lulus</th></tr>
                            </thead>
                            <tbody>
                                <?php foreach ($jurusanStats as $j): ?>
                                    <tr>
                                        <td><span class="badge bg-primary-subtle text-primary"><?= e($j['kode']) ?></span></td>
                                        <td class="text-center"><?= (int) $j['kuota'] ?></td>
                                        <td class="text-center"><?= (int) $j['total_pendaftar'] ?></td>
                                        <td class="text-center"><?= (int) $j['total_diverifikasi'] ?></td>
                                        <td class="text-center text-success fw-semibold"><?= (int) $j['total_diterima'] ?></td>
                                    </tr>
                                <?php endforeach; ?>
                                <?php if (empty($jurusanStats)): ?>
                                    <tr><td colspan="5" class="text-center text-muted">Belum ada jurusan.</td></tr>
                                <?php endif; ?>
                            </tbody>
                            <tfoot class="fw-semibold">
                                <tr><td>Total</td><td class="text-center"><?= $totalKuota ?></td><td class="text-center"><?= (int) $ringkasan['total'] ?></td><td class="text-center"><?= (int) $ringkasan['diverifikasi'] ?></td><td class="text-center text-success"><?= (int) $ringkasan['lulus'] ?></td></tr>
                            </tfoot>
                        </table>
                    </div>

                    <form method="get" action="<?= e(url('admin/pdf_jurusan.php')) ?>" target="_blank" class="d-flex flex-column flex-grow-1">
                        <div class="mb-4">
                            <label class="form-label fw-semibold d-block">Cara Menampilkan</label>
                            <div class="btn-group" role="group">
                                <input type="radio" class="btn-check" name="mode" id="mode_j_i" value="I" checked>
                                <label class="btn btn-outline-secondary btn-sm" for="mode_j_i"><i class="bi bi-eye me-1"></i>Buka di tab baru</label>
                                <input type="radio" class="btn-check" name="mode" id="mode_j_d" value="D">
                                <label class="btn btn-outline-secondary btn-sm" for="mode_j_d"><i class="bi bi-download me-1"></i>Unduh file</label>
                            </div>
                        </div>
                        <button type="submit" class="btn btn-primary mt-auto py-2 fw-semibold">
                            <i class="bi bi-file-earmark-pdf me-1"></i>Cetak / Unduh Laporan PDF Jurusan
                        </button>
                    </form>
                </div>
            </div>
        </div>
    </div>

    <div class="alert alert-light border mt-4 small mb-0">
        <i class="bi bi-info-circle me-1"></i>
        Setiap pencetakan laporan PDF tercatat di Log Aktivitas. PDF dibuat dengan library FPDF yang sudah disertakan di folder <code>libs/fpdf/</code>,
        sehingga tidak perlu instalasi Composer.
    </div>
</div>

<?php require_once __DIR__ . '/../includes/footer.php'; ?>
