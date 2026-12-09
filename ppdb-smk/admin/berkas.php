<?php
declare(strict_types=1);
require_once __DIR__ . '/../config/app.php';

// Admin & verifikator dapat memeriksa berkas seluruh pendaftar
require_role(['admin', 'verifikator']);

$q             = get_str('q');
$filterJurusan = (int) ($_GET['jurusan'] ?? 0);
$kelengkapan   = get_str('kelengkapan'); // lengkap | belum

$where  = ['1 = 1'];
$params = [];
if ($q !== '') {
    $where[]       = '(s.nama_lengkap LIKE :q1 OR s.nisn LIKE :q2 OR p.no_pendaftaran LIKE :q3)';
    $params[':q1'] = '%' . $q . '%';
    $params[':q2'] = '%' . $q . '%';
    $params[':q3'] = '%' . $q . '%';
}
if ($filterJurusan > 0) {
    $where[]            = 'p.jurusan_id = :jurusan';
    $params[':jurusan'] = $filterJurusan;
}

$totalJenis = count(JENIS_BERKAS);
$outerWhere = '';
if ($kelengkapan === 'lengkap') {
    $outerWhere = ' WHERE t.jumlah_berkas >= ' . $totalJenis;
} elseif ($kelengkapan === 'belum') {
    $outerWhere = ' WHERE t.jumlah_berkas < ' . $totalJenis;
}

$stmt = $pdo->prepare(
    "SELECT * FROM (
        SELECT p.id, p.no_pendaftaran, p.status_verifikasi, s.nama_lengkap, s.nisn, j.kode AS kode_jurusan,
               (SELECT COUNT(*) FROM berkas b WHERE b.pendaftaran_id = p.id) AS jumlah_berkas
        FROM pendaftaran p
        JOIN siswa s ON s.id = p.siswa_id
        JOIN jurusan j ON j.id = p.jurusan_id
        WHERE " . implode(' AND ', $where) . "
     ) AS t" . $outerWhere . "
     ORDER BY t.no_pendaftaran ASC"
);
$stmt->execute($params);
$rows = $stmt->fetchAll();

// Ambil seluruh berkas sekaligus, kelompokkan per pendaftaran
$berkasByPendaftaran = [];
if (!empty($rows)) {
    $ids          = array_map(static fn ($r) => (int) $r['id'], $rows);
    $placeholders = implode(',', array_fill(0, count($ids), '?'));
    $stmtB        = $pdo->prepare("SELECT * FROM berkas WHERE pendaftaran_id IN ($placeholders)");
    $stmtB->execute($ids);
    foreach ($stmtB->fetchAll() as $b) {
        $berkasByPendaftaran[(int) $b['pendaftaran_id']][$b['jenis_berkas']] = $b;
    }
}

$totalFile = (int) $pdo->query('SELECT COUNT(*) FROM berkas')->fetchColumn();
$totalSize = (int) $pdo->query('SELECT COALESCE(SUM(ukuran_file), 0) FROM berkas')->fetchColumn();

$jurusanOptions = $pdo->query('SELECT id, kode, nama_jurusan FROM jurusan ORDER BY kode')->fetchAll();

$pageTitle = 'Pemeriksaan Berkas';
require_once __DIR__ . '/../includes/header.php';
?>

