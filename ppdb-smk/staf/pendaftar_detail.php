<?php
declare(strict_types=1);
require_once __DIR__ . '/../config/app.php';

// Semua staf boleh melihat; hanya admin & verifikator yang boleh mengubah status
require_role(['admin', 'panitia', 'verifikator']);

$user           = current_user();
$bisaVerifikasi = in_array($user['role'], VERIFIKASI_ROLES, true);
$id             = (int) ($_GET['id'] ?? ($_POST['pendaftaran_id'] ?? 0));
$backUrl        = 'staf/pendaftar_detail.php?id=' . $id;

// ------------------------------------------------------------
// Proses ubah status verifikasi (admin & verifikator saja)
// ------------------------------------------------------------
if (is_post()) {
    if (!$bisaVerifikasi) {
        // Panitia hanya baca: tolak di sisi server walaupun form dimanipulasi
        tampilkan_403('Role ' . role_label($user['role']) . ' hanya dapat melihat data pendaftar (read-only) dan tidak dapat mengubah status verifikasi.');
    }

    verify_csrf_or_fail($backUrl);

    [$tipe, $pesan] = ubah_status_verifikasi($pdo, $id, post_str('status_verifikasi'), post_str('catatan'), $user);
    set_flash($tipe, $pesan);
    redirect($backUrl);
}

// ------------------------------------------------------------
// Data detail
// ------------------------------------------------------------
$stmt = $pdo->prepare(
    'SELECT p.*, s.nisn, s.nama_lengkap, s.jenis_kelamin, s.tempat_lahir, s.tanggal_lahir, s.alamat, s.asal_sekolah, s.nilai_rata_rata, s.no_hp, s.foto,
            u.email, j.kode AS kode_jurusan, j.nama_jurusan
     FROM pendaftaran p
     JOIN siswa s ON s.id = p.siswa_id
     JOIN users u ON u.id = s.user_id
     JOIN jurusan j ON j.id = p.jurusan_id
     WHERE p.id = ? LIMIT 1'
);
$stmt->execute([$id]);
$detail = $stmt->fetch();

if (!$detail) {
    set_flash('danger', 'Data pendaftar tidak ditemukan.');
    redirect('staf/pendaftar.php');
}

$berkasMap     = get_berkas_map($pdo, (int) $detail['id']);
$riwayat       = get_riwayat($pdo, (int) $detail['id']);
$berkasLengkap = count($berkasMap) >= count(JENIS_BERKAS);

$pageTitle = 'Detail Pendaftar';
require_once __DIR__ . '/../includes/header.php';
?>

