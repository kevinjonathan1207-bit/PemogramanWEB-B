<?php
declare(strict_types=1);
require_once __DIR__ . '/../config/app.php';

require_role('admin');

$admin = current_user();

// ------------------------------------------------------------
// Proses ubah status verifikasi
// ------------------------------------------------------------
if (is_post()) {
    $pendaftaranId = (int) ($_POST['pendaftaran_id'] ?? 0);
    $backUrl       = 'admin/verifikasi.php?id=' . $pendaftaranId;

    verify_csrf_or_fail($backUrl);

    $statusBaru = post_str('status_verifikasi');
    $catatan    = post_str('catatan');

    if (!in_array($statusBaru, STATUS_VERIFIKASI, true)) {
        set_flash('danger', 'Status verifikasi tidak valid.');
        redirect($backUrl);
    }
    if (mb_strlen($catatan) > 1000) {
        set_flash('danger', 'Catatan maksimal 1000 karakter.');
        redirect($backUrl);
    }
    if ($statusBaru === 'Ditolak' && $catatan === '') {
        set_flash('danger', 'Catatan wajib diisi saat menolak verifikasi agar siswa tahu apa yang harus diperbaiki.');
        redirect($backUrl);
    }

    try {
        $pdo->beginTransaction();

        $stmt = $pdo->prepare('SELECT * FROM pendaftaran WHERE id = ? FOR UPDATE');
        $stmt->execute([$pendaftaranId]);
        $p = $stmt->fetch();

        if (!$p) {
            $pdo->rollBack();
            set_flash('danger', 'Data pendaftaran tidak ditemukan.');
            redirect('admin/verifikasi.php');
        }

        if ($statusBaru === 'Diverifikasi') {
            $stmt = $pdo->prepare('SELECT COUNT(DISTINCT jenis_berkas) FROM berkas WHERE pendaftaran_id = ?');
            $stmt->execute([$pendaftaranId]);
            if ((int) $stmt->fetchColumn() < count(JENIS_BERKAS)) {
                $pdo->rollBack();
                set_flash('warning', 'Tidak dapat memverifikasi: berkas persyaratan belum lengkap (' . count(JENIS_BERKAS) . ' berkas wajib).');
                redirect($backUrl);
            }
        }

        if ($statusBaru === $p['status_verifikasi'] && $catatan === (string) $p['catatan_admin']) {
            $pdo->rollBack();
            set_flash('info', 'Tidak ada perubahan yang disimpan.');
            redirect($backUrl);
        }

        // Jika status keluar dari "Diverifikasi", hasil seleksi direset agar kuota tetap konsisten
        $hasilBaru  = $p['hasil_seleksi'];
        $resetHasil = $statusBaru !== 'Diverifikasi' && $p['hasil_seleksi'] !== 'Belum Ditentukan';
        if ($resetHasil) {
            $hasilBaru = 'Belum Ditentukan';
        }

        $stmt = $pdo->prepare('UPDATE pendaftaran SET status_verifikasi = ?, hasil_seleksi = ?, catatan_admin = ? WHERE id = ?');
        $stmt->execute([$statusBaru, $hasilBaru, $catatan !== '' ? $catatan : null, $pendaftaranId]);

        $keterangan = $catatan !== '' ? $catatan : 'Status verifikasi diubah dari ' . $p['status_verifikasi'] . ' menjadi ' . $statusBaru . '.';
        if ($resetHasil) {
            $keterangan .= ' (Hasil seleksi sebelumnya "' . $p['hasil_seleksi'] . '" direset menjadi Belum Ditentukan.)';
        }
        add_riwayat($pdo, $pendaftaranId, 'Verifikasi: ' . $statusBaru, $keterangan, (string) $admin['nama']);

        $pdo->commit();
        set_flash('success', 'Status verifikasi ' . $p['no_pendaftaran'] . ' berhasil diubah menjadi ' . $statusBaru . '.');
    } catch (PDOException $ex) {
        if ($pdo->inTransaction()) {
            $pdo->rollBack();
        }
        set_flash('danger', 'Gagal menyimpan perubahan status verifikasi.');
    }

    redirect($backUrl);
}

