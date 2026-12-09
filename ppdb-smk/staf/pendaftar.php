<?php
declare(strict_types=1);
require_once __DIR__ . '/../config/app.php';

// Halaman operasional staf: admin, panitia (baca saja), verifikator
require_role(['admin', 'panitia', 'verifikator']);

$user          = current_user();
$bisaVerifikasi = in_array($user['role'], VERIFIKASI_ROLES, true);

// ------------------------------------------------------------
// Filter
// ------------------------------------------------------------
$q             = get_str('q');
$filterStatus  = get_str('status');
$filterJurusan = (int) get_str('jurusan');
if (!in_array($filterStatus, STATUS_VERIFIKASI, true)) {
    $filterStatus = '';
}

$where  = ['1 = 1'];
$params = [];
if ($q !== '') {
    $where[] = '(s.nama_lengkap LIKE :q1 OR s.nisn LIKE :q2 OR p.no_pendaftaran LIKE :q3 OR s.asal_sekolah LIKE :q4)';
    for ($i = 1; $i <= 4; $i++) {
        $params[':q' . $i] = '%' . $q . '%';
    }
}
if ($filterStatus !== '') {
    $where[]           = 'p.status_verifikasi = :status';
    $params[':status'] = $filterStatus;
}
if ($filterJurusan > 0) {
    $where[]            = 'p.jurusan_id = :jurusan';
    $params[':jurusan'] = $filterJurusan;
}
$whereSql = implode(' AND ', $where);

$stmt = $pdo->prepare(
    "SELECT COUNT(*) FROM pendaftaran p JOIN siswa s ON s.id = p.siswa_id WHERE {$whereSql}"
);
$stmt->execute($params);
$pg = paginate((int) $stmt->fetchColumn(), 10);

$stmt = $pdo->prepare(
    "SELECT p.id, p.no_pendaftaran, p.tanggal_daftar, p.status_verifikasi, p.hasil_seleksi,
            s.nama_lengkap, s.nisn, s.asal_sekolah, s.foto, j.kode AS kode_jurusan, j.nama_jurusan,
            (SELECT COUNT(*) FROM berkas b WHERE b.pendaftaran_id = p.id) AS jumlah_berkas
     FROM pendaftaran p
     JOIN siswa s ON s.id = p.siswa_id
     JOIN jurusan j ON j.id = p.jurusan_id
     WHERE {$whereSql}
     ORDER BY CASE p.status_verifikasi WHEN 'Menunggu' THEN 1 WHEN 'Ditolak' THEN 2 ELSE 3 END, p.tanggal_daftar ASC, p.id ASC
     LIMIT " . (int) $pg['per_page'] . ' OFFSET ' . (int) $pg['offset']
);
$stmt->execute($params);
$rows = $stmt->fetchAll();

// Ringkasan status
$ringkasan = $pdo->query(
    "SELECT COUNT(*) AS total,
            COALESCE(SUM(status_verifikasi = 'Menunggu'), 0) AS menunggu,
            COALESCE(SUM(status_verifikasi = 'Diverifikasi'), 0) AS diverifikasi,
            COALESCE(SUM(status_verifikasi = 'Ditolak'), 0) AS ditolak
     FROM pendaftaran"
)->fetch();

$jurusanOptions = $pdo->query('SELECT id, kode, nama_jurusan FROM jurusan ORDER BY kode')->fetchAll();
$filterParams   = ['q' => $q, 'status' => $filterStatus, 'jurusan' => $filterJurusan > 0 ? (string) $filterJurusan : ''];

$pageTitle = 'Data Pendaftar';
require_once __DIR__ . '/../includes/header.php';
?>