<div class="container-xl py-4">
    <div class="page-header mb-4">
        <div>
            <h3 class="fw-bold mb-1"><i class="bi bi-folder2-open me-2 text-primary"></i>Pemeriksaan Berkas</h3>
            <p class="text-muted mb-0">Periksa kelengkapan berkas persyaratan seluruh pendaftar. Total <?= $totalFile ?> file (<?= e(format_bytes($totalSize)) ?>).</p>
        </div>
    </div>

    <div class="card card-soft mb-4">
        <div class="card-body p-3 p-md-4">
            <form method="get" action="<?= e(url('admin/berkas.php')) ?>" class="row g-2 align-items-end">
                <div class="col-md-4">
                    <label for="q" class="form-label small mb-1">Cari</label>
                    <input type="search" id="q" name="q" class="form-control" value="<?= e($q) ?>" placeholder="Nama, NISN, atau no. pendaftaran">
                </div>
                <div class="col-6 col-md-3">
                    <label for="jurusan" class="form-label small mb-1">Jurusan</label>
                    <select id="jurusan" name="jurusan" class="form-select">
                        <option value="0">Semua Jurusan</option>
                        <?php foreach ($jurusanOptions as $jo): ?>
                            <option value="<?= (int) $jo['id'] ?>" <?= $filterJurusan === (int) $jo['id'] ? 'selected' : '' ?>><?= e($jo['kode'] . ' - ' . $jo['nama_jurusan']) ?></option>
                        <?php endforeach; ?>
                    </select>
                </div>
                <div class="col-6 col-md-3">
                    <label for="kelengkapan" class="form-label small mb-1">Kelengkapan</label>
                    <select id="kelengkapan" name="kelengkapan" class="form-select">
                        <option value="">Semua</option>
                        <option value="lengkap" <?= $kelengkapan === 'lengkap' ? 'selected' : '' ?>>Lengkap</option>
                        <option value="belum" <?= $kelengkapan === 'belum' ? 'selected' : '' ?>>Belum Lengkap</option>
                    </select>
                </div>
                <div class="col-md-2 d-flex gap-2">
                    <button type="submit" class="btn btn-primary flex-grow-1"><i class="bi bi-funnel"></i> Filter</button>
                    <a href="<?= e(url('admin/berkas.php')) ?>" class="btn btn-light" title="Reset"><i class="bi bi-arrow-counterclockwise"></i></a>
                </div>
            </form>
        </div>
    </div>

    <div class="card card-soft">
        <div class="card-header bg-transparent border-0 pt-4 px-4"><h6 class="fw-bold mb-0">Daftar Berkas Pendaftar (<?= count($rows) ?>)</h6></div>
        <div class="card-body px-4 pb-4">
            <div class="table-responsive">
                <table class="table table-bordered align-middle mb-0 berkas-table">
                    <thead class="table-light">
                        <tr>
                            <th>Pendaftar</th>
                            <?php foreach (JENIS_BERKAS as $jenis): ?>
                                <th class="text-center"><?= e($jenis) ?></th>
                            <?php endforeach; ?>
                            <th class="text-center">Kelengkapan</th>
                            <th class="text-center">Verifikasi</th>
                            <th></th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php foreach ($rows as $r): ?>
                            <?php $map = $berkasByPendaftaran[(int) $r['id']] ?? []; ?>
                            <tr>
                                <td>
                                    <div class="fw-semibold"><?= e($r['nama_lengkap']) ?></div>
                                    <small class="text-muted font-monospace"><?= e($r['no_pendaftaran']) ?></small>
                                    <span class="badge bg-primary-subtle text-primary ms-1"><?= e($r['kode_jurusan']) ?></span>
                                </td>
                                <?php foreach (JENIS_BERKAS as $jenis): ?>
                                    <?php $b = $map[$jenis] ?? null; ?>
                                    <td class="text-center">
                                        <?php if ($b === null): ?>
                                            <span class="text-danger" title="Belum diunggah"><i class="bi bi-x-circle-fill fs-5"></i></span>
                                        <?php elseif (!berkas_exists($b['path_file'])): ?>
                                            <span class="badge text-bg-warning" title="Data ada, file fisik tidak ditemukan">File hilang</span>
                                        <?php else: ?>
                                            <div class="btn-group btn-group-sm">
                                                <button type="button" class="btn btn-outline-primary" title="Preview"
                                                        data-preview="<?= e(berkas_url($b['path_file'])) ?>"
                                                        data-preview-type="<?= e(preview_type($b['path_file'])) ?>"
                                                        data-preview-title="<?= e($jenis . ' - ' . $r['nama_lengkap']) ?>"><i class="bi bi-eye"></i></button>
                                                <a href="<?= e(berkas_url($b['path_file'])) ?>" target="_blank" rel="noopener" class="btn btn-outline-secondary" title="Buka di tab baru"><i class="bi bi-box-arrow-up-right"></i></a>
                                                <a href="<?= e(berkas_url($b['path_file'])) ?>" download="<?= e($b['nama_file']) ?>" class="btn btn-outline-success" title="Unduh"><i class="bi bi-download"></i></a>
                                            </div>
                                            <small class="d-block text-muted mt-1"><?= e(strtoupper(file_ext($b['path_file']))) ?> &middot; <?= e(format_bytes((int) $b['ukuran_file'])) ?></small>
                                        <?php endif; ?>
                                    </td>
                                <?php endforeach; ?>
                                <td class="text-center">
                                    <?php $lengkap = (int) $r['jumlah_berkas'] >= $totalJenis; ?>
                                    <span class="badge <?= $lengkap ? 'text-bg-success' : 'text-bg-warning' ?>"><?= (int) $r['jumlah_berkas'] ?>/<?= $totalJenis ?></span>
                                </td>
                                <td class="text-center"><?= status_badge($r['status_verifikasi']) ?></td>
                                <td class="text-end"><a href="<?= e(url('staf/pendaftar_detail.php?id=' . (int) $r['id'])) ?>" class="btn btn-sm btn-primary text-nowrap"><i class="bi bi-patch-check"></i> Verifikasi</a></td>
                            </tr>
                        <?php endforeach; ?>
                        <?php if (empty($rows)): ?>
                            <tr><td colspan="<?= $totalJenis + 4 ?>" class="text-center text-muted py-4">Tidak ada data yang sesuai filter.</td></tr>
                        <?php endif; ?>
                    </tbody>
                </table>
            </div>
        </div>
    </div>
</div>

<?php require_once __DIR__ . '/../includes/footer.php'; ?>