// ------------------------------------------------------------
// Mode detail
// ------------------------------------------------------------
$detailId = (int) ($_GET['id'] ?? 0);
$detail   = null;

if ($detailId > 0) {
    $stmt = $pdo->prepare(
        'SELECT p.*, s.nisn, s.nama_lengkap, s.jenis_kelamin, s.tempat_lahir, s.tanggal_lahir, s.alamat, s.asal_sekolah, s.no_hp,
                u.email, u.id AS user_id, j.kode AS kode_jurusan, j.nama_jurusan
         FROM pendaftaran p
         JOIN siswa s ON s.id = p.siswa_id
         JOIN users u ON u.id = s.user_id
         JOIN jurusan j ON j.id = p.jurusan_id
         WHERE p.id = ? LIMIT 1'
    );
    $stmt->execute([$detailId]);
    $detail = $stmt->fetch() ?: null;

    if ($detail === null) {
        set_flash('danger', 'Data pendaftaran tidak ditemukan.');
        redirect('admin/verifikasi.php');
    }
    $berkasMap = get_berkas_map($pdo, (int) $detail['id']);
    $riwayat   = get_riwayat($pdo, (int) $detail['id']);
}

// ------------------------------------------------------------
// Daftar pendaftaran + filter
// ------------------------------------------------------------
$filterStatus  = get_str('status');
$filterJurusan = (int) ($_GET['jurusan'] ?? 0);
$q             = get_str('q');

$where  = ['1 = 1'];
$params = [];
if (in_array($filterStatus, STATUS_VERIFIKASI, true)) {
    $where[]           = 'p.status_verifikasi = :status';
    $params[':status'] = $filterStatus;
}
if ($filterJurusan > 0) {
    $where[]            = 'p.jurusan_id = :jurusan';
    $params[':jurusan'] = $filterJurusan;
}
if ($q !== '') {
    $where[]       = '(s.nama_lengkap LIKE :q1 OR s.nisn LIKE :q2 OR p.no_pendaftaran LIKE :q3)';
    $params[':q1'] = '%' . $q . '%';
    $params[':q2'] = '%' . $q . '%';
    $params[':q3'] = '%' . $q . '%';
}

$stmt = $pdo->prepare(
    "SELECT p.id, p.no_pendaftaran, p.tanggal_daftar, p.status_verifikasi, p.hasil_seleksi,
            s.nama_lengkap, s.nisn, s.asal_sekolah, j.kode AS kode_jurusan,
            (SELECT COUNT(*) FROM berkas b WHERE b.pendaftaran_id = p.id) AS jumlah_berkas
     FROM pendaftaran p
     JOIN siswa s ON s.id = p.siswa_id
     JOIN jurusan j ON j.id = p.jurusan_id
     WHERE " . implode(' AND ', $where) . "
     ORDER BY FIELD(p.status_verifikasi, 'Menunggu', 'Ditolak', 'Diverifikasi'), p.tanggal_daftar ASC"
);
$stmt->execute($params);
$rows = $stmt->fetchAll();

$jurusanOptions = $pdo->query('SELECT id, kode, nama_jurusan FROM jurusan ORDER BY kode')->fetchAll();

$pageTitle = $detail ? 'Detail Verifikasi' : 'Verifikasi Pendaftaran';
require_once __DIR__ . '/../includes/header.php';
?>