<div class="container-xl py-4">
    <div class="page-header mb-4">
        <div>
            <h3 class="fw-bold mb-1"><i class="bi bi-person-lines-fill me-2 text-primary"></i>Data Pendaftar</h3>
            <p class="text-muted mb-0">
                Halo, <?= e($user['nama']) ?> <?= role_badge($user['role']) ?>.
                <?= $bisaVerifikasi ? 'Periksa berkas pendaftar dan tetapkan status verifikasinya.' : 'Anda memiliki akses baca saja (read-only).' ?>
            </p>
        </div>
        <?php if ($user['role'] === 'panitia'): ?>
            <a href="<?= e(url('admin/laporan.php')) ?>" class="btn btn-outline-primary"><i class="bi bi-file-earmark-bar-graph me-1"></i>Laporan</a>
        <?php elseif ($user['role'] === 'verifikator'): ?>
            <a href="<?= e(url('staf/pendaftar.php?status=Menunggu')) ?>" class="btn btn-primary"><i class="bi bi-hourglass-split me-1"></i>Antrean Menunggu</a>
        <?php endif; ?>
    </div>

    <div class="row g-3 mb-4 row-cols-2 row-cols-md-4">
        <?php
        $kartu = [
            ['', 'Total Pendaftar', (int) $ringkasan['total'], 'primary', 'bi-people-fill'],
            ['Menunggu', 'Menunggu', (int) $ringkasan['menunggu'], 'warning', 'bi-hourglass-split'],
            ['Diverifikasi', 'Diverifikasi', (int) $ringkasan['diverifikasi'], 'success', 'bi-patch-check-fill'],
            ['Ditolak', 'Ditolak', (int) $ringkasan['ditolak'], 'danger', 'bi-x-octagon-fill'],
        ];
        foreach ($kartu as [$st, $label, $val, $color, $icon]):
        ?>
            <div class="col">
                <a href="<?= e(url('staf/pendaftar.php' . ($st !== '' ? '?status=' . $st : ''))) ?>" class="text-decoration-none">
                    <div class="stat-card h-100 <?= $filterStatus === $st && ($st !== '' || $q === '') ? 'stat-card-active' : '' ?>">
                        <div class="stat-icon bg-<?= e($color) ?>-subtle text-<?= e($color) ?>-emphasis"><i class="bi <?= e($icon) ?>"></i></div>
                        <div>
                            <div class="stat-label"><?= e($label) ?></div>
                            <div class="stat-value"><?= $val ?></div>
                        </div>
                    </div>
                </a>
            </div>
        <?php endforeach; ?>
    </div>

    <div class="card card-soft mb-4">
        <div class="card-body p-3 p-md-4">
            <form method="get" action="<?= e(url('staf/pendaftar.php')) ?>" class="row g-2 align-items-end">
                <div class="col-md-4">
                    <label for="q" class="form-label small mb-1">Cari</label>
                    <input type="search" id="q" name="q" class="form-control" value="<?= e($q) ?>" placeholder="Nama, NISN, no. pendaftaran, sekolah">
                </div>
                <div class="col-6 col-md-3">
                    <label for="status" class="form-label small mb-1">Status Verifikasi</label>
                    <select id="status" name="status" class="form-select">
                        <option value="">Semua Status</option>
                        <?php foreach (STATUS_VERIFIKASI as $st): ?>
                            <option value="<?= e($st) ?>" <?= $filterStatus === $st ? 'selected' : '' ?>><?= e($st) ?></option>
                        <?php endforeach; ?>
                    </select>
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
                <div class="col-md-2 d-flex gap-2">
                    <button type="submit" class="btn btn-primary flex-grow-1"><i class="bi bi-funnel"></i> Filter</button>
                    <a href="<?= e(url('staf/pendaftar.php')) ?>" class="btn btn-light" title="Reset"><i class="bi bi-arrow-counterclockwise"></i></a>
                </div>
            </form>
        </div>
    </div>

    <div class="card card-soft">
        <div class="card-header bg-transparent border-0 pt-4 px-4 d-flex flex-wrap justify-content-between gap-2">
            <h6 class="fw-bold mb-0">Daftar Pendaftar</h6>
            <small class="text-muted"><?= e(pagination_info($pg)) ?></small>
        </div>
        <div class="card-body px-4 pb-4">
            <div class="table-responsive">
                <table class="table table-hover align-middle mb-0">
                    <thead class="table-light">
                        <tr>
                            <th class="foto-col">Foto</th><th>No. Pendaftaran</th><th>Nama</th><th>Asal Sekolah</th><th>Jurusan</th>
                            <th>Tanggal</th><th class="text-center">Berkas</th><th>Verifikasi</th><th>Hasil</th><th></th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php foreach ($rows as $r): ?>
                            <tr>
                                <td class="foto-col"><?= foto_html($r['foto'], (string) $r['nama_lengkap'], 45, 60) ?></td>
                                <td class="font-monospace small"><?= e($r['no_pendaftaran']) ?></td>
                                <td>
                                    <div class="fw-semibold"><?= e($r['nama_lengkap']) ?></div>
                                    <small class="text-muted font-monospace">NISN <?= e($r['nisn']) ?></small>
                                </td>
                                <td class="small"><?= e($r['asal_sekolah']) ?></td>
                                <td><span class="badge bg-primary-subtle text-primary" title="<?= e($r['nama_jurusan']) ?>"><?= e($r['kode_jurusan']) ?></span></td>
                                <td class="small text-nowrap"><?= e(format_tanggal($r['tanggal_daftar'])) ?></td>
                                <td class="text-center">
                                    <span class="badge <?= (int) $r['jumlah_berkas'] >= count(JENIS_BERKAS) ? 'text-bg-success' : 'text-bg-warning' ?>"><?= (int) $r['jumlah_berkas'] ?>/<?= count(JENIS_BERKAS) ?></span>
                                </td>
                                <td><?= status_badge($r['status_verifikasi']) ?></td>
                                <td><?= status_badge($r['hasil_seleksi']) ?></td>
                                <td class="text-end">
                                    <a href="<?= e(url('staf/pendaftar_detail.php?id=' . (int) $r['id'])) ?>" class="btn btn-sm <?= $bisaVerifikasi && $r['status_verifikasi'] === 'Menunggu' ? 'btn-primary' : 'btn-outline-primary' ?> text-nowrap">
                                        <i class="bi <?= $bisaVerifikasi ? 'bi-search' : 'bi-eye' ?>"></i> <?= $bisaVerifikasi ? 'Periksa' : 'Lihat' ?>
                                    </a>
                                </td>
                            </tr>
                        <?php endforeach; ?>
                        <?php if (empty($rows)): ?>
                            <tr><td colspan="10" class="text-center text-muted py-4">Tidak ada pendaftar yang sesuai pencarian/filter.</td></tr>
                        <?php endif; ?>
                    </tbody>
                </table>
            </div>
            <div class="d-flex justify-content-end mt-3">
                <?= pagination_html($pg, 'staf/pendaftar.php', $filterParams) ?>
            </div>
        </div>
    </div>
</div>

<?php require_once __DIR__ . '/../includes/footer.php'; ?>
