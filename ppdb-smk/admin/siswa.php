<?php
declare(strict_types=1);
require_once __DIR__ . '/../config/app.php';

require_role(['admin']);

// ------------------------------------------------------------
// Mode detail: ?id=USER_ID
// ------------------------------------------------------------
$detailId = (int) ($_GET['id'] ?? 0);
$detail   = null;

if ($detailId > 0) {
    $stmt = $pdo->prepare(
        "SELECT u.id AS user_id, u.nama AS nama_akun, u.email, u.created_at AS tgl_akun,
                s.id AS siswa_id, s.nisn, s.nama_lengkap, s.jenis_kelamin, s.tempat_lahir, s.tanggal_lahir,
                s.alamat, s.asal_sekolah, s.no_hp, s.foto, s.updated_at,
                p.id AS pendaftaran_id, p.no_pendaftaran, p.status_verifikasi, p.hasil_seleksi, p.catatan_admin, p.tanggal_daftar,
                j.kode AS kode_jurusan, j.nama_jurusan
         FROM users u
         LEFT JOIN siswa s ON s.user_id = u.id
         LEFT JOIN pendaftaran p ON p.siswa_id = s.id
         LEFT JOIN jurusan j ON j.id = p.jurusan_id
         WHERE u.id = ? AND u.role = 'siswa'
         LIMIT 1"
    );
    $stmt->execute([$detailId]);
    $detail = $stmt->fetch() ?: null;

    if ($detail === null) {
        set_flash('danger', 'Data calon siswa tidak ditemukan.');
        redirect('admin/siswa.php');
    }

    $detailBerkas  = $detail['pendaftaran_id'] ? get_berkas_map($pdo, (int) $detail['pendaftaran_id']) : [];
    $detailRiwayat = $detail['pendaftaran_id'] ? get_riwayat($pdo, (int) $detail['pendaftaran_id']) : [];
}

// ------------------------------------------------------------
// Daftar + filter
// ------------------------------------------------------------
$q       = get_str('q');
$jk      = get_str('jk');
$daftar  = get_str('daftar');   // sudah | belum
$biodata = get_str('biodata');  // lengkap | belum

$where  = ["u.role = 'siswa'"];
$params = [];

if ($q !== '') {
    $where[]       = '(u.nama LIKE :q1 OR u.email LIKE :q2 OR s.nama_lengkap LIKE :q3 OR s.nisn LIKE :q4 OR s.asal_sekolah LIKE :q5 OR p.no_pendaftaran LIKE :q6)';
    $like          = '%' . $q . '%';
    $params[':q1'] = $like;
    $params[':q2'] = $like;
    $params[':q3'] = $like;
    $params[':q4'] = $like;
    $params[':q5'] = $like;
    $params[':q6'] = $like;
}
if (in_array($jk, ['Laki-laki', 'Perempuan'], true)) {
    $where[]       = 's.jenis_kelamin = :jk';
    $params[':jk'] = $jk;
}
if ($daftar === 'sudah') {
    $where[] = 'p.id IS NOT NULL';
} elseif ($daftar === 'belum') {
    $where[] = 'p.id IS NULL';
}
if ($biodata === 'lengkap') {
    $where[] = 's.id IS NOT NULL';
} elseif ($biodata === 'belum') {
    $where[] = 's.id IS NULL';
}

$sql = "SELECT u.id AS user_id, u.nama AS nama_akun, u.email, u.created_at AS tgl_akun,
               s.id AS siswa_id, s.nisn, s.nama_lengkap, s.jenis_kelamin, s.asal_sekolah, s.no_hp, s.foto,
               p.id AS pendaftaran_id, p.no_pendaftaran, p.status_verifikasi, p.hasil_seleksi,
               j.kode AS kode_jurusan
        FROM users u
        LEFT JOIN siswa s ON s.user_id = u.id
        LEFT JOIN pendaftaran p ON p.siswa_id = s.id
        LEFT JOIN jurusan j ON j.id = p.jurusan_id
        WHERE " . implode(' AND ', $where) . "
        ORDER BY u.created_at DESC, u.id DESC";

$stmt = $pdo->prepare($sql);
$stmt->execute($params);
$rows = $stmt->fetchAll();

$pageTitle = $detail ? 'Detail Calon Siswa' : 'Data Calon Siswa';
require_once __DIR__ . '/../includes/header.php';
?>

