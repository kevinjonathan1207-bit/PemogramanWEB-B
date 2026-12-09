<?php
declare(strict_types=1);
require_once __DIR__ . '/../config/app.php';

require_role(['admin']);

$stats = $pdo->query(
    "SELECT
        COUNT(*) AS total,
        COALESCE(SUM(status_verifikasi = 'Menunggu'), 0) AS menunggu,
        COALESCE(SUM(status_verifikasi = 'Diverifikasi'), 0) AS diverifikasi,
        COALESCE(SUM(hasil_seleksi = 'Diterima'), 0) AS diterima,
        COALESCE(SUM(hasil_seleksi = 'Ditolak' OR status_verifikasi = 'Ditolak'), 0) AS ditolak
     FROM pendaftaran"
)->fetch();

$totalAkunSiswa  = (int) $pdo->query("SELECT COUNT(*) FROM users WHERE role = 'siswa'")->fetchColumn();
$totalBiodata    = (int) $pdo->query('SELECT COUNT(*) FROM siswa')->fetchColumn();
$jurusanStats    = get_jurusan_stats($pdo);

$terbaru = $pdo->query(
    "SELECT p.id, p.no_pendaftaran, p.tanggal_daftar, p.status_verifikasi, p.hasil_seleksi,
            s.nama_lengkap, s.asal_sekolah, j.kode AS kode_jurusan,
            (SELECT COUNT(*) FROM berkas b WHERE b.pendaftaran_id = p.id) AS jumlah_berkas
     FROM pendaftaran p
     JOIN siswa s ON s.id = p.siswa_id
     JOIN jurusan j ON j.id = p.jurusan_id
     ORDER BY p.tanggal_daftar DESC, p.id DESC
     LIMIT 8"
)->fetchAll();

$cards = [
    ['Total Pendaftar', (int) $stats['total'], 'bi-people-fill', 'primary', 'admin/verifikasi.php'],
    ['Menunggu Verifikasi', (int) $stats['menunggu'], 'bi-hourglass-split', 'warning', 'admin/verifikasi.php?status=Menunggu'],
    ['Terverifikasi', (int) $stats['diverifikasi'], 'bi-patch-check-fill', 'info', 'admin/seleksi.php'],
    ['Diterima', (int) $stats['diterima'], 'bi-trophy-fill', 'success', 'admin/laporan.php?hasil=Diterima'],
    ['Ditolak', (int) $stats['ditolak'], 'bi-x-octagon-fill', 'danger', 'admin/laporan.php?hasil=Ditolak'],
];

$pageTitle = 'Dashboard Admin';
require_once __DIR__ . '/../includes/header.php';
?>