<div class="container-xl py-4">
<?php if ($detail): ?>
    <?php $berkasLengkap = count($berkasMap) >= count(JENIS_BERKAS); ?>
    <div class="page-header mb-4">
        <div>
            <h3 class="fw-bold mb-1"><i class="bi bi-patch-check me-2 text-primary"></i>Verifikasi <span class="font-monospace"><?= e($detail['no_pendaftaran']) ?></span></h3>
            <p class="text-muted mb-0"><?= e($detail['nama_lengkap']) ?> &middot; <?= e($detail['nama_jurusan']) ?> (<?= e($detail['kode_jurusan']) ?>)</p>
        </div>
        <a href="<?= e(url('admin/verifikasi.php')) ?>" class="btn btn-light"><i class="bi bi-arrow-left me-1"></i>Kembali ke Daftar</a>
    </div>

    <div class="row g-4">
        <div class="col-lg-7">
            <div class="card card-soft mb-4">
                <div class="card-header bg-transparent border-0 pt-4 px-4"><h6 class="fw-bold mb-0"><i class="bi bi-person-vcard me-2 text-primary"></i>Biodata Pendaftar</h6></div>
                <div class="card-body px-4 pb-4">
                    <table class="table table-sm detail-table mb-0">
                        <tr><th>NISN</th><td class="font-monospace"><?= e($detail['nisn']) ?></td></tr>
                        <tr><th>Nama Lengkap</th><td><?= e($detail['nama_lengkap']) ?></td></tr>
                        <tr><th>Jenis Kelamin</th><td><?= e($detail['jenis_kelamin']) ?></td></tr>
                        <tr><th>Tempat, Tgl Lahir</th><td><?= e($detail['tempat_lahir']) ?>, <?= e(format_tanggal($detail['tanggal_lahir'])) ?></td></tr>
                        <tr><th>Alamat</th><td><?= nl2br(e($detail['alamat'])) ?></td></tr>
                        <tr><th>Asal Sekolah</th><td><?= e($detail['asal_sekolah']) ?></td></tr>
                        <tr><th>No. HP</th><td><?= e($detail['no_hp']) ?></td></tr>
                        <tr><th>Email</th><td><?= e($detail['email']) ?></td></tr>
                        <tr><th>Tanggal Daftar</th><td><?= e(format_tanggal($detail['tanggal_daftar'], true)) ?></td></tr>
                    </table>
                </div>
            </div>

            <div class="card card-soft">
                <div class="card-header bg-transparent border-0 pt-4 px-4 d-flex justify-content-between">
                    <h6 class="fw-bold mb-0"><i class="bi bi-folder2-open me-2 text-primary"></i>Berkas Diunggah</h6>
                    <span class="badge <?= $berkasLengkap ? 'text-bg-success' : 'text-bg-warning' ?>"><?= count($berkasMap) ?>/<?= count(JENIS_BERKAS) ?></span>
                </div>
                <div class="card-body px-4 pb-4">
                    <div class="row g-3">
                        <?php foreach (JENIS_BERKAS as $jenis): ?>
                            <?php $b = $berkasMap[$jenis] ?? null; ?>
                            <div class="col-sm-6">
                                <div class="berkas-tile <?= $b ? '' : 'missing' ?>">
                                    <?php if ($b && berkas_exists($b['path_file']) && preview_type($b['path_file']) === 'image'): ?>
                                        <img src="<?= e(berkas_url($b['path_file'])) ?>" alt="<?= e($jenis) ?>" class="berkas-tile-img">
                                    <?php else: ?>
                                        <div class="berkas-tile-icon"><i class="bi <?= $b ? 'bi-file-earmark-pdf text-danger' : 'bi-file-earmark-x text-muted' ?>"></i></div>
                                    <?php endif; ?>
                                    <div class="p-2">
                                        <div class="fw-semibold small"><?= e($jenis) ?></div>
                                        <?php if ($b): ?>
                                            <small class="text-muted d-block text-truncate" title="<?= e($b['nama_file']) ?>"><?= e($b['nama_file']) ?></small>
                                            <small class="text-muted d-block"><?= e(format_bytes((int) $b['ukuran_file'])) ?></small>
                                            <?php if (berkas_exists($b['path_file'])): ?>
                                                <div class="d-flex gap-1 mt-2">
                                                    <button type="button" class="btn btn-sm btn-outline-primary flex-grow-1"
                                                            data-preview="<?= e(berkas_url($b['path_file'])) ?>"
                                                            data-preview-type="<?= e(preview_type($b['path_file'])) ?>"
                                                            data-preview-title="<?= e($jenis . ' - ' . $detail['nama_lengkap']) ?>"><i class="bi bi-eye"></i> Preview</button>
                                                    <a href="<?= e(berkas_url($b['path_file'])) ?>" download="<?= e($b['nama_file']) ?>" class="btn btn-sm btn-outline-secondary" title="Unduh"><i class="bi bi-download"></i></a>
                                                </div>
                                            <?php else: ?>
                                                <span class="badge text-bg-warning mt-2">File fisik tidak ditemukan</span>
                                            <?php endif; ?>
                                        <?php else: ?>
                                            <small class="text-danger">Belum diunggah</small>
                                        <?php endif; ?>
                                    </div>
                                </div>
                            </div>
                        <?php endforeach; ?>
                    </div>
                </div>
            </div>
        </div>

        <div class="col-lg-5">
            <div class="card card-soft mb-4 border-primary-subtle">
                <div class="card-header bg-transparent border-0 pt-4 px-4"><h6 class="fw-bold mb-0"><i class="bi bi-sliders me-2 text-primary"></i>Ubah Status Verifikasi</h6></div>
                <div class="card-body px-4 pb-4">
                    <div class="d-flex justify-content-between mb-3 small">
                        <span>Status saat ini: <?= status_badge($detail['status_verifikasi']) ?></span>
                        <span>Hasil: <?= status_badge($detail['hasil_seleksi']) ?></span>
                    </div>
                    <?php if (!$berkasLengkap): ?>
                        <div class="alert alert-warning small py-2"><i class="bi bi-exclamation-triangle me-1"></i>Berkas belum lengkap, status <strong>Diverifikasi</strong> belum dapat dipilih.</div>
                    <?php endif; ?>
                    <?php if ($detail['hasil_seleksi'] !== 'Belum Ditentukan'): ?>
                        <div class="alert alert-info small py-2"><i class="bi bi-info-circle me-1"></i>Mengubah status selain <strong>Diverifikasi</strong> akan mereset hasil seleksi.</div>
                    <?php endif; ?>
                    <form method="post" action="<?= e(url('admin/verifikasi.php')) ?>" data-confirm="Simpan perubahan status verifikasi untuk <?= e($detail['nama_lengkap']) ?>?">
                        <?= csrf_field() ?>
                        <input type="hidden" name="pendaftaran_id" value="<?= (int) $detail['id'] ?>">
                        <div class="mb-3">
                            <label class="form-label">Status Verifikasi</label>
                            <div class="d-grid gap-2">
                                <?php foreach (STATUS_VERIFIKASI as $st): ?>
                                    <?php $dis = $st === 'Diverifikasi' && !$berkasLengkap; ?>
                                    <input type="radio" class="btn-check" name="status_verifikasi" id="st_<?= e($st) ?>" value="<?= e($st) ?>"
                                           <?= $detail['status_verifikasi'] === $st ? 'checked' : '' ?> <?= $dis ? 'disabled' : '' ?>>
                                    <label class="btn btn-outline-<?= $st === 'Diverifikasi' ? 'success' : ($st === 'Ditolak' ? 'danger' : 'warning') ?> text-start" for="st_<?= e($st) ?>">
                                        <i class="bi <?= $st === 'Diverifikasi' ? 'bi-check-circle' : ($st === 'Ditolak' ? 'bi-x-circle' : 'bi-hourglass') ?> me-2"></i><?= e($st) ?>
                                    </label>
                                <?php endforeach; ?>
                            </div>
                        </div>
                        <div class="mb-3">
                            <label for="catatan" class="form-label">Catatan untuk Siswa</label>
                            <textarea id="catatan" name="catatan" rows="4" maxlength="1000" class="form-control"
                                      placeholder="Contoh: Scan KK buram, mohon unggah ulang."><?= e($detail['catatan_admin']) ?></textarea>
                            <small class="text-muted">Wajib diisi jika status Ditolak. Catatan otomatis tersimpan di riwayat status.</small>
                        </div>
                        <button type="submit" class="btn btn-primary w-100"><i class="bi bi-save me-1"></i>Simpan Status</button>
                    </form>
                </div>
            </div>

            <div class="card card-soft">
                <div class="card-header bg-transparent border-0 pt-4 px-4"><h6 class="fw-bold mb-0"><i class="bi bi-clock-history me-2 text-primary"></i>Riwayat Status</h6></div>
                <div class="card-body px-4 pb-4">
                    <?php if (empty($riwayat)): ?>
                        <p class="text-muted mb-0">Belum ada riwayat.</p>
                    <?php else: ?>
                        <ul class="timeline mb-0">
                            <?php foreach ($riwayat as $r): ?>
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
            <h3 class="fw-bold mb-1"><i class="bi bi-patch-check me-2 text-primary"></i>Verifikasi Pendaftaran</h3>
            <p class="text-muted mb-0">Periksa biodata & berkas pendaftar, lalu tetapkan status verifikasinya.</p>
        </div>
    </div>

    <div class="card card-soft mb-4">
        <div class="card-body p-3 p-md-4">
            <form method="get" action="<?= e(url('admin/verifikasi.php')) ?>" class="row g-2 align-items-end">
                <div class="col-md-4">
                    <label for="q" class="form-label small mb-1">Cari</label>
                    <input type="search" id="q" name="q" class="form-control" value="<?= e($q) ?>" placeholder="Nama, NISN, atau no. pendaftaran">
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
                    <a href="<?= e(url('admin/verifikasi.php')) ?>" class="btn btn-light" title="Reset"><i class="bi bi-arrow-counterclockwise"></i></a>
                </div>
            </form>
        </div>
    </div>

    <div class="card card-soft">
        <div class="card-header bg-transparent border-0 pt-4 px-4"><h6 class="fw-bold mb-0">Daftar Pendaftaran Masuk (<?= count($rows) ?>)</h6></div>
        <div class="card-body px-4 pb-4">
            <div class="table-responsive">
                <table class="table table-hover align-middle mb-0">
                    <thead class="table-light">
                        <tr><th>No. Pendaftaran</th><th>Nama</th><th>NISN</th><th>Asal Sekolah</th><th>Jurusan</th><th>Tanggal</th><th class="text-center">Berkas</th><th>Verifikasi</th><th>Hasil</th><th></th></tr>
                    </thead>
                    <tbody>
                        <?php foreach ($rows as $r): ?>
                            <tr>
                                <td class="font-monospace small"><?= e($r['no_pendaftaran']) ?></td>
                                <td class="fw-semibold"><?= e($r['nama_lengkap']) ?></td>
                                <td class="font-monospace small"><?= e($r['nisn']) ?></td>
                                <td class="small"><?= e($r['asal_sekolah']) ?></td>
                                <td><span class="badge bg-primary-subtle text-primary"><?= e($r['kode_jurusan']) ?></span></td>
                                <td class="small text-nowrap"><?= e(format_tanggal($r['tanggal_daftar'])) ?></td>
                                <td class="text-center">
                                    <span class="badge <?= (int) $r['jumlah_berkas'] >= count(JENIS_BERKAS) ? 'text-bg-success' : 'text-bg-warning' ?>"><?= (int) $r['jumlah_berkas'] ?>/<?= count(JENIS_BERKAS) ?></span>
                                </td>
                                <td><?= status_badge($r['status_verifikasi']) ?></td>
                                <td><?= status_badge($r['hasil_seleksi']) ?></td>
                                <td class="text-end"><a href="<?= e(url('admin/verifikasi.php?id=' . (int) $r['id'])) ?>" class="btn btn-sm btn-primary"><i class="bi bi-search"></i> Periksa</a></td>
                            </tr>
                        <?php endforeach; ?>
                        <?php if (empty($rows)): ?>
                            <tr><td colspan="10" class="text-center text-muted py-4">Tidak ada pendaftaran yang sesuai filter.</td></tr>
                        <?php endif; ?>
                    </tbody>
                </table>
            </div>
        </div>
    </div>
<?php endif; ?>
</div>

<?php require_once __DIR__ . '/../includes/footer.php'; ?>