<div class="container-xl py-4">
<?php if ($detail): ?>
    <div class="page-header mb-4">
        <div>
            <h3 class="fw-bold mb-1"><i class="bi bi-person-lines-fill me-2 text-primary"></i>Detail Calon Siswa</h3>
            <p class="text-muted mb-0"><?= e($detail['nama_lengkap'] ?? $detail['nama_akun']) ?> &middot; <?= e($detail['email']) ?></p>
        </div>
        <div class="d-flex gap-2">
            <?php if ($detail['pendaftaran_id']): ?>
                <a href="<?= e(url('admin/verifikasi.php?id=' . (int) $detail['pendaftaran_id'])) ?>" class="btn btn-primary"><i class="bi bi-patch-check me-1"></i>Verifikasi</a>
            <?php endif; ?>
            <a href="<?= e(url('admin/siswa.php')) ?>" class="btn btn-light"><i class="bi bi-arrow-left me-1"></i>Kembali</a>
        </div>
    </div>

    <div class="row g-4">
        <div class="col-lg-7">
            <div class="card card-soft mb-4">
                <div class="card-header bg-transparent border-0 pt-4 px-4"><h6 class="fw-bold mb-0">Biodata</h6></div>
                <div class="card-body px-4 pb-4">
                    <?php if (!$detail['siswa_id']): ?>
                        <div class="alert alert-warning mb-0">Calon siswa ini belum mengisi biodata.</div>
                    <?php else: ?>
                        <div class="d-flex flex-column flex-sm-row gap-4">
                            <div class="detail-foto">
                                <?php if (foto_exists($detail['foto'])): ?>
                                    <a href="#" data-preview="<?= e(foto_url($detail['foto'])) ?>" data-preview-type="image"
                                       data-preview-title="<?= e('Pas Foto - ' . $detail['nama_lengkap']) ?>" title="Perbesar foto">
                                        <?= foto_html($detail['foto'], (string) $detail['nama_lengkap'], 120, 160) ?>
                                    </a>
                                    <small class="text-muted">Pas Foto 3x4</small>
                                <?php else: ?>
                                    <?= foto_html(null, (string) $detail['nama_lengkap'], 120, 160) ?>
                                    <small class="text-muted">Belum ada foto</small>
                                <?php endif; ?>
                            </div>
                            <div class="flex-grow-1">
                                <table class="table table-sm detail-table mb-0">
                                    <tr><th>NISN</th><td class="font-monospace"><?= e($detail['nisn']) ?></td></tr>
                                    <tr><th>Nama Lengkap</th><td><?= e($detail['nama_lengkap']) ?></td></tr>
                                    <tr><th>Jenis Kelamin</th><td><?= e($detail['jenis_kelamin']) ?></td></tr>
                                    <tr><th>Tempat, Tgl Lahir</th><td><?= e($detail['tempat_lahir']) ?>, <?= e(format_tanggal($detail['tanggal_lahir'])) ?></td></tr>
                                    <tr><th>Alamat</th><td><?= nl2br(e($detail['alamat'])) ?></td></tr>
                                    <tr><th>Asal Sekolah</th><td><?= e($detail['asal_sekolah']) ?></td></tr>
                                    <tr><th>No. HP</th><td><?= e($detail['no_hp']) ?></td></tr>
                                    <tr><th>Email Akun</th><td><?= e($detail['email']) ?></td></tr>
                                    <tr><th>Akun Dibuat</th><td><?= e(format_tanggal($detail['tgl_akun'], true)) ?></td></tr>
                                    <tr><th>Biodata Diperbarui</th><td><?= e(format_tanggal($detail['updated_at'], true)) ?></td></tr>
                                </table>
                            </div>
                        </div>
                    <?php endif; ?>
                </div>
            </div>

            <div class="card card-soft">
                <div class="card-header bg-transparent border-0 pt-4 px-4"><h6 class="fw-bold mb-0">Berkas Persyaratan</h6></div>
                <div class="card-body px-4 pb-4">
                    <?php if (!$detail['pendaftaran_id']): ?>
                        <p class="text-muted mb-0">Belum ada pendaftaran sehingga belum ada berkas.</p>
                    <?php else: ?>
                        <ul class="list-group list-group-flush">
                            <?php foreach (JENIS_BERKAS as $jenis): ?>
                                <?php $b = $detailBerkas[$jenis] ?? null; ?>
                                <li class="list-group-item d-flex justify-content-between align-items-center px-0">
                                    <span><i class="bi <?= $b ? 'bi-check-circle-fill text-success' : 'bi-x-circle text-danger' ?> me-2"></i><?= e($jenis) ?></span>
                                    <?php if ($b && berkas_exists($b['path_file'])): ?>
                                        <button type="button" class="btn btn-sm btn-outline-primary"
                                                data-preview="<?= e(berkas_url($b['path_file'])) ?>"
                                                data-preview-type="<?= e(preview_type($b['path_file'])) ?>"
                                                data-preview-title="<?= e($jenis . ' - ' . ($detail['nama_lengkap'] ?? '')) ?>"><i class="bi bi-eye"></i> Lihat</button>
                                    <?php elseif ($b): ?>
                                        <span class="badge text-bg-warning">File hilang</span>
                                    <?php else: ?>
                                        <span class="badge text-bg-secondary">Belum diunggah</span>
                                    <?php endif; ?>
                                </li>
                            <?php endforeach; ?>
                        </ul>
                    <?php endif; ?>
                </div>
            </div>
        </div>

        <div class="col-lg-5">
            <div class="card card-soft mb-4">
                <div class="card-header bg-transparent border-0 pt-4 px-4"><h6 class="fw-bold mb-0">Pendaftaran</h6></div>
                <div class="card-body px-4 pb-4">
                    <?php if (!$detail['pendaftaran_id']): ?>
                        <p class="text-muted mb-0">Belum memilih jurusan.</p>
                    <?php else: ?>
                        <table class="table table-sm table-borderless detail-table mb-0">
                            <tr><th>No. Pendaftaran</th><td class="font-monospace"><?= e($detail['no_pendaftaran']) ?></td></tr>
                            <tr><th>Jurusan</th><td><?= e($detail['nama_jurusan']) ?> (<?= e($detail['kode_jurusan']) ?>)</td></tr>
                            <tr><th>Tanggal Daftar</th><td><?= e(format_tanggal($detail['tanggal_daftar'], true)) ?></td></tr>
                            <tr><th>Verifikasi</th><td><?= status_badge($detail['status_verifikasi']) ?></td></tr>
                            <tr><th>Hasil Seleksi</th><td><?= status_badge($detail['hasil_seleksi']) ?></td></tr>
                            <tr><th>Catatan</th><td><?= nl2br(e($detail['catatan_admin'] ?: '-')) ?></td></tr>
                        </table>
                    <?php endif; ?>
                </div>
            </div>
            <div class="card card-soft">
                <div class="card-header bg-transparent border-0 pt-4 px-4"><h6 class="fw-bold mb-0">Riwayat Status</h6></div>
                <div class="card-body px-4 pb-4">
                    <?php if (empty($detailRiwayat)): ?>
                        <p class="text-muted mb-0">Belum ada riwayat.</p>
                    <?php else: ?>
                        <ul class="timeline mb-0">
                            <?php foreach ($detailRiwayat as $r): ?>
                                <li>
                                    <div class="fw-semibold"><?= e($r['status']) ?></div>
                                    <small class="text-muted d-block"><?= e(format_tanggal($r['created_at'], true)) ?> &middot; <?= e($r['dibuat_oleh']) ?></small>
                                    <?php if (!empty($r['keterangan'])): ?><small><?= e($r['keterangan']) ?></small><?php endif; ?>
                                </li>
                            <?php endforeach; ?>
                        </ul>
                    <?php endif; ?>
                </div>
            </div>
        </div>
    </div>