<div class="container-xl py-4">
    <div class="page-header mb-4">
        <div>
            <h3 class="fw-bold mb-1">Dashboard Admin</h3>
            <p class="text-muted mb-0">Ringkasan PPDB Tahun Ajaran <?= e(TAHUN_AJARAN) ?> &middot; <?= e(format_tanggal(date('Y-m-d H:i:s'), true)) ?></p>
        </div>
        <div class="d-flex gap-2">
            <a href="<?= e(url('admin/verifikasi.php?status=Menunggu')) ?>" class="btn btn-primary"><i class="bi bi-patch-check me-1"></i>Verifikasi Sekarang</a>
            <a href="<?= e(url('admin/laporan.php')) ?>" class="btn btn-outline-primary"><i class="bi bi-file-earmark-bar-graph me-1"></i>Laporan</a>
        </div>
    </div>

    <div class="row g-3 mb-4 row-cols-2 row-cols-md-3 row-cols-xl-5">
        <?php foreach ($cards as [$label, $value, $icon, $color, $link]): ?>
            <div class="col">
                <a href="<?= e(url($link)) ?>" class="text-decoration-none">
                    <div class="stat-card stat-card-<?= e($color) ?> h-100">
                        <div class="stat-icon bg-<?= e($color) ?>-subtle text-<?= e($color) ?>-emphasis"><i class="bi <?= e($icon) ?>"></i></div>
                        <div>
                            <div class="stat-label"><?= e($label) ?></div>
                            <div class="stat-value"><?= $value ?></div>
                        </div>
                    </div>
                </a>
            </div>
        <?php endforeach; ?>
    </div>

    <div class="row g-3 mb-4">
        <div class="col-md-6">
            <div class="card card-soft">
                <div class="card-body d-flex align-items-center justify-content-between p-3 px-4">
                    <div><i class="bi bi-person-badge me-2 text-primary"></i>Akun calon siswa terdaftar</div>
                    <span class="fw-bold fs-5"><?= $totalAkunSiswa ?></span>
                </div>
            </div>
        </div>
        <div class="col-md-6">
            <div class="card card-soft">
                <div class="card-body d-flex align-items-center justify-content-between p-3 px-4">
                    <div><i class="bi bi-person-vcard me-2 text-primary"></i>Biodata sudah diisi</div>
                    <span class="fw-bold fs-5"><?= $totalBiodata ?></span>
                </div>
            </div>
        </div>
    </div>

    <div class="card card-soft mb-4">
        <div class="card-header bg-transparent border-0 pt-4 px-4 d-flex justify-content-between align-items-center">
            <h6 class="fw-bold mb-0"><i class="bi bi-diagram-3 me-2 text-primary"></i>Rekap Pendaftar & Kuota per Jurusan</h6>
            <a href="<?= e(url('admin/jurusan.php')) ?>" class="small">Kelola jurusan</a>
        </div>
        <div class="card-body px-4 pb-4">
            <div class="table-responsive">
                <table class="table table-hover align-middle mb-0">
                    <thead class="table-light">
                        <tr>
                            <th>Kode</th>
                            <th>Jurusan</th>
                            <th class="text-center">Status</th>
                            <th class="text-center">Kuota</th>
                            <th class="text-center">Pendaftar</th>
                            <th class="text-center">Menunggu</th>
                            <th class="text-center">Terverifikasi</th>
                            <th class="text-center">Diterima</th>
                            <th class="text-center">Sisa Kuota</th>
                            <th style="min-width: 140px">Keterisian</th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php
                        $sum = ['kuota' => 0, 'pendaftar' => 0, 'menunggu' => 0, 'verif' => 0, 'diterima' => 0, 'sisa' => 0];
                        foreach ($jurusanStats as $j):
                            $sum['kuota']     += (int) $j['kuota'];
                            $sum['pendaftar'] += (int) $j['total_pendaftar'];
                            $sum['menunggu']  += (int) $j['total_menunggu'];
                            $sum['verif']     += (int) $j['total_diverifikasi'];
                            $sum['diterima']  += (int) $j['total_diterima'];
                            $sum['sisa']      += (int) $j['sisa_kuota'];
                            $persen = (int) $j['kuota'] > 0 ? min(100, (int) round((int) $j['total_diterima'] / (int) $j['kuota'] * 100)) : 0;
                        ?>
                            <tr>
                                <td><span class="badge bg-primary-subtle text-primary"><?= e($j['kode']) ?></span></td>
                                <td class="fw-semibold"><?= e($j['nama_jurusan']) ?></td>
                                <td class="text-center"><?= (int) $j['is_active'] === 1 ? '<span class="badge text-bg-success">Aktif</span>' : '<span class="badge text-bg-secondary">Nonaktif</span>' ?></td>
                                <td class="text-center"><?= (int) $j['kuota'] ?></td>
                                <td class="text-center"><?= (int) $j['total_pendaftar'] ?></td>
                                <td class="text-center"><?= (int) $j['total_menunggu'] ?></td>
                                <td class="text-center"><?= (int) $j['total_diverifikasi'] ?></td>
                                <td class="text-center fw-semibold text-success"><?= (int) $j['total_diterima'] ?></td>
                                <td class="text-center fw-semibold <?= (int) $j['sisa_kuota'] === 0 ? 'text-danger' : '' ?>"><?= (int) $j['sisa_kuota'] ?></td>
                                <td>
                                    <div class="d-flex align-items-center gap-2">
                                        <div class="progress flex-grow-1" style="height: 6px"><div class="progress-bar <?= $persen >= 100 ? 'bg-danger' : 'bg-success' ?>" style="width: <?= $persen ?>%"></div></div>
                                        <small class="text-muted"><?= $persen ?>%</small>
                                    </div>
                                </td>
                            </tr>
                        <?php endforeach; ?>
                        <?php if (empty($jurusanStats)): ?>
                            <tr><td colspan="10" class="text-center text-muted py-4">Belum ada data jurusan.</td></tr>
                        <?php endif; ?>
                    </tbody>
                    <?php if (!empty($jurusanStats)): ?>
                        <tfoot class="table-light fw-semibold">
                            <tr>
                                <td colspan="3">Total</td>
                                <td class="text-center"><?= $sum['kuota'] ?></td>
                                <td class="text-center"><?= $sum['pendaftar'] ?></td>
                                <td class="text-center"><?= $sum['menunggu'] ?></td>
                                <td class="text-center"><?= $sum['verif'] ?></td>
                                <td class="text-center text-success"><?= $sum['diterima'] ?></td>
                                <td class="text-center"><?= $sum['sisa'] ?></td>
                                <td></td>
                            </tr>
                        </tfoot>
                    <?php endif; ?>
                </table>
            </div>
        </div>
    </div>

    <div class="card card-soft">
        <div class="card-header bg-transparent border-0 pt-4 px-4 d-flex justify-content-between align-items-center">
            <h6 class="fw-bold mb-0"><i class="bi bi-clock-history me-2 text-primary"></i>Pendaftar Terbaru</h6>
            <a href="<?= e(url('admin/verifikasi.php')) ?>" class="small">Lihat semua</a>
        </div>
        <div class="card-body px-4 pb-4">
            <div class="table-responsive">
                <table class="table table-hover align-middle mb-0">
                    <thead class="table-light">
                        <tr><th>No. Pendaftaran</th><th>Nama</th><th>Asal Sekolah</th><th>Jurusan</th><th>Tanggal</th><th class="text-center">Berkas</th><th>Verifikasi</th><th>Hasil</th><th></th></tr>
                    </thead>
                    <tbody>
                        <?php foreach ($terbaru as $p): ?>
                            <tr>
                                <td class="font-monospace small"><?= e($p['no_pendaftaran']) ?></td>
                                <td class="fw-semibold"><?= e($p['nama_lengkap']) ?></td>
                                <td class="small"><?= e($p['asal_sekolah']) ?></td>
                                <td><span class="badge bg-primary-subtle text-primary"><?= e($p['kode_jurusan']) ?></span></td>
                                <td class="small text-nowrap"><?= e(format_tanggal($p['tanggal_daftar'])) ?></td>
                                <td class="text-center small"><?= (int) $p['jumlah_berkas'] ?>/<?= count(JENIS_BERKAS) ?></td>
                                <td><?= status_badge($p['status_verifikasi']) ?></td>
                                <td><?= status_badge($p['hasil_seleksi']) ?></td>
                                <td class="text-end"><a href="<?= e(url('admin/verifikasi.php?id=' . (int) $p['id'])) ?>" class="btn btn-sm btn-outline-primary">Detail</a></td>
                            </tr>
                        <?php endforeach; ?>
                        <?php if (empty($terbaru)): ?>
                            <tr><td colspan="9" class="text-center text-muted py-4">Belum ada pendaftar.</td></tr>
                        <?php endif; ?>
                    </tbody>
                </table>
            </div>
        </div>
    </div>
</div>

<?php require_once __DIR__ . '/../includes/footer.php'; ?>