<div class="container-xl py-4">
    <div class="page-header mb-4">
        <div>
            <h3 class="fw-bold mb-1"><i class="bi bi-person-badge me-2 text-primary"></i>Detail Pendaftar <span class="font-monospace"><?= e($detail['no_pendaftaran']) ?></span></h3>
            <p class="text-muted mb-0"><?= e($detail['nama_lengkap']) ?> &middot; <?= e($detail['nama_jurusan']) ?> (<?= e($detail['kode_jurusan']) ?>)</p>
        </div>
        <div class="d-flex gap-2">
            <?php if (!$bisaVerifikasi): ?>
                <span class="badge text-bg-secondary align-self-center px-3 py-2"><i class="bi bi-eye me-1"></i>Mode baca saja</span>
            <?php endif; ?>
            <a href="<?= e(url('staf/pendaftar.php')) ?>" class="btn btn-light"><i class="bi bi-arrow-left me-1"></i>Kembali</a>
        </div>
    </div>

    <div class="row g-4">
        <div class="col-lg-7">
            <!-- Biodata + pas foto -->
            <div class="card card-soft mb-4">
                <div class="card-header bg-transparent border-0 pt-4 px-4"><h6 class="fw-bold mb-0"><i class="bi bi-person-vcard me-2 text-primary"></i>Biodata Pendaftar</h6></div>
                <div class="card-body px-4 pb-4">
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
                                <small class="text-danger">Belum ada pas foto</small>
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
                                <tr><th>Nilai Rata-rata</th><td><?= $detail['nilai_rata_rata'] !== null ? e(number_format((float) $detail['nilai_rata_rata'], 2, ',', '.')) : '<span class="text-muted">Belum diisi</span>' ?></td></tr>
                                <tr><th>No. HP</th><td><?= e($detail['no_hp']) ?></td></tr>
                                <tr><th>Email</th><td><?= e($detail['email']) ?></td></tr>
                                <tr><th>Tanggal Daftar</th><td><?= e(format_tanggal($detail['tanggal_daftar'], true)) ?></td></tr>
                            </table>
                        </div>
                    </div>
                </div>
            </div>

            <!-- Berkas -->
            <div class="card card-soft">
                <div class="card-header bg-transparent border-0 pt-4 px-4 d-flex justify-content-between">
                    <h6 class="fw-bold mb-0"><i class="bi bi-folder2-open me-2 text-primary"></i>Berkas Terunggah</h6>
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
                                            <small class="text-muted d-block"><?= e(format_bytes((int) $b['ukuran_file'])) ?> &middot; <?= e(format_tanggal($b['uploaded_at'])) ?></small>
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
            <!-- Status & form verifikasi -->
            <div class="card card-soft mb-4 <?= $bisaVerifikasi ? 'border-primary-subtle' : '' ?>">
                <div class="card-header bg-transparent border-0 pt-4 px-4">
                    <h6 class="fw-bold mb-0">
                        <i class="bi <?= $bisaVerifikasi ? 'bi-sliders' : 'bi-clipboard-data' ?> me-2 text-primary"></i><?= $bisaVerifikasi ? 'Ubah Status Verifikasi' : 'Status Pendaftaran' ?>
                    </h6>
                </div>
                <div class="card-body px-4 pb-4">
                    <div class="d-flex justify-content-between mb-3 small">
                        <span>Verifikasi: <?= status_badge($detail['status_verifikasi']) ?></span>
                        <span>Hasil: <?= status_badge($detail['hasil_seleksi']) ?></span>
                    </div>

                    <?php if ($bisaVerifikasi): ?>
                        <?php if (!$berkasLengkap): ?>
                            <div class="alert alert-warning small py-2"><i class="bi bi-exclamation-triangle me-1"></i>Berkas belum lengkap, status <strong>Diverifikasi</strong> belum dapat dipilih.</div>
                        <?php endif; ?>
                        <?php if ($detail['hasil_seleksi'] !== 'Belum Ditentukan'): ?>
                            <div class="alert alert-info small py-2"><i class="bi bi-info-circle me-1"></i>Mengubah status selain <strong>Diverifikasi</strong> akan mereset hasil seleksi.</div>
                        <?php endif; ?>
                        <form method="post" action="<?= e(url('staf/pendaftar_detail.php?id=' . (int) $detail['id'])) ?>"
                              data-confirm="Simpan perubahan status verifikasi untuk <?= e($detail['nama_lengkap']) ?>?">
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
                                <small class="text-muted">Wajib diisi jika status Ditolak. Tersimpan ke riwayat status & log aktivitas.</small>
                            </div>
                            <button type="submit" class="btn btn-primary w-100"><i class="bi bi-save me-1"></i>Simpan Status</button>
                        </form>
                    <?php else: ?>
                        <table class="table table-sm table-borderless detail-table mb-3">
                            <tr><th>No. Pendaftaran</th><td class="font-monospace"><?= e($detail['no_pendaftaran']) ?></td></tr>
                            <tr><th>Jurusan</th><td><?= e($detail['nama_jurusan']) ?></td></tr>
                            <tr><th>Kelengkapan</th><td><?= count($berkasMap) ?>/<?= count(JENIS_BERKAS) ?> berkas</td></tr>
                            <tr><th>Catatan</th><td><?= nl2br(e($detail['catatan_admin'] ?: '-')) ?></td></tr>
                        </table>
                        <div class="alert alert-secondary small mb-0">
                            <i class="bi bi-lock me-1"></i>Role <strong><?= e(role_label($user['role'])) ?></strong> hanya dapat melihat data (read-only).
                            Perubahan status verifikasi dilakukan oleh Verifikator atau Admin.
                        </div>
                    <?php endif; ?>
                </div>
            </div>

            <!-- Riwayat -->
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
</div>

<?php require_once __DIR__ . '/../includes/footer.php'; ?>