<?php else: ?>
    <div class="page-header mb-4">
        <div>
            <h3 class="fw-bold mb-1"><i class="bi bi-people me-2 text-primary"></i>Data Calon Siswa</h3>
            <p class="text-muted mb-0">Seluruh akun calon siswa beserta biodata dan status pendaftarannya.</p>
        </div>
    </div>

    <div class="card card-soft mb-4">
        <div class="card-body p-3 p-md-4">
            <form method="get" action="<?= e(url('admin/siswa.php')) ?>" class="row g-2 align-items-end">
                <div class="col-md-4">
                    <label for="q" class="form-label small mb-1">Cari</label>
                    <input type="search" id="q" name="q" class="form-control" value="<?= e($q) ?>" placeholder="Nama, email, NISN, sekolah, no. daftar">
                </div>
                <div class="col-6 col-md-2">
                    <label for="jk" class="form-label small mb-1">Jenis Kelamin</label>
                    <select id="jk" name="jk" class="form-select">
                        <option value="">Semua</option>
                        <option value="Laki-laki" <?= $jk === 'Laki-laki' ? 'selected' : '' ?>>Laki-laki</option>
                        <option value="Perempuan" <?= $jk === 'Perempuan' ? 'selected' : '' ?>>Perempuan</option>
                    </select>
                </div>
                <div class="col-6 col-md-2">
                    <label for="biodata" class="form-label small mb-1">Biodata</label>
                    <select id="biodata" name="biodata" class="form-select">
                        <option value="">Semua</option>
                        <option value="lengkap" <?= $biodata === 'lengkap' ? 'selected' : '' ?>>Sudah diisi</option>
                        <option value="belum" <?= $biodata === 'belum' ? 'selected' : '' ?>>Belum diisi</option>
                    </select>
                </div>
                <div class="col-6 col-md-2">
                    <label for="daftar" class="form-label small mb-1">Pendaftaran</label>
                    <select id="daftar" name="daftar" class="form-select">
                        <option value="">Semua</option>
                        <option value="sudah" <?= $daftar === 'sudah' ? 'selected' : '' ?>>Sudah daftar</option>
                        <option value="belum" <?= $daftar === 'belum' ? 'selected' : '' ?>>Belum daftar</option>
                    </select>
                </div>
                <div class="col-6 col-md-2 d-flex gap-2">
                    <button type="submit" class="btn btn-primary flex-grow-1"><i class="bi bi-search"></i> Filter</button>
                    <a href="<?= e(url('admin/siswa.php')) ?>" class="btn btn-light" title="Reset"><i class="bi bi-arrow-counterclockwise"></i></a>
                </div>
            </form>
        </div>
    </div>

    <div class="card card-soft">
        <div class="card-header bg-transparent border-0 pt-4 px-4">
            <h6 class="fw-bold mb-0">Hasil: <?= count($rows) ?> calon siswa</h6>
        </div>
        <div class="card-body px-4 pb-4">
            <div class="table-responsive">
                <table class="table table-hover align-middle mb-0">
                    <thead class="table-light">
                        <tr>
                            <th class="foto-col">Foto</th><th>#</th><th>Nama</th><th>NISN</th><th>L/P</th><th>Asal Sekolah</th><th>No. HP</th>
                            <th>No. Pendaftaran</th><th>Jurusan</th><th>Verifikasi</th><th>Hasil</th><th></th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php foreach ($rows as $i => $r): ?>
                            <tr>
                                <td class="foto-col">
                                    <?php if (foto_exists($r['foto'])): ?>
                                        <a href="#" data-preview="<?= e(foto_url($r['foto'])) ?>" data-preview-type="image"
                                           data-preview-title="<?= e('Pas Foto - ' . ($r['nama_lengkap'] ?? $r['nama_akun'])) ?>" title="Perbesar foto">
                                            <?= foto_html($r['foto'], (string) ($r['nama_lengkap'] ?? $r['nama_akun']), 45, 60) ?>
                                        </a>
                                    <?php else: ?>
                                        <?= foto_html(null, (string) ($r['nama_lengkap'] ?? $r['nama_akun']), 45, 60) ?>
                                    <?php endif; ?>
                                </td>
                                <td><?= $i + 1 ?></td>
                                <td>
                                    <div class="fw-semibold"><?= e($r['nama_lengkap'] ?? $r['nama_akun']) ?></div>
                                    <small class="text-muted"><?= e($r['email']) ?></small>
                                </td>
                                <?php if ($r['siswa_id']): ?>
                                    <td class="font-monospace small"><?= e($r['nisn']) ?></td>
                                    <td><?= $r['jenis_kelamin'] === 'Laki-laki' ? 'L' : 'P' ?></td>
                                    <td class="small"><?= e($r['asal_sekolah']) ?></td>
                                    <td class="small"><?= e($r['no_hp']) ?></td>
                                <?php else: ?>
                                    <td colspan="4"><span class="badge text-bg-light border">Biodata belum diisi</span></td>
                                <?php endif; ?>
                                <td class="font-monospace small"><?= e($r['no_pendaftaran'] ?? '-') ?></td>
                                <td><?= $r['kode_jurusan'] ? '<span class="badge bg-primary-subtle text-primary">' . e($r['kode_jurusan']) . '</span>' : '-' ?></td>
                                <td><?= $r['pendaftaran_id'] ? status_badge($r['status_verifikasi']) : '-' ?></td>
                                <td><?= $r['pendaftaran_id'] ? status_badge($r['hasil_seleksi']) : '-' ?></td>
                                <td class="text-end"><a href="<?= e(url('admin/siswa.php?id=' . (int) $r['user_id'])) ?>" class="btn btn-sm btn-outline-primary"><i class="bi bi-eye"></i> Detail</a></td>
                            </tr>
                        <?php endforeach; ?>
                        <?php if (empty($rows)): ?>
                            <tr><td colspan="12" class="text-center text-muted py-4">Tidak ada data yang sesuai filter.</td></tr>
                        <?php endif; ?>
                    </tbody>
                </table>
            </div>
        </div>
    </div>
<?php endif; ?>
</div>

<?php require_once __DIR__ . '/../includes/footer.php'; ?>
